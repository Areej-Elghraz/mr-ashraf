<?php

namespace App\Support\Catalog\Plan;

use App\Support\Catalog\ImageRef;

/** P3 — Parent Category cover: same index as its TOC row; background: the category image. */
final readonly class CategoryCoverPage implements CatalogPage
{
    public function __construct(
        public int $number,
        public int $index,
        public int $categoryId,
        public string $name,
        public ?ImageRef $image,
    ) {}

    public function type(): PageType
    {
        return PageType::CategoryCover;
    }
}
