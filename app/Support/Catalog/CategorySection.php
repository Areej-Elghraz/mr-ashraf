<?php

namespace App\Support\Catalog;

/**
 * One catalog section: a Parent Category with the Supplier's publicly eligible Products assigned
 * to it or to one of its Children, ordered created_at DESC, id DESC. Child Categories never get
 * their own section.
 */
final readonly class CategorySection
{
    /**
     * @param  list<ProductData>  $products
     */
    public function __construct(
        public int $categoryId,
        public string $name,
        // Used for the TOC row and as the section's cover page.
        public ?ImageRef $image,
        public array $products,
    ) {}

    public function productsCount(): int
    {
        return count($this->products);
    }
}
