<?php

namespace App\Support\Catalog;

/**
 * The Supplier values the catalog templates need, materialized at the snapshot time.
 * `membershipYears`: completed years since created_at at T (never negative).
 */
final readonly class SupplierData
{
    public function __construct(
        public int $id,
        public string $name,
        public string $manager,
        public ?string $description,
        public bool $isVerified,
        public ?string $phone,
        public ?string $whatsapp,
        public int $membershipYears,
        public ?ImageRef $logo,
        public ?ImageRef $catalogCover,
    ) {}
}
