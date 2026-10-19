<?php

namespace App\Support\Catalog\Plan;

/** P5 — One Featured product (full page). */
final readonly class FeaturedProductPage implements CatalogPage
{
    public function __construct(
        public int $number,
        public int $categoryId,
        public FeaturedProduct $product,
    ) {}

    public function type(): PageType
    {
        return PageType::FeaturedProduct;
    }
}
