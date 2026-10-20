<?php

namespace App\Support\Catalog\Pdf;

/** Structure read from a PDF file by a CatalogPdfInspector: page count and each page's MediaBox size in points. */
final readonly class PdfStructure
{
    /**
     * @param  list<array{0: float, 1: float}>  $pageSizes  [width, height] per page, in document order
     */
    public function __construct(
        public int $pageCount,
        public array $pageSizes,
    ) {}
}
