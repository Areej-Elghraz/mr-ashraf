<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\SupplierCatalog;
use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\Content\CatalogContentFingerprint;
use App\Support\Catalog\Content\CatalogContentKey;
use App\Support\Catalog\Generation\CatalogClaim;
use App\Support\Catalog\Generation\CatalogRenderBudget;
use App\Support\Catalog\Html\CatalogHtmlBuilder;
use App\Support\Catalog\Html\CatalogPayloadTooLargeException;
use App\Support\Catalog\Images\GdCapabilities;
use App\Support\Catalog\Images\ImagePreparationException;
use App\Support\Catalog\Pdf\CatalogPdfInspector;
use App\Support\Catalog\Pdf\CatalogPdfRenderer;
use App\Support\Catalog\Pdf\CatalogPdfStorage;
use App\Support\Catalog\Pdf\CatalogPdfValidator;
use App\Support\Catalog\Pdf\PdfRenderResult;
use App\Support\Catalog\Pdf\PdfValidationException;
use App\Support\Catalog\Pdf\ValidatedPdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Supplier catalog PDF generation. supplier_catalogs (one row per Supplier) is the only source of
 * truth for the work state and the published PDF; no Laravel queue is involved, and processNext()
 * holds no state of its own, so a queued job could call it unchanged.
 *
 * request(): records a request (coalesced: one row, request_seq + 1) and queues the row when it
 * is idle, or failed with its cooldown over. A row that is queued / generating only records the
 * newer request; a failed row inside its cooldown is left unchanged.
 *
 * processNext() — ONE generation attempt at most:
 * 1. nothing at all while the catalog is disabled;
 * 2. a global cache lock (one worker at a time; it only paces the work — correctness rests on
 *    the row's lease and fencing token, never on the lock);
 * 3. recovery (database only, also while a dependency is missing): `generating` rows whose
 *    lease expired are re-queued with backoff (the attempt counts) or fail as worker_lost after
 *    max_attempts;
 * 4. no claim without renderer credentials and the PDF parser, nor while the renderer is
 *    paused (429, auth, exhausted daily budget);
 * 5. atomic claim of the oldest due `queued` row: one conditional UPDATE sets a random owner,
 *    lease_token + 1, the lease expiry and claimed_seq = request_seq;
 * 6. render, with NO transaction open: readiness + snapshot (S2) at T1, plan (S3), content key
 *    K1 (S5), HTML with image derivatives (S4) under the worker image memory budget; budget
 *    reservation, pacing, one Cloudflare request streamed to a private temp file; validation;
 * 7. freshness: readiness + snapshot + plan + key K2 again at T2 (after rendering). Publication
 *    only when the catalog is still available, K2 equals K1 and K1 is still valid at T2;
 *    otherwise the candidate is deleted and the row re-queued (churn, bounded by max_churn);
 * 8. publication: the file is moved to a new immutable path, then ONE conditional UPDATE swaps
 *    the published metadata — only while this worker still holds the lease (owner, token, not
 *    expired) and no newer request asks for different content (request_seq = claimed_seq or
 *    requested_key = K1). When it affects nothing the file is deleted again.
 *
 * Failures: retryable ones re-queue with backoff_seconds and fail after max_attempts; permanent
 * ones fail at once; a failed row accepts a new request after failed_cooldown_seconds.
 * Deferrals that are not the catalog's fault (429, exhausted budget) do not count as attempts;
 * a 401 / 403 pauses all requests for auth_failure_pause_seconds AND counts, so a revoked token
 * cannot keep rows queued forever.
 * After 8 (publication), the published key's validity is checked again at the UPDATE's own
 * timestamp.
 *
 * Remaining window: content committed between the K2 check and the publish UPDATE (milliseconds)
 * can be published. That is why a published PDF never proves freshness: every download (S7)
 * recomputes the key and compares it with pdf_content_hash first.
 */
class CatalogGenerationService
{
    public const WORKER_LOCK = 'catalog-pdf-worker';

    /** blockedReason() / processNext() status when GD cannot prepare catalog images. */
    public const IMAGE_LIBRARY_UNAVAILABLE = 'image_library_unavailable';

    /** Lease time a render request must still have left: request timeout + this margin. */
    private const LEASE_MARGIN_SECONDS = 60;

    /** Gallery images dropped for these reasons block publication (the result depends on the run, not the image). */
    private const BLOCKING_GALLERY_REASONS = [ImagePreparationException::INSUFFICIENT_MEMORY, ImagePreparationException::STALE];

    /** Mandatory image failures worth another attempt; any other reason is permanent. */
    private const RETRYABLE_IMAGE_REASONS = [ImagePreparationException::INSUFFICIENT_MEMORY, ImagePreparationException::STALE, ImagePreparationException::MISSING];

    /** Rejected PDFs that another render of the same HTML would reproduce. */
    private const PERMANENT_PDF_REASONS = [PdfValidationException::TOO_LARGE, PdfValidationException::ENCRYPTED, PdfValidationException::UNSUPPORTED];

    private const WRITE_ATTEMPTS = 3;

    public function __construct(
        private readonly CatalogReadiness $readiness,
        private readonly CatalogPlanner $planner,
        private readonly CatalogContentFingerprint $fingerprint,
        private readonly CatalogHtmlBuilder $builder,
        private readonly CatalogPdfRenderer $renderer,
        private readonly CatalogPdfInspector $inspector,
        private readonly CatalogPdfValidator $validator,
        private readonly CatalogPdfStorage $storage,
        private readonly CatalogRenderBudget $budget,
        private readonly GdCapabilities $gd = new GdCapabilities,
    ) {}

    /**
     * Records a generation request for a Supplier. With $contentHash (the key the caller computed
     * from a fresh snapshot), an idle row whose published PDF already has that hash and is still
     * valid is left unchanged.
     */
    public function request(int $supplierId, ?string $contentHash = null): SupplierCatalog
    {
        if ($contentHash !== null && ! preg_match('/^[0-9a-f]{64}$/D', $contentHash)) {
            throw new InvalidArgumentException('Invalid content hash.');
        }
        if (! Supplier::query()->whereKey($supplierId)->exists()) {
            throw new InvalidArgumentException('Unknown supplier.');
        }

        $now = now();
        DB::table('supplier_catalogs')->insertOrIgnore([
            'supplier_id' => $supplierId, 'status' => SupplierCatalog::STATUS_IDLE, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $row = fn () => DB::table('supplier_catalogs')->where('supplier_id', $supplierId);
        $recorded = ['request_seq' => DB::raw('request_seq + 1'), 'requested_key' => $contentHash, 'requested_at' => $now, 'updated_at' => $now];

        if ($contentHash !== null && $row()->where('status', SupplierCatalog::STATUS_IDLE)->where('pdf_content_hash', $contentHash)
            ->whereNotNull('pdf_path')->where(fn ($q) => $q->whereNull('pdf_valid_until')->orWhere('pdf_valid_until', '>', $now))->exists()) {
            return $this->find($supplierId);
        }

        // A concurrent transition between the two UPDATEs makes both miss; try again.
        for ($i = 0; $i < 3; $i++) {
            if ($this->write(fn () => $row()->whereIn('status', [SupplierCatalog::STATUS_QUEUED, SupplierCatalog::STATUS_GENERATING])->update($recorded))) {
                break;
            }

            $queued = $this->write(fn () => $row()
                ->where(fn ($q) => $q->where('status', SupplierCatalog::STATUS_IDLE)
                    ->orWhere(fn ($q) => $q->where('status', SupplierCatalog::STATUS_FAILED)
                        ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))))
                ->update($recorded + [
                    'status' => SupplierCatalog::STATUS_QUEUED, 'attempts' => 0, 'churn' => 0, 'next_attempt_at' => null,
                    'last_error_code' => null, 'last_error_at' => null,
                ]));
            if ($queued) {
                Log::info('catalog.requested', ['supplier_id' => $supplierId]);
                break;
            }
            if ($row()->where('status', SupplierCatalog::STATUS_FAILED)->exists()) {
                break; // inside the failed cooldown: unchanged
            }
        }

        return $this->find($supplierId);
    }

    /** Null when a worker run may start; otherwise a reason code. */
    public function blockedReason(): ?string
    {
        return config('mr_ashraf.catalog.enabled') ? $this->missingDependency() : 'disabled';
    }

    /**
     * Renderer credentials, the PDF parser or the GD image library (JPEG + PNG) missing: nothing
     * may be claimed or rendered. Publicly this is the existing temporarily_unavailable reason
     * (CatalogEligibility::generationBlocked); no attempt is consumed.
     */
    private function missingDependency(): ?string
    {
        return match (true) {
            ! $this->renderer->configured() => 'renderer_not_configured',
            ! $this->inspector->available() => PdfValidationException::VALIDATOR_UNAVAILABLE,
            ! $this->gd->available() => self::IMAGE_LIBRARY_UNAVAILABLE,
            default => null,
        };
    }

    /**
     * @return array<string, mixed> run summary (codes and counts only)
     */
    public function processNext(): array
    {
        if (! config('mr_ashraf.catalog.enabled')) {
            return ['status' => 'disabled'];
        }

        $lock = Cache::lock(self::WORKER_LOCK, $this->policy('worker_lock_seconds'));
        if (! $lock->get()) {
            return ['status' => 'busy'];
        }

        try {
            // Database only: runs even while a dependency is missing, so no row stays `generating`.
            $recovered = $this->recoverExpiredLeases();

            if (($missing = $this->missingDependency()) !== null) {
                return ['status' => $missing, 'recovered' => $recovered];
            }

            if (($paused = $this->budget->pausedUntil(now())) !== null) {
                return ['status' => 'renderer_paused', 'until' => $paused->toIso8601String(), 'recovered' => $recovered];
            }

            $claim = $this->claimNext();
            if ($claim === null) {
                return ['status' => 'nothing_to_do', 'recovered' => $recovered];
            }

            return ['recovered' => $recovered, 'supplier_id' => $claim->supplierId, 'attempt' => $claim->attempt] + $this->generate($claim);
        } finally {
            $lock->release();
        }
    }

    /** `generating` rows whose lease expired (the worker died or overran): re-queued or failed. */
    public function recoverExpiredLeases(): int
    {
        $now = now();
        $recovered = 0;

        $rows = DB::table('supplier_catalogs')
            ->where('status', SupplierCatalog::STATUS_GENERATING)
            ->where('lease_expires_at', '<=', $now)
            ->get(['id', 'supplier_id', 'lease_token', 'attempts']);

        foreach ($rows as $row) {
            $exhausted = (int) $row->attempts >= $this->policy('max_attempts');
            $changed = $this->write(fn () => DB::table('supplier_catalogs')
                ->where('id', $row->id)
                ->where('status', SupplierCatalog::STATUS_GENERATING)
                ->where('lease_token', $row->lease_token)
                ->where('lease_expires_at', '<=', $now)
                ->update($this->released($now) + ($exhausted
                    ? ['status' => SupplierCatalog::STATUS_FAILED, 'next_attempt_at' => $now->copy()->addSeconds($this->policy('failed_cooldown_seconds')), 'last_error_code' => 'worker_lost']
                    : ['status' => SupplierCatalog::STATUS_QUEUED, 'next_attempt_at' => $now->copy()->addSeconds($this->backoff((int) $row->attempts)), 'last_error_code' => 'lease_expired'])));

            if ($changed) {
                $recovered++;
                Log::warning('catalog.lease_expired', ['supplier_id' => (int) $row->supplier_id, 'lease_token' => (int) $row->lease_token, 'attempt' => (int) $row->attempts, 'failed' => $exhausted]);
            }
        }

        return $recovered;
    }

    private function claimNext(): ?CatalogClaim
    {
        $now = now();
        $due = fn (Builder $q) => $q->where('status', SupplierCatalog::STATUS_QUEUED)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now));

        $ids = $due(DB::table('supplier_catalogs'))->orderBy('requested_at')->orderBy('id')->limit(3)->pluck('id');

        foreach ($ids as $id) {
            $owner = bin2hex(random_bytes(16));
            $expires = $now->copy()->addSeconds($this->policy('lease_seconds'));

            $claimed = $this->write(fn () => $due(DB::table('supplier_catalogs')->where('id', $id))->update([
                'status' => SupplierCatalog::STATUS_GENERATING,
                'lease_token' => DB::raw('lease_token + 1'),
                'lease_owner' => $owner,
                'lease_expires_at' => $expires,
                'generation_started_at' => $now,
                'claimed_seq' => DB::raw('request_seq'),
                'attempts' => DB::raw('attempts + 1'),
                'next_attempt_at' => null,
                'updated_at' => $now,
            ]));
            if (! $claimed) {
                continue;
            }

            $row = DB::table('supplier_catalogs')->where('id', $id)->where('lease_owner', $owner)->first();
            if ($row === null) {
                continue;
            }

            $claim = new CatalogClaim(
                (int) $row->id, (int) $row->supplier_id, $owner, (int) $row->lease_token, (int) $row->attempts, (int) $row->churn,
                (int) $row->claimed_seq, CarbonImmutable::instance($now), CarbonImmutable::instance($expires), $row->pdf_path,
            );
            Log::info('catalog.claimed', ['supplier_id' => $claim->supplierId, 'attempt' => $claim->attempt, 'lease_token' => $claim->token]);

            return $claim;
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function generate(CatalogClaim $claim): array
    {
        $started = hrtime(true);
        $temporary = null;

        try {
            $result = $this->readiness->evaluate($claim->supplierId, now());
            if (! $result->available) {
                return $this->notReady($claim, $result->reasons);
            }

            $plan = $this->planner->plan($result->snapshot);
            $key = $this->fingerprint->key($result->snapshot, $plan);
            $html = $this->withImageBudget(fn () => $this->builder->build($plan));
            unset($result);

            foreach ($html->warnings as $warning) {
                if (in_array($warning['reason'], self::BLOCKING_GALLERY_REASONS, true)) {
                    return $this->retry($claim, 'gallery_image_'.$warning['reason']);
                }
            }

            if (now()->greaterThan($claim->claimedAt->addSeconds($this->policy('prepare_deadline_seconds')))) {
                return $this->retry($claim, 'prepare_deadline_exceeded');
            }
            if (now()->addSeconds((int) config('mr_ashraf.catalog.renderer.timeout') + self::LEASE_MARGIN_SECONDS)->greaterThan($claim->leaseExpiresAt)) {
                return $this->retry($claim, 'lease_too_short');
            }

            $reservation = $this->budget->reserve($this->budget->estimate($html->pageCount), now());
            if ($reservation === null) {
                $until = $this->budget->pause((int) now()->diffInSeconds($this->budget->nextDay(now())), now());

                return $this->defer($claim, 'render_budget_exhausted', $until);
            }

            $this->budget->waitForPacing();
            $temporary = $this->storage->temporaryPath();
            $render = $this->renderer->render($html->html, $temporary);
            if ($render->sent) {
                $this->budget->recordRequest();
            }
            $this->budget->settle($reservation, $this->budget->usage($render, $reservation), now());
            $pageCount = $html->pageCount;
            $warnings = $html->warnings;
            unset($html);

            Log::info('catalog.render_request', [
                'supplier_id' => $claim->supplierId, 'outcome' => $render->outcome, 'code' => $render->code,
                'duration_ms' => $render->durationMs, 'browser_ms' => $render->browserMs, 'reserved_ms' => $reservation['ms'],
            ]);

            if ($render->outcome !== PdfRenderResult::RATE_LIMITED) {
                $this->budget->recordAccepted();
            }

            switch ($render->outcome) {
                case PdfRenderResult::RATE_LIMITED:
                    return $this->defer($claim, 'renderer_'.$render->code, $this->budget->recordRateLimited($render->retryAfterSeconds, now()));
                case PdfRenderResult::AUTH:
                    // Pause every request, and count the attempt: a revoked token ends in `failed`.
                    Log::error('catalog.renderer_auth_failed', ['code' => $render->code]);
                    $this->budget->pause($this->policy('auth_failure_pause_seconds', 'renderer'), now());

                    return $this->retry($claim, 'renderer_'.$render->code);
                case PdfRenderResult::TRANSIENT:
                    return $this->retry($claim, 'renderer_'.$render->code);
                case PdfRenderResult::PERMANENT:
                    return $this->fail($claim, 'renderer_'.$render->code);
            }

            try {
                $pdf = $this->validator->validate($temporary, $pageCount);
            } catch (PdfValidationException $e) {
                Log::warning('catalog.pdf_rejected', ['supplier_id' => $claim->supplierId, 'reason' => $e->reason]);

                return in_array($e->reason, self::PERMANENT_PDF_REASONS, true) ? $this->fail($claim, $e->reason) : $this->retry($claim, $e->reason);
            }

            // Freshness: the authoritative state AFTER rendering must still be exactly K1.
            $now = now();
            $fresh = $this->readiness->evaluate($claim->supplierId, $now);
            if (! $fresh->available) {
                return $this->notReady($claim, $fresh->reasons);
            }
            $current = $this->fingerprint->key($fresh->snapshot, $this->planner->plan($fresh->snapshot));
            if (! $current->equals($key) || ($key->validUntil !== null && $key->validUntil->lessThanOrEqualTo($now))) {
                Log::info('catalog.content_changed', ['supplier_id' => $claim->supplierId, 'validity_passed' => $current->equals($key)]);

                return $this->churn($claim, 'content_changed');
            }

            return $this->publish($claim, $current, $temporary, $pdf, $warnings, $started);
        } catch (ImagePreparationException $e) {
            Log::warning('catalog.image_failed', ['supplier_id' => $claim->supplierId, 'reason' => $e->reason]);

            return in_array($e->reason, self::RETRYABLE_IMAGE_REASONS, true)
                ? $this->retry($claim, 'image_'.$e->reason)
                : $this->fail($claim, 'image_'.$e->reason);
        } catch (CatalogPayloadTooLargeException) {
            return $this->fail($claim, 'html_too_large');
        } catch (Throwable $e) {
            Log::error('catalog.generation_error', ['supplier_id' => $claim->supplierId, 'exception' => $e::class]);

            return $this->retry($claim, 'exception');
        } finally {
            if ($temporary !== null && is_file($temporary)) {
                @unlink($temporary);
            }
            Log::info('catalog.attempt_finished', ['supplier_id' => $claim->supplierId, 'attempt' => $claim->attempt, 'duration_ms' => (int) ((hrtime(true) - $started) / 1e6)]);
        }
    }

    /**
     * @param  list<array{context: string, path: string, reason: string}>  $warnings
     * @return array<string, mixed>
     */
    private function publish(CatalogClaim $claim, CatalogContentKey $key, string $temporary, ValidatedPdf $pdf, array $warnings, int $started): array
    {
        $path = $this->storage->publish($temporary, $claim->supplierId, $key->hash);
        // The replaced file's cleanup grace period starts now (before it stops being current).
        $this->storage->touch($claim->previousPdfPath);
        $now = now();

        // The same instant as the UPDATE below: never publish a key whose validity has ended.
        if ($key->validUntil !== null && $key->validUntil->lessThanOrEqualTo($now)) {
            $this->storage->delete($path);
            Log::info('catalog.content_changed', ['supplier_id' => $claim->supplierId, 'validity_passed' => true]);

            return $this->churn($claim, 'validity_expired');
        }

        $published = $this->write(fn () => $this->owned($claim)
            ->where('lease_expires_at', '>', $now)
            ->where(fn ($q) => $q->whereColumn('request_seq', 'claimed_seq')->orWhere('requested_key', $key->hash))
            ->update([
                'pdf_path' => $path,
                'pdf_content_hash' => $key->hash,
                'pdf_schema' => $key->schema,
                'pdf_bytes' => $pdf->bytes,
                'pdf_sha256' => $pdf->sha256,
                'pdf_pages' => $pdf->pageCount,
                'pdf_valid_until' => $key->validUntil,
                'published_at' => $now,
                'status' => SupplierCatalog::STATUS_IDLE,
                'attempts' => 0,
                'churn' => 0,
                'last_error_code' => null,
                'last_error_at' => null,
                'warnings' => $warnings === [] ? null : json_encode(array_map(
                    fn (array $w) => ['context' => $w['context'], 'reason' => $w['reason']],
                    $warnings,
                ), JSON_UNESCAPED_SLASHES),
            ] + $this->released($now, clearError: false)));

        if ($published) {
            Log::info('catalog.published', [
                'supplier_id' => $claim->supplierId, 'pages' => $pdf->pageCount, 'bytes' => $pdf->bytes,
                'warnings' => count($warnings), 'duration_ms' => (int) ((hrtime(true) - $started) / 1e6),
            ]);

            return ['status' => 'published', 'pages' => $pdf->pageCount, 'bytes' => $pdf->bytes];
        }

        $this->storage->delete($path);

        if (! $this->owned($claim)->exists()) {
            Log::warning('catalog.lease_lost', ['supplier_id' => $claim->supplierId, 'lease_token' => $claim->token]);

            return ['status' => 'lease_lost'];
        }
        if (! $this->owned($claim)->where('lease_expires_at', '>', now())->exists()) {
            // Overran the lease (nobody re-claimed yet): never publish late, count the attempt.
            return $this->retry($claim, 'lease_expired');
        }

        Log::info('catalog.superseded', ['supplier_id' => $claim->supplierId]);

        return $this->churn($claim, 'superseded_by_request');
    }

    /** @param list<string> $reasons */
    private function notReady(CatalogClaim $claim, array $reasons): array
    {
        $now = now();
        $this->transition($claim, ['status' => SupplierCatalog::STATUS_IDLE, 'attempts' => 0, 'churn' => 0, 'next_attempt_at' => null, 'last_error_code' => 'not_ready'], $now);
        Log::info('catalog.not_ready', ['supplier_id' => $claim->supplierId, 'reasons' => $reasons]);

        return ['status' => 'not_ready', 'reasons' => $reasons];
    }

    /** A failure that may pass: backoff, then failed after max_attempts. */
    private function retry(CatalogClaim $claim, string $code): array
    {
        if ($claim->attempt >= $this->policy('max_attempts')) {
            return $this->fail($claim, $code);
        }

        $now = now();
        $next = $now->copy()->addSeconds($this->backoff($claim->attempt));
        $this->transition($claim, ['status' => SupplierCatalog::STATUS_QUEUED, 'next_attempt_at' => $next, 'last_error_code' => $code], $now);
        Log::warning('catalog.retry_scheduled', ['supplier_id' => $claim->supplierId, 'code' => $code, 'attempt' => $claim->attempt, 'next_attempt_at' => $next->toIso8601String()]);

        return ['status' => 'retry', 'code' => $code];
    }

    private function fail(CatalogClaim $claim, string $code): array
    {
        $now = now();
        $this->transition($claim, ['status' => SupplierCatalog::STATUS_FAILED, 'next_attempt_at' => $now->copy()->addSeconds($this->policy('failed_cooldown_seconds')), 'last_error_code' => $code], $now);
        Log::warning('catalog.failed', ['supplier_id' => $claim->supplierId, 'code' => $code, 'attempt' => $claim->attempt]);

        return ['status' => 'failed', 'code' => $code];
    }

    /** Not the catalog's fault (rate limit, budget, credentials): re-queued, the attempt does not count. */
    private function defer(CatalogClaim $claim, string $code, CarbonImmutable $until): array
    {
        $now = now();
        $this->transition($claim, ['status' => SupplierCatalog::STATUS_QUEUED, 'attempts' => max(0, $claim->attempt - 1), 'next_attempt_at' => $until, 'last_error_code' => $code], $now);
        Log::warning('catalog.deferred', ['supplier_id' => $claim->supplierId, 'code' => $code, 'until' => $until->toIso8601String()]);

        return ['status' => 'deferred', 'code' => $code, 'until' => $until->toIso8601String()];
    }

    /** The render is outdated: re-queued at once for the latest state; failed after max_churn. */
    private function churn(CatalogClaim $claim, string $code): array
    {
        if ($claim->churn + 1 > $this->policy('max_churn')) {
            return $this->fail($claim, 'content_unstable');
        }

        $now = now();
        $this->transition($claim, ['status' => SupplierCatalog::STATUS_QUEUED, 'attempts' => max(0, $claim->attempt - 1), 'churn' => $claim->churn + 1, 'next_attempt_at' => null, 'last_error_code' => $code], $now);

        return ['status' => 'requeued', 'code' => $code];
    }

    /** One fenced write of this claim's row; logs when the lease was lost meanwhile. */
    private function transition(CatalogClaim $claim, array $values, CarbonInterface $now): void
    {
        if (! $this->write(fn () => $this->owned($claim)->update($values + $this->released($now)))) {
            Log::warning('catalog.lease_lost', ['supplier_id' => $claim->supplierId, 'lease_token' => $claim->token, 'intended' => $values['status']]);
        }
    }

    private function owned(CatalogClaim $claim): Builder
    {
        return DB::table('supplier_catalogs')
            ->where('id', $claim->catalogId)
            ->where('status', SupplierCatalog::STATUS_GENERATING)
            ->where('lease_owner', $claim->owner)
            ->where('lease_token', $claim->token);
    }

    /** @return array<string, mixed> */
    private function released(CarbonInterface $now, bool $clearError = true): array
    {
        return ['lease_owner' => null, 'lease_expires_at' => null, 'generation_started_at' => null, 'updated_at' => $now]
            + ($clearError ? ['last_error_at' => $now] : []);
    }

    private function backoff(int $attempt): int
    {
        $delays = $this->policy('backoff_seconds');

        return (int) ($delays[min(max($attempt, 1), count($delays)) - 1] ?? end($delays));
    }

    /**
     * Image decoding budget of this run: generation.image_memory_limit_bytes, never above the PHP
     * memory_limit or an explicitly configured catalog.images.memory_limit_bytes.
     */
    private function withImageBudget(Closure $build): mixed
    {
        $configured = config('mr_ashraf.catalog.images.memory_limit_bytes');
        $limits = array_filter([
            (int) $this->policy('image_memory_limit_bytes'),
            $this->iniBytes((string) ini_get('memory_limit')),
            $configured === null ? 0 : (int) $configured,
        ], fn (int $bytes) => $bytes > 0);

        config(['mr_ashraf.catalog.images.memory_limit_bytes' => $limits === [] ? null : min($limits)]);
        try {
            return $build();
        } finally {
            config(['mr_ashraf.catalog.images.memory_limit_bytes' => $configured]);
        }
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number, // -1 (unlimited) is filtered out
        };
    }

    private function write(Closure $update): int
    {
        return (int) DB::transaction($update, self::WRITE_ATTEMPTS);
    }

    private function find(int $supplierId): SupplierCatalog
    {
        return SupplierCatalog::query()->where('supplier_id', $supplierId)->firstOrFail();
    }

    private function policy(string $key, string $section = 'generation'): mixed
    {
        return config("mr_ashraf.catalog.{$section}.{$key}");
    }
}
