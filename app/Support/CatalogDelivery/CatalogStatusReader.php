<?php

namespace App\Support\CatalogDelivery;

use App\Models\Supplier;
use App\Models\SupplierCatalog;
use App\Support\Catalog\Generation\CatalogRenderBudget;
use App\Support\Catalog\Pdf\CatalogPdfStorage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Cheap public catalog state for Smart Polling: derived from the supplier_catalogs row only
 * (plus, for a queued row, the renderer pause and the number of catalogs ahead in the claim
 * order — and only when it has waited past the stall threshold, one aggregate of worker
 * timestamps — and, for an idle row with a PDF, two file stats). It never loads the catalog
 * snapshot, never builds the page plan, never computes a content key and never writes.
 *
 * `ready` here is a HINT: the stored PDF looks usable and nothing newer is pending, but catalog
 * data may have changed since it was rendered. Only CatalogDeliveryService (request / download)
 * establishes freshness, by recomputing the content key.
 */
class CatalogStatusReader
{
    /** last_error_code of a 401 / 403 renderer answer (`renderer_http_{status}[:provider code]`, S6). */
    private const AUTH_FAILURE_CODES = ['renderer_http_401%', 'renderer_http_403%'];

    public function __construct(
        private readonly CatalogPdfStorage $storage,
        private readonly CatalogRenderBudget $budget,
    ) {}

    public function row(int $supplierId): ?SupplierCatalog
    {
        return SupplierCatalog::query()->where('supplier_id', $supplierId)->first();
    }

    public function status(Supplier $supplier, CarbonInterface $now): CatalogPublicState
    {
        if (! config('mr_ashraf.catalog.enabled')) {
            return CatalogPublicState::unavailable($supplier->id, CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE);
        }

        return $this->fromRow($supplier, $this->row($supplier->id), $now);
    }

    public function fromRow(Supplier $supplier, ?SupplierCatalog $row, CarbonInterface $now): CatalogPublicState
    {
        if ($row === null) {
            return CatalogPublicState::notRequested($supplier->id);
        }

        return match ($row->status) {
            SupplierCatalog::STATUS_QUEUED => $this->queued($supplier, $row, $now),
            SupplierCatalog::STATUS_GENERATING => $this->generating($supplier, $row, $now),
            SupplierCatalog::STATUS_FAILED => CatalogPublicState::failed(
                $supplier->id,
                $row->next_attempt_at !== null && $row->next_attempt_at->greaterThan($now) ? $this->secondsUntil($row->next_attempt_at, $now) : null,
            ),
            default => $this->idle($supplier, $row, $now),
        };
    }

    /**
     * Absolute path of the row's published PDF when it is usable: a published-path form, inside
     * this Supplier's own directory, a regular file (not a link) whose size is the published size.
     */
    public function usablePath(SupplierCatalog $row): ?string
    {
        $relative = $row->pdf_path;
        if (! CatalogPdfStorage::isPublishedPath($relative) || ! str_starts_with((string) $relative, 'pdfs/'.$row->supplier_id.'/')
            || $row->pdf_bytes === null || $row->pdf_bytes <= 0) {
            return null;
        }

        $path = $this->storage->absolutePath($relative);
        if ($path === null || is_link($path)) {
            return null;
        }
        clearstatcache(true, $path);

        return @filesize($path) === $row->pdf_bytes ? $path : null;
    }

    /** @return array{pages: int|null, bytes: int|null, published_at: string|null, file_name: string} */
    public function catalogMeta(Supplier $supplier, SupplierCatalog $row): array
    {
        return [
            'pages' => $row->pdf_pages,
            'bytes' => $row->pdf_bytes,
            'published_at' => $row->published_at?->toJSON(),
            'file_name' => CatalogDownloadName::for($supplier->name),
        ];
    }

    private function idle(Supplier $supplier, SupplierCatalog $row, CarbonInterface $now): CatalogPublicState
    {
        if ($row->last_error_code === 'not_ready') {
            return CatalogPublicState::unavailable($supplier->id, CatalogPublicState::REASON_NOT_ELIGIBLE);
        }

        $valid = $row->pdf_valid_until === null || $row->pdf_valid_until->greaterThan($now);
        if ($row->last_error_code === null && $row->pdf_path !== null && $valid && $this->usablePath($row) !== null) {
            return CatalogPublicState::ready($supplier->id, $this->catalogMeta($supplier, $row));
        }

        return CatalogPublicState::notRequested($supplier->id);
    }

