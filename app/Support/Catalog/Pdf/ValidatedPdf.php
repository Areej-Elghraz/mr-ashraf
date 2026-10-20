<?php

namespace App\Support\Catalog\Pdf;

/** A rendered PDF that passed CatalogPdfValidator. */
final readonly class ValidatedPdf
{
    public function __construct(
        public int $bytes,
        public string $sha256,
        public int $pageCount,
    ) {}
}
