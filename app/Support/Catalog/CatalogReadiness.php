<?php

namespace App\Support\Catalog;

use Carbon\CarbonInterface;

/**
 * Whether a Supplier's catalog can be generated at time T. All rules are evaluated on ONE
 * consistent CatalogSnapshot (never on separate, possibly diverging reads):
 *
 * 1. the catalog feature is enabled (config mr_ashraf.catalog.enabled);
 * 2. the Supplier is public (visible, not soft-deleted);
 * 3. it has at least config mr_ashraf.catalog.min_products publicly eligible Products;
 * 4. it has a catalog_cover;
 * 5. every Parent Category in its catalog has a catalog_cover (Child Categories never need one);
 * 6. every mandatory image exists on the public disk: Supplier logo and catalog cover, each
 *    Parent's image (TOC) and catalog cover, and each Product's image 1 (grid card / Featured
 *    hero) — every Product has at least one image. Optional Featured gallery images whose file is
 *    missing are skipped by the loader and only reported in `warnings`;
 * 7. every mandatory image path is valid (CatalogImagePath: no traversal, URL or path outside the
 *    upload directories) — reported separately as `invalidPaths`, never resolved on disk.
 */
class CatalogReadiness
{
    public function __construct(private readonly CatalogSnapshotLoader $loader) {}

    public function evaluate(int $supplierId, ?CarbonInterface $at = null): CatalogReadinessResult
    {
        $minProducts = (int) config('mr_ashraf.catalog.min_products');

        if (! config('mr_ashraf.catalog.enabled')) {
            return new CatalogReadinessResult(false, [CatalogReadinessResult::DISABLED], 0, $minProducts, [], [], null);
        }

        $snapshot = $this->loader->load($supplierId, $at);

        if ($snapshot === null) {
            return new CatalogReadinessResult(false, [CatalogReadinessResult::SUPPLIER_UNAVAILABLE], 0, $minProducts, [], [], null);
        }

        $reasons = [];

        if ($snapshot->productsCount() < $minProducts) {
            $reasons[] = CatalogReadinessResult::NOT_ENOUGH_PRODUCTS;
        }

        if ($snapshot->supplier->catalogCover === null) {
            $reasons[] = CatalogReadinessResult::MISSING_SUPPLIER_CATALOG_COVER;
        }

        $missingParentCovers = [];
        foreach ($snapshot->sections as $section) {
            if ($section->catalogCover === null) {
                $missingParentCovers[] = ['id' => $section->categoryId, 'name' => $section->name];
            }
        }
        if ($missingParentCovers !== []) {
            $reasons[] = CatalogReadinessResult::MISSING_PARENT_CATALOG_COVERS;
        }

        $missingFiles = [];
        $invalidPaths = [];
        foreach ($snapshot->images() as $context => $image) {
            if (! $image->pathIsValid) {
                $invalidPaths[] = ['context' => $context, 'path' => $image->path];
            } elseif (! $image->exists) {
                $missingFiles[] = ['context' => $context, 'path' => $image->path];
            }
        }
        // Required images that are not set at all (a set catalog_cover is checked above).
        if ($snapshot->supplier->logo === null) {
            $missingFiles[] = ['context' => 'supplier.logo', 'path' => ''];
        }
        foreach ($snapshot->sections as $section) {
            if ($section->image === null) {
                $missingFiles[] = ['context' => "category.{$section->categoryId}.image", 'path' => ''];
            }
            foreach ($section->products as $product) {
                if ($product->images === []) {
                    $missingFiles[] = ['context' => "product.{$product->id}.image.1", 'path' => ''];
                }
            }
        }
        if ($missingFiles !== []) {
            $reasons[] = CatalogReadinessResult::MISSING_IMAGE_FILES;
        }
        if ($invalidPaths !== []) {
            $reasons[] = CatalogReadinessResult::INVALID_IMAGE_PATHS;
        }

        // Skipped optional gallery images never block the catalog.
        $warnings = [];
        foreach ($snapshot->sections as $section) {
            foreach ($section->products as $product) {
                foreach ($product->skippedGalleryImages as $path) {
                    $warnings[] = ['context' => "product.{$product->id}.gallery", 'path' => $path];
                }
            }
        }

        return new CatalogReadinessResult(
            available: $reasons === [],
            reasons: $reasons,
            eligibleProductsCount: $snapshot->productsCount(),
            minProducts: $minProducts,
            missingParentCovers: $missingParentCovers,
            missingFiles: $missingFiles,
            snapshot: $snapshot,
            warnings: $warnings,
            invalidPaths: $invalidPaths,
        );
    }
}