    /**
     * Known minimum wait = max(retry backoff, renderer pause) + catalogs ahead x
     * seconds_per_queued_catalog. The backoff (next_attempt_at) and the pause (429, 401 / 403,
     * daily budget) are exact; the queue term is a lower bound (one claim per worker run, one run
     * per cron minute; rows ahead wait out a pause too). Then:
     *
     * 1. due, not paused, and no worker opportunity for stall_threshold_seconds (see stalled())
     *    → delayed / temporarily_unavailable;
     * 2. known wait > delayed_threshold_seconds (the frontend polling window) → delayed:
     *    temporarily_unavailable when the renderer pause alone exceeds it, otherwise long_wait;
     * 3. otherwise → poll, poll_after_seconds = the known wait within
     *    [poll_interval_seconds, max_poll_interval_seconds].
     */
    private function queued(Supplier $supplier, SupplierCatalog $row, CarbonInterface $now): CatalogPublicState
    {
        $policy = config('mr_ashraf.catalog.public');
        $window = (int) $policy['delayed_threshold_seconds'];
        $due = $row->next_attempt_at === null || $row->next_attempt_at->lessThanOrEqualTo($now);

        $backoff = $due ? 0 : $this->secondsUntil($row->next_attempt_at, $now);
        $pausedUntil = $this->budget->pausedUntil($now);
        $pause = $pausedUntil === null ? 0 : $this->secondsUntil($pausedUntil, $now);
        $ahead = $due ? $this->catalogsAhead($row, $now) : 0;
        $known = max($backoff, $pause) + $ahead * (int) $policy['seconds_per_queued_catalog'];

        if ($due && $pausedUntil === null && $this->stalled($row, $now)) {
            return CatalogPublicState::delayed($supplier->id, (int) $policy['stall_threshold_seconds'], CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE);
        }

        if ($known > $window) {
            return CatalogPublicState::delayed($supplier->id, $known, $pause > $window
                ? CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE
                : CatalogPublicState::REASON_LONG_WAIT);
        }

        return CatalogPublicState::pending($supplier->id, CatalogPublicState::QUEUED,
            min((int) $policy['max_poll_interval_seconds'], max((int) $policy['poll_interval_seconds'], $known)));
    }

    /**
     * The worker is not running: this due, unpaused row has had no worker opportunity for more
     * than stall_threshold_seconds. The last opportunity is the latest of
     * - this row becoming claimable (requested_at, next_attempt_at, updated_at);
     * - any worker activity, from timestamps only the worker writes: a claim (lease_expires_at,
     *   in the future while a render runs), a publication (published_at), any other transition
     *   or lease recovery (last_error_at);
     * - the end of a renderer pause, derived from persisted data (the pause itself lives in the
     *   cache and is gone once it has passed): a 429 or budget deferral re-queues the row with
     *   next_attempt_at = the pause end; a 401 / 403 records its last_error_at, the pause ending
     *   auth_failure_pause_seconds later; the daily budget resumes at UTC midnight (pausedUntil)
     *   or budget_reset_delay_seconds later (a refused reservation).
     * So after any pause, queue or long render the worker gets the full threshold to resume.
     */
    private function stalled(SupplierCatalog $row, CarbonInterface $now): bool
    {
        $stall = (int) config('mr_ashraf.catalog.public.stall_threshold_seconds');
        $since = max(0, ...array_map(fn (?CarbonInterface $t) => $t?->getTimestamp() ?? 0, [$row->requested_at, $row->next_attempt_at, $row->updated_at]));
        if ($now->getTimestamp() - $since <= $stall) {
            return false; // the usual case: no further query
        }

        $activity = DB::table('supplier_catalogs')
            ->selectRaw('MAX(published_at) as published, MAX(last_error_at) as transitioned, MAX(lease_expires_at) as leased')
            ->selectRaw('MAX(CASE WHEN status = ? AND next_attempt_at <= ? THEN next_attempt_at END) as resumed', [SupplierCatalog::STATUS_QUEUED, $now])
            ->selectRaw('MAX(CASE WHEN last_error_code LIKE ? OR last_error_code LIKE ? THEN last_error_at END) as auth_failed', self::AUTH_FAILURE_CODES)
            ->first();

        $timestamp = fn (?string $value) => $value === null ? 0 : CarbonImmutable::parse($value)->getTimestamp();
        $authFailed = $timestamp($activity->auth_failed);
        $midnight = CarbonImmutable::instance($now)->utc()->startOfDay();
        $budgetReset = $midnight->addSeconds((int) config('mr_ashraf.catalog.renderer.budget_reset_delay_seconds'));

        $last = max(
            $since,
            $timestamp($activity->published),
            $timestamp($activity->transitioned),
            $timestamp($activity->leased),
            $timestamp($activity->resumed),
            $authFailed === 0 ? 0 : min($now->getTimestamp(), $authFailed + (int) config('mr_ashraf.catalog.renderer.auth_failure_pause_seconds')),
            $budgetReset->lessThanOrEqualTo($now) ? $budgetReset->getTimestamp() : $midnight->getTimestamp(),
        );

        return $now->getTimestamp() - $last > $stall;
    }

    private function generating(Supplier $supplier, SupplierCatalog $row, CarbonInterface $now): CatalogPublicState
    {
        $policy = config('mr_ashraf.catalog.public');
        $stall = (int) $policy['stall_threshold_seconds'];

        // The lease ran out long ago and nobody recovered it: the worker is not running.
        if ($row->lease_expires_at !== null && $now->getTimestamp() - $row->lease_expires_at->getTimestamp() > $stall) {
            return CatalogPublicState::delayed($supplier->id, $stall, CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE);
        }

        return CatalogPublicState::pending($supplier->id, CatalogPublicState::GENERATING, (int) $policy['poll_interval_seconds']);
    }

    /** Due queued catalogs claimed before this one (claim order: requested_at, then id). */
    private function catalogsAhead(SupplierCatalog $row, CarbonInterface $now): int
    {
        return SupplierCatalog::query()
            ->where('status', SupplierCatalog::STATUS_QUEUED)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))
            ->where(fn ($q) => $row->requested_at === null
                ? $q->whereNull('requested_at')->where('id', '<', $row->id)
                : $q->whereNull('requested_at')
                    ->orWhere('requested_at', '<', $row->requested_at)
                    ->orWhere(fn ($q) => $q->where('requested_at', $row->requested_at)->where('id', '<', $row->id)))
            ->count();
    }

    private function secondsUntil(CarbonInterface $until, CarbonInterface $now): int
    {
        return max(1, $until->getTimestamp() - $now->getTimestamp());
    }
}
