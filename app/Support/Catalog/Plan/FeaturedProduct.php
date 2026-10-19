<?php

namespace App\Support\Catalog\Plan;

use App\Support\Catalog\ImageRef;

/**
 * A Featured product page's content: hero (image 1), gallery (0..4 usable images, in order) and
 * exactly four spec cards. An empty gallery means the template omits the gallery block.
 */
final readonly class FeaturedProduct
{
    /**
     * @param  list<ImageRef>  $gallery
     * @param  list<FeaturedSpecCard>  $specCards
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $price,
        public ?ImageRef $hero,
        public array $gallery,
        public array $specCards,
    ) {}
}
