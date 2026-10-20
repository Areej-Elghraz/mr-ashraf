<?php

namespace App\Support\Catalog\Generation;

use Carbon\CarbonImmutable;

/**
 * One worker's claim of a supplier_catalogs row. Every later write of that worker is conditional
 * on (status = generating, lease_owner = owner, lease_token = token): once the lease expired and
 * another worker re-claimed the row (new owner, token + 1), these writes affect nothing.
 */
final readonly class CatalogClaim
{
    public function __construct(
        public int $catalogId,
        public int $supplierId,
        public string $owner,
        public int $token,
        public int $attempt,
        public int $churn,
        public int $claimedSeq,
        public CarbonImmutable $claimedAt,
        public CarbonImmutable $leaseExpiresAt,
        public ?string $previousPdfPath,
    ) {}
}
