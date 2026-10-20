<?php

namespace App\Support\CatalogDelivery;

/**
 * The public, API-level state of one Supplier's catalog (S7). Conceptual only: it is derived
 * from supplier_catalogs and never stored. `action` tells the client what to do next:
 *
 *   download  a PDF appears ready (status) or was just verified fresh (request)
 *   poll      generation is pending: ask the status again after poll_after_seconds
 *   request   nothing is pending: a new request is accepted (only on a user action)
 *   stop      stop polling (delayed, failed, unavailable); retry_after_seconds when known
 *
 * `reasonCode` is a stable public code — never an internal error code, a path, an id or a count:
 *
 *   not_enough_products      fewer than the minimum of publicly eligible Products
 *   missing_required_images  a required cover / image is not set, its file is missing or its
 *                            stored path is invalid
 *   not_eligible             not eligible, detail unknown (status: the row records no detail)
 *   temporarily_unavailable  feature off, renderer not configured, renderer paused (rate limit,
 *                            authentication, daily budget) or the worker is not running
 *   long_wait                a known queue position or retry backoff beyond the polling window
 *   generation_failed        generation failed after the worker's own retries
 *
 * Outside App\Support\Catalog on purpose: that tree is part of the catalog asset fingerprint
 * (CatalogAssets::fileList), and delivery code must not change the content key of every PDF.
 */
final readonly class CatalogPublicState
{
    public const READY = 'ready';

    public const QUEUED = 'queued';

    public const GENERATING = 'generating';

    public const DELAYED = 'delayed';

    public const FAILED = 'failed';

    public const UNAVAILABLE = 'unavailable';

    public const NOT_REQUESTED = 'not_requested';

    public const ACTION_DOWNLOAD = 'download';

    public const ACTION_POLL = 'poll';

    public const ACTION_REQUEST = 'request';

    public const ACTION_STOP = 'stop';

    public const REASON_NOT_ENOUGH_PRODUCTS = 'not_enough_products';

    public const REASON_MISSING_REQUIRED_IMAGES = 'missing_required_images';

    public const REASON_NOT_ELIGIBLE = 'not_eligible';

    public const REASON_TEMPORARILY_UNAVAILABLE = 'temporarily_unavailable';

    public const REASON_LONG_WAIT = 'long_wait';

    public const REASON_GENERATION_FAILED = 'generation_failed';

    /**
     * @param  array{pages: int|null, bytes: int|null, published_at: string|null, file_name: string}|null  $catalog
     */
    private function __construct(
        public int $supplierId,
        public string $state,
        public string $action,
        public ?int $pollAfterSeconds = null,
        public ?int $retryAfterSeconds = null,
        public ?string $reasonCode = null,
        public ?array $catalog = null,
    ) {}

    /** @param array{pages: int|null, bytes: int|null, published_at: string|null, file_name: string} $catalog */
    public static function ready(int $supplierId, array $catalog): self
    {
        return new self($supplierId, self::READY, self::ACTION_DOWNLOAD, catalog: $catalog);
    }

    public static function pending(int $supplierId, string $state, int $pollAfterSeconds): self
    {
        return new self($supplierId, $state, self::ACTION_POLL, pollAfterSeconds: max(1, $pollAfterSeconds));
    }

    /** Accepted, but not expected to be ready within the polling window (or blocked): stop polling. */
    public static function delayed(int $supplierId, int $retryAfterSeconds, string $reasonCode): self
    {
        return new self($supplierId, self::DELAYED, self::ACTION_STOP, retryAfterSeconds: max(1, $retryAfterSeconds), reasonCode: $reasonCode);
    }

    /** Failed: stop until the cooldown ends ($retryAfterSeconds), or request again when it has ended (null). */
    public static function failed(int $supplierId, ?int $retryAfterSeconds): self
    {
        return $retryAfterSeconds === null
            ? new self($supplierId, self::FAILED, self::ACTION_REQUEST, reasonCode: self::REASON_GENERATION_FAILED)
            : new self($supplierId, self::FAILED, self::ACTION_STOP, retryAfterSeconds: max(1, $retryAfterSeconds), reasonCode: self::REASON_GENERATION_FAILED);
    }

    public static function unavailable(int $supplierId, string $reasonCode): self
    {
        return new self($supplierId, self::UNAVAILABLE, self::ACTION_STOP, reasonCode: $reasonCode);
    }

    public static function notRequested(int $supplierId): self
    {
        return new self($supplierId, self::NOT_REQUESTED, self::ACTION_REQUEST);
    }

    /** Generation is (or will be) in progress: the request was accepted. */
    public function isPending(): bool
    {
        return in_array($this->state, [self::QUEUED, self::GENERATING, self::DELAYED], true);
    }

    /** Value of the Retry-After header, when this state carries one. */
    public function retryAfterHeader(): ?int
    {
        return $this->pollAfterSeconds ?? $this->retryAfterSeconds;
    }
}
