<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\SupplierCatalog;
use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\Content\CatalogContentFingerprint;
use App\Support\Catalog\Content\CatalogContentKey;
use App\Support\CatalogDelivery\CatalogDownload;
use App\Support\CatalogDelivery\CatalogDownloadName;
use App\Support\CatalogDelivery\CatalogEligibility;
use App\Support\CatalogDelivery\CatalogPublicState;
use App\Support\CatalogDelivery\CatalogStatusReader;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Public catalog request and verified download (S7), on top of CatalogGenerationService (S6).
 *
 * Freshness: both entry points evaluate readiness and compute the current content key K from a
 * fresh snapshot (S2–S5) at T. A stored PDF is offered only when its pdf_content_hash and
 * pdf_schema equal K, its validity has not ended at T and its file is usable (published-path
 * form inside the Supplier's own directory, regular file, published size); a download is then
 * streamed from a handle opened and checked (fstat) before the response is sent. Otherwise the
 * current version is requested (or joined). The supplier_catalogs row is read AFTER the
 * snapshot, so a publication in between can only make the check fail (never pass wrongly).
 *
 * Request policy — the decision is taken from the row:
 *   ready   fresh PDF + usable file                         → nothing to record
 *   join    queued / generating, requested_key = K or null  → nothing to record (no request_seq /
 *           requested_at change: the pending render keeps its place and its publish condition)
 *   wait    failed, cooldown running                        → nothing to record
 *   request otherwise                                       → CatalogGenerationService::request(K)
 *   repair  idle, PDF current for K but its file unusable   → request(null) (S6 short-circuits a
 *           request whose key equals the published one, so only a key-less request re-queues it)
 *
 * Concurrency: every request() call — and therefore every transition of an idle or failed row,
 * which only request() performs (the worker only writes queued / generating rows) — happens in
 * this class, under the per-Supplier lock `catalog-request:{id}`, after re-reading the row. So a
 * repair's request(null) can only hit a row still idle: it queues it and can never fall on a
 * running render (where a null key would break that render's publish condition). A repair is
 * limited to one per Supplier per repair_cooldown_seconds, recorded only once the row was
 * actually queued; the cooldown never blocks a join, a ready PDF or a regular request.
 * CatalogGenerationService::request() must not be called from anywhere else.
 *
 * Unavailable catalogs use the public reason codes of CatalogEligibility. While generation is
 * blocked by a missing renderer configuration, a current stored PDF is still offered, but nothing
 * is requested or joined (no work is queued that no worker can run): the answer is unavailable /
 * temporarily_unavailable. A renderer pause or an exhausted budget does not block a request: it
 * stays queued and is reported as delayed.
 */
class CatalogDeliveryService
{
    private const READY = 'ready';

    private const JOIN = 'join';

    private const WAIT = 'wait';

    private const REQUEST = 'request';

    private const REPAIR = 'repair';

    public function __construct(
        private readonly CatalogReadiness $readiness,
        private readonly CatalogPlanner $planner,
        private readonly CatalogContentFingerprint $fingerprint,
        private readonly CatalogGenerationService $generation,
        private readonly CatalogStatusReader $reader,
        private readonly CatalogEligibility $eligibility,
    ) {}

    /** POST: the verified-ready catalog, or the state of the (requested / joined) generation. */
    public function prepare(Supplier $supplier): CatalogPublicState
    {
        $current = $this->current($supplier);
        if ($current instanceof CatalogPublicState) {
            return $current;
        }
        [$key, $at] = $current;

        $row = $this->reader->row($supplier->id);
        if ($this->decide($row, $key, $at) === self::READY) {
            return CatalogPublicState::ready($supplier->id, $this->reader->catalogMeta($supplier, $row));
        }

        return $this->ensureRequested($supplier, $key, $at);
    }

    /** Download: an open, verified handle on the current PDF, or the state to answer instead. */
    public function download(Supplier $supplier): CatalogDownload
    {
        $current = $this->current($supplier);
        if ($current instanceof CatalogPublicState) {
            return CatalogDownload::instead($current);
        }
        [$key, $at] = $current;

        $row = $this->reader->row($supplier->id);
        if ($this->decide($row, $key, $at) === self::READY && ($path = $this->reader->usablePath($row)) !== null
            && ($handle = $this->open($row, $path)) !== null) {
            Log::info('catalog.download_served', ['supplier_id' => $supplier->id, 'bytes' => $row->pdf_bytes]);

            return CatalogDownload::file($handle, (int) $row->pdf_bytes, CatalogDownloadName::contentDisposition($supplier->name));
        }

        return CatalogDownload::instead($this->ensureRequested($supplier, $key, $at));
    }

    /**
     * Readiness + content key at now, or the unavailable state.
     *
     * @return array{0: CatalogContentKey, 1: CarbonImmutable}|CatalogPublicState
     */
    private function current(Supplier $supplier): array|CatalogPublicState
    {
        if (! config('mr_ashraf.catalog.enabled')) {
            return CatalogPublicState::unavailable($supplier->id, CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE);
        }

        $result = $this->readiness->evaluate($supplier->id, now());
        if (($reason = CatalogEligibility::reasonCode($result)) !== null) {
            return CatalogPublicState::unavailable($supplier->id, $reason);
        }

        try {
            $key = $this->fingerprint->key($result->snapshot, $this->planner->plan($result->snapshot));
        } catch (RuntimeException $e) {
            // A required design file (stylesheet, font, logo, default Supplier cover) is missing or
            // unreadable: the fingerprint fails closed, so no catalog is offered or served.
            Log::error('catalog.assets_unavailable', ['supplier_id' => $supplier->id, 'error' => $e->getMessage()]);

            return CatalogPublicState::unavailable($supplier->id, CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE);
        }

        return [$key, $result->snapshot->evaluatedAt];
    }

    private function decide(?SupplierCatalog $row, CatalogContentKey $key, CarbonImmutable $at): string
    {
        if ($row === null) {
            return self::REQUEST;
        }

        $current = $this->publishedFor($row, $key, $at);
        if ($current && $this->reader->usablePath($row) !== null) {
            return self::READY;
        }

        return match ($row->status) {
            // A key-less pending request (a repair) renders the latest content at its claim, and
            // the worker's own freshness check rejects anything older: joining it is safe.
            SupplierCatalog::STATUS_QUEUED, SupplierCatalog::STATUS_GENERATING => $row->requested_key === null || hash_equals($row->requested_key, $key->hash)
                ? self::JOIN
                : self::REQUEST,
            SupplierCatalog::STATUS_FAILED => $row->next_attempt_at !== null && $row->next_attempt_at->greaterThan($at) ? self::WAIT : self::REQUEST,
            default => $current ? self::REPAIR : self::REQUEST,
        };
    }

    /** The row's published PDF was rendered from exactly K and is still valid at T (file not checked). */
    private function publishedFor(SupplierCatalog $row, CatalogContentKey $key, CarbonImmutable $at): bool
    {
        return $row->pdf_path !== null
            && is_string($row->pdf_content_hash) && hash_equals($row->pdf_content_hash, $key->hash)
            && $row->pdf_schema === $key->schema
            && ($row->pdf_valid_until === null || $row->pdf_valid_until->greaterThan($at));
    }

    /** Records (or joins) the generation of K under the per-Supplier lock; returns the resulting state. */
    private function ensureRequested(Supplier $supplier, CatalogContentKey $key, CarbonImmutable $at): CatalogPublicState
    {
        $row = $this->reader->row($supplier->id);
        $decision = $this->decide($row, $key, $at);

        if ($decision !== self::READY && $this->eligibility->generationBlocked()) {
            return CatalogPublicState::unavailable($supplier->id, CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE);
        }

        if (in_array($decision, [self::REQUEST, self::REPAIR], true)) {
            $policy = config('mr_ashraf.catalog.public');
            $lock = Cache::lock('catalog-request:'.$supplier->id, (int) $policy['request_lock_seconds']);

            try {
                $lock->block((int) $policy['request_lock_wait_seconds']);
            } catch (LockTimeoutException) {
                // Another request for this Supplier is being recorded right now.
                $state = $this->reader->fromRow($supplier, $this->reader->row($supplier->id), now());

                return $state->state === CatalogPublicState::NOT_REQUESTED
                    ? CatalogPublicState::pending($supplier->id, CatalogPublicState::QUEUED, (int) $policy['poll_interval_seconds'])
                    : $state;
            }

            try {
                // Decide again on the row as it is now, with no other request() possible meanwhile.
                $row = $this->reader->row($supplier->id);
                $decision = $this->decide($row, $key, $at);

                if ($decision === self::REQUEST) {
                    $this->generation->request($supplier->id, $key->hash);
                } elseif ($decision === self::REPAIR && ($blocked = $this->repair($supplier, $row)) !== null) {
                    return $blocked;
                }
            } catch (InvalidArgumentException) {
                // The Supplier was removed meanwhile.
                return CatalogPublicState::unavailable($supplier->id, CatalogPublicState::REASON_NOT_ELIGIBLE);
            } finally {
                $lock->release();
            }

            $row = $this->reader->row($supplier->id);
        }

        if ($decision === self::READY) {
            return CatalogPublicState::ready($supplier->id, $this->reader->catalogMeta($supplier, $row));
        }

        return $this->reader->fromRow($supplier, $row, now());
    }

    /**
     * Re-queues an idle row whose current PDF file is unusable (caller holds the lock and has just
     * seen the row idle). Returns the state to answer when the repair cooldown blocks it.
     */
    private function repair(Supplier $supplier, SupplierCatalog $row): ?CatalogPublicState
    {
        $cooldownKey = 'catalog:repair:'.$supplier->id;
        $until = Cache::get($cooldownKey);
        $now = now()->getTimestamp();
        if (is_int($until) && $until > $now) {
            return CatalogPublicState::delayed($supplier->id, $until - $now, CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE);
        }

        $before = (int) $row->request_seq;
        $this->generation->request($supplier->id, null);

        $after = $this->reader->row($supplier->id);
        if ($after?->status === SupplierCatalog::STATUS_QUEUED && (int) $after->request_seq > $before) {
            $cooldown = (int) config('mr_ashraf.catalog.public.repair_cooldown_seconds');
            Cache::put($cooldownKey, $now + $cooldown, $cooldown);
            Log::warning('catalog.repair_requested', ['supplier_id' => $supplier->id]);
        }

        return null;
    }

    /** @return resource|null the opened file when it is still the regular file of the published size */
    private function open(SupplierCatalog $row, string $path): mixed
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }

        $stat = fstat($handle);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || (int) $stat['size'] !== (int) $row->pdf_bytes) {
            fclose($handle);

            return null;
        }

        return $handle;
    }
}
