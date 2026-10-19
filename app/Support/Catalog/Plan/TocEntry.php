<?php

namespace App\Support\Catalog\Plan;

use App\Support\Catalog\ImageRef;

/** One TOC row: running index (01, 02… across TOC pages), Parent name and image. No page number. */
final readonly class TocEntry
{
    public function __construct(
        public int $index,
        public int $categoryId,
        public string $name,
        public ?ImageRef $image,
    ) {}
}
