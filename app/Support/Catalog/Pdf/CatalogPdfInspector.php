<?php

namespace App\Support\Catalog\Pdf;

/**
 * Parses a PDF's structure (cross-reference table, page tree, MediaBoxes). The implementation must
 * really parse the file: a PDF it cannot parse throws PdfValidationException (MALFORMED), never
 * an optimistic result. `available()` false means the parser is not installed: catalogs:generate
 * then refuses to run (CatalogGenerationService::blockedReason), so nothing is rendered or
 * published. Implementation: FpdiPdfInspector.
 */
interface CatalogPdfInspector
{
    public function available(): bool;

    /** @throws PdfValidationException */
    public function inspect(string $absolutePath): PdfStructure;
}
