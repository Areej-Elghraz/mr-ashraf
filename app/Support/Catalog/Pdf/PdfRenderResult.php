<?php

namespace App\Support\Catalog\Pdf;

/**
 * Outcome of one render request. `code` is a short code (HTTP status / transport class / the
 * provider's numeric error code), never a response body or a credential. `durationMs` is the
 * wall time of the HTTP exchange only (upload, rendering, download) — an upper bound of the
 * browser time it can have used.
 *
 * ok           the body (a candidate PDF, still to be validated) is in the target file
 * rate_limited 429: no request before `retryAfterSeconds` (when given)
 * auth         401 / 403: credentials or permission — a configuration problem
 * transient    may succeed later (network, timeout, 408, 5xx, unexpected response)
 * permanent    the same request will fail again (400, 413, 422, …, oversized response)
 */
final readonly class PdfRenderResult
{
    public const OK = 'ok';

    public const RATE_LIMITED = 'rate_limited';

    public const AUTH = 'auth';

    public const TRANSIENT = 'transient';

    public const PERMANENT = 'permanent';

    public function __construct(
        public string $outcome,
        public string $code,
        public ?int $httpStatus = null,
        public ?int $browserMs = null,
        public ?int $retryAfterSeconds = null,
        public int $durationMs = 0,
        // false only when the request was refused locally before any byte was sent
        public bool $sent = true,
    ) {}

    public function ok(): bool
    {
        return $this->outcome === self::OK;
    }
}
