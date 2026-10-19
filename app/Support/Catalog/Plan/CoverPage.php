<?php

namespace App\Support\Catalog\Plan;

use App\Support\Catalog\ImageRef;

/** P1 — Supplier cover (background: supplier.catalog_cover). */
final readonly class CoverPage implements CatalogPage
{
    public function __construct(
        public int $number,
        public ?ImageRef $catalogCover,
    ) {}

    public function type(): PageType
    {
        return PageType::Cover;
    }
}
