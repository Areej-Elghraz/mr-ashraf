<?php

namespace App\Support\Catalog\Pdf;

/** Renders catalog HTML to a PDF file. Never retries on its own; the caller decides. */
interface CatalogPdfRenderer
{
    /** Credentials / endpoint present (no request is made). */
    public function configured(): bool;

    /** Writes the response body to $targetPath (absolute) and classifies the outcome. */
    public function render(string $html, string $targetPath): PdfRenderResult;
}
