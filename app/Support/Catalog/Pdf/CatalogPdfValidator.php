<?php

namespace App\Support\Catalog\Pdf;

/**
 * Checks a rendered catalog PDF before it may be published:
 * 1. a non-empty regular file of at most catalog.storage.max_pdf_bytes;
 * 2. the `%PDF-1.x` / `%PDF-2.x` signature at offset 0;
 * 3. a complete end: `startxref <offset>` and `%%EOF` in the last 2 KiB, the offset inside the
 *    file (a cut-off download fails here);
 * 4. the structure parsed by the CatalogPdfInspector: exactly the planned number of pages, each
 *    an A4 portrait MediaBox (595.28 x 841.89 pt, +-A4_TOLERANCE_PT);
 * 5. its SHA-256 (recorded with the publication).
 */
class CatalogPdfValidator
{
    public const A4_WIDTH_PT = 595.28;

    public const A4_HEIGHT_PT = 841.89;

    public const A4_TOLERANCE_PT = 3.0;

    private const TAIL_BYTES = 2048;

    public function __construct(private readonly CatalogPdfInspector $inspector) {}

    /** @throws PdfValidationException */
    public function validate(string $absolutePath, int $expectedPages): ValidatedPdf
    {
        clearstatcache(true, $absolutePath);
        $bytes = is_file($absolutePath) ? (int) filesize($absolutePath) : 0;
        if ($bytes <= 0) {
            throw new PdfValidationException(PdfValidationException::EMPTY);
        }
        if ($bytes > (int) config('mr_ashraf.catalog.storage.max_pdf_bytes')) {
            throw new PdfValidationException(PdfValidationException::TOO_LARGE, (string) $bytes);
        }

        $this->checkEnvelope($absolutePath, $bytes);

        $structure = $this->inspector->inspect($absolutePath);
        if ($structure->pageCount !== $expectedPages || count($structure->pageSizes) !== $expectedPages) {
            throw new PdfValidationException(PdfValidationException::PAGE_COUNT, "{$structure->pageCount} of {$expectedPages}");
        }
        foreach ($structure->pageSizes as $i => [$width, $height]) {
            if (abs($width - self::A4_WIDTH_PT) > self::A4_TOLERANCE_PT || abs($height - self::A4_HEIGHT_PT) > self::A4_TOLERANCE_PT) {
                throw new PdfValidationException(PdfValidationException::PAGE_SIZE, sprintf('page %d: %.2fx%.2f', $i + 1, $width, $height));
            }
        }

        $sha256 = hash_file('sha256', $absolutePath);
        clearstatcache(true, $absolutePath);
        if ($sha256 === false || (int) filesize($absolutePath) !== $bytes) {
            throw new PdfValidationException(PdfValidationException::MALFORMED, 'changed while validating');
        }

        return new ValidatedPdf($bytes, $sha256, $expectedPages);
    }

    private function checkEnvelope(string $absolutePath, int $bytes): void
    {
        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            throw new PdfValidationException(PdfValidationException::EMPTY, 'unreadable');
        }

        try {
            $head = (string) fread($handle, 8);
            if (! preg_match('/^%PDF-[12]\.\d/', $head)) {
                throw new PdfValidationException(PdfValidationException::NOT_A_PDF);
            }

            fseek($handle, max(0, $bytes - self::TAIL_BYTES));
            $tail = (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }

        if (! preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/', $tail, $match) || (int) $match[1] <= 0 || (int) $match[1] >= $bytes) {
            throw new PdfValidationException(PdfValidationException::TRUNCATED);
        }
    }
}
