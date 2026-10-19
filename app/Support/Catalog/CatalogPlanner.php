<?php

namespace App\Support\Catalog;

use App\Support\Catalog\Plan\CatalogPlan;
use App\Support\Catalog\Plan\CategoryCoverPage;
use App\Support\Catalog\Plan\ClosingPage;
use App\Support\Catalog\Plan\CoverPage;
use App\Support\Catalog\Plan\FeaturedProduct;
use App\Support\Catalog\Plan\FeaturedProductPage;
use App\Support\Catalog\Plan\GridProduct;
use App\Support\Catalog\Plan\ProductGridPage;
use App\Support\Catalog\Plan\TocEntry;
use App\Support\Catalog\Plan\TocPage;
use InvalidArgumentException;

/**
 * Turns a CatalogSnapshot into the immutable page plan (pure: no database, no files, no clock).
 * Order and counting (catalog-templates/README.md §3):
 *
 *   1 cover page
 *   ceil(sections / 6) TOC pages — 6 Parent Categories per page, running index, no page numbers
 *   per section (snapshot order): 1 category cover, then ordinary grid pages (4 per page) and
 *     Featured pages (1 per product) interleaved: grid, featured, grid, featured, … ; when one
 *     kind runs out the remaining pages of the other follow
 *   1 closing page
 *
 * Products keep the snapshot order (created_at DESC, id DESC) within each kind. Pages are numbered
 * 1..n in document order.
 */
class CatalogPlanner
{
    public const TOC_ROWS_PER_PAGE = 6;

    public const GRID_PRODUCTS_PER_PAGE = 4;

    public function plan(CatalogSnapshot $snapshot): CatalogPlan
    {
        if ($snapshot->sections === []) {
            throw new InvalidArgumentException('A catalog needs at least one category section.');
        }

        $pages = [];
        $number = function () use (&$pages): int {
            return count($pages) + 1;
        };

        $pages[] = new CoverPage($number(), $snapshot->supplier->catalogCover);

        $entries = [];
        foreach ($snapshot->sections as $i => $section) {
            $entries[] = new TocEntry($i + 1, $section->categoryId, $section->name, $section->image);
        }
        foreach (array_chunk($entries, self::TOC_ROWS_PER_PAGE) as $chunk) {
            $pages[] = new TocPage($number(), $chunk);
        }

        foreach ($snapshot->sections as $i => $section) {
            $pages[] = new CategoryCoverPage($number(), $i + 1, $section->categoryId, $section->name, $section->catalogCover);

            $ordinary = array_values(array_filter($section->products, fn (ProductData $p) => ! $p->isFeatured));
            $featured = array_values(array_filter($section->products, fn (ProductData $p) => $p->isFeatured));
            $grids = array_chunk($ordinary, self::GRID_PRODUCTS_PER_PAGE);

            while ($grids !== [] || $featured !== []) {
                if ($grids !== []) {
                    $pages[] = new ProductGridPage($number(), $section->categoryId, $section->name, array_map(
                        fn (ProductData $p) => new GridProduct($p->id, $p->name, $p->price, $p->images[0] ?? null),
                        array_shift($grids),
                    ));
                }
                if ($featured !== []) {
                    $pages[] = new FeaturedProductPage($number(), $section->categoryId, $this->featured(array_shift($featured)));
                }
            }
        }

        $pages[] = new ClosingPage($number());

        return new CatalogPlan($snapshot->evaluatedAt, $snapshot->supplier, $pages);
    }

    private function featured(ProductData $product): FeaturedProduct
    {
        return new FeaturedProduct(
            id: $product->id,
            name: $product->name,
            price: $product->price,
            hero: $product->images[0] ?? null,
            gallery: array_slice($product->images, 1),
            specCards: FeaturedSpecSlots::cards($product->specSlots),
        );
    }
}
