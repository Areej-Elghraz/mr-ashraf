<?php

namespace App\Support\Catalog;

/**
 * Outcome of CatalogReadiness. `available` is true only when `reasons` is empty. The snapshot is
 * returned whenever the Supplier could be loaded, so a later step can reuse it instead of
 * reading the database again.
 */
final readonly class CatalogReadinessResult
{
    public const DISABLED = 'catalog_disabled';

    public const SUPPLIER_UNAVAILABLE = 'supplier_unavailable';

    public const NOT_ENOUGH_PRODUCTS = 'not_enough_products';

    public const MISSING_SUPPLIER_CATALOG_COVER = 'missing_supplier_catalog_cover';

    public const MISSING_PARENT_CATALOG_COVERS = 'missing_parent_catalog_covers';

    public const MISSING_IMAGE_FILES = 'missing_image_files';

    /**
     * @param  list<string>  $reasons
     * @param  list<array{id: int, name: string}>  $missingParentCovers
     * @param  list<array{context: string, path: string}>  $missingFiles
     * @param  list<array{context: string, path: string}>  $warnings  non-blocking: skipped optional Featured gallery images
     */
    public function __construct(
        public bool $available,
        public array $reasons,
        public int $eligibleProductsCount,
        public int $minProducts,
        public array $missingParentCovers,
        public array $missingFiles,
        public ?CatalogSnapshot $snapshot,
        public array $warnings = [],
    ) {}
}
