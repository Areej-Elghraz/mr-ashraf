<?php

namespace App\Support\Catalog\Content;

use Carbon\CarbonImmutable;

/**
 * The content key of one supplier's catalog (CatalogContentFingerprint): `hash` is the SHA-256 of
 * the canonical rendered content (schema `schema`). Two keys are equal only when supplier, schema
 * and hash are all equal.
 *
 * `validUntil` is NOT part of the hash: it is the latest time this key can stay correct without
 * a database write (Featured boundary, membership anniversary, Cairo year). It never proves
 * freshness — before publishing or delivering a PDF, a key must be recomputed from a fresh
 * snapshot and compared (S6 / S7).
 */
final readonly class CatalogContentKey
{
    public function __construct(
        public int $supplierId,
        public int $schema,
        public string $hash,
        public ?CarbonImmutable $validUntil,
    ) {}

    public function equals(self $other): bool
    {
        return $this->supplierId === $other->supplierId && $this->schema === $other->schema && hash_equals($this->hash, $other->hash);
    }
}
