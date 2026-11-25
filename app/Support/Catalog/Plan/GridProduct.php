<?php

namespace App\Support\Catalog\Plan;

use App\Support\Catalog\ImageRef;

/** One ordinary product card: name, unformatted price (decimal string; null = not announced, line hidden) and image 1. */
final readonly class GridProduct
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $price,
        public ?ImageRef $image,
    ) {}
}
