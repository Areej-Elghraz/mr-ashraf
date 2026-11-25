<?php

namespace App\Support\Catalog;

/**
 * A publicly eligible Product as it appears in a catalog snapshot.
 *
 * `images`: the Product's image 1 only (is_primary DESC, id ASC; grid card / Featured hero). It is
 * mandatory and listed even when its file is missing (readiness then fails). The catalog never
 * uses a Product's other images.
 * `price`: the decimal string, or null when the price is not announced (NULL or 0,
 * App\Support\ProductPrice); the templates then hide the price line of that product only.
 * `specSlots`: the four Featured cards (always four, in SpecSlot::FIELDS order).
 */
final readonly class ProductData
{
    /**
     * @param  list<ImageRef>  $images
     * @param  list<SpecSlot>  $specSlots
     */
    public function __construct(
        public int $id,
        public int $categoryId,
        public string $name,
        public ?string $price,
        public bool $isFeatured,
        public array $images,
        public array $specSlots,
    ) {}
}
