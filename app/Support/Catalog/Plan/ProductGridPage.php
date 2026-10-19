<?php

namespace App\Support\Catalog\Plan;

/** P4 — Ordinary product grid: 1..CatalogPlanner::GRID_PRODUCTS_PER_PAGE products; title = Parent name. */
final readonly class ProductGridPage implements CatalogPage
{
    /**
     * @param  list<GridProduct>  $products
     */
    public function __construct(
        public int $number,
        public int $categoryId,
        public string $categoryName,
        public array $products,
    ) {}

    public function type(): PageType
    {
        return PageType::ProductGrid;
    }
}
