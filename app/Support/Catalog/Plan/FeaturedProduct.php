<?php

namespace App\Support\Catalog\Plan;

use App\Support\Catalog\ImageRef;

/**
 * A Featured product page's content: hero (image 1) and exactly four spec cards.
 */
final readonly class FeaturedProduct
{
    /**
     * @param  list<FeaturedSpecCard>  $specCards
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $price,
        public ?ImageRef $hero,
        public array $specCards,
    ) {}
}
