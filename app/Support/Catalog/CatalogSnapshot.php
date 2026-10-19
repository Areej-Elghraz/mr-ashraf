<?php

namespace App\Support\Catalog;

use Carbon\CarbonImmutable;

/**
 * Immutable, model-free view of one Supplier's catalog data at evaluation time T
 * (CatalogSnapshotLoader). Sections are ordered by eligible product count DESC, then Parent
 * Category id ASC. Holds image identities, never image bytes.
 */
final readonly class CatalogSnapshot
{
    /**
     * @param  list<CategorySection>  $sections
     */
    public function __construct(
        public CarbonImmutable $evaluatedAt,
        public SupplierData $supplier,
        public array $sections,
    ) {}

    public function productsCount(): int
    {
        return array_sum(array_map(fn (CategorySection $section) => $section->productsCount(), $this->sections));
    }

    public function featuredCount(): int
    {
        $count = 0;
        foreach ($this->sections as $section) {
            foreach ($section->products as $product) {
                $count += $product->isFeatured ? 1 : 0;
            }
        }

        return $count;
    }

    /**
     * Every image the catalog references, keyed by a readable context (for readiness reports).
     *
     * @return array<string, ImageRef>
     */
    public function images(): array
    {
        $images = [];
        if ($this->supplier->logo) {
            $images['supplier.logo'] = $this->supplier->logo;
        }
        if ($this->supplier->catalogCover) {
            $images['supplier.catalog_cover'] = $this->supplier->catalogCover;
        }
        foreach ($this->sections as $section) {
            if ($section->image) {
                $images["category.{$section->categoryId}.image"] = $section->image;
            }
            if ($section->catalogCover) {
                $images["category.{$section->categoryId}.catalog_cover"] = $section->catalogCover;
            }
            foreach ($section->products as $product) {
                foreach ($product->images as $i => $image) {
                    $images["product.{$product->id}.image.".($i + 1)] = $image;
                }
            }
        }

        return $images;
    }
}
