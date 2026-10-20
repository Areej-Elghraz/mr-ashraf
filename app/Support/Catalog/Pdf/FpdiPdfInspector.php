<?php

namespace App\Support\Catalog\Pdf;

use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfReader\DataStructure\Rectangle;
use setasign\Fpdi\PdfReader\Page;
use setasign\Fpdi\PdfReader\PageBoundaries;
use setasign\Fpdi\PdfReader\PdfReader;
use Throwable;

/**
 * Parses the PDF with FPDI's pure-PHP parser (setasign/fpdi, free edition): cross-reference
 * table and trailer, document catalog, page tree. In-process, no subprocess, read through a file
 * stream (the file is not loaded into memory at once).
 *
 * Per page (attributes inherited from the page tree are honoured):
 * - MediaBox is required;
 * - the visible area is CropBox (default MediaBox) clipped to MediaBox, and it must match the
 *   MediaBox (a cropped page is rejected: PAGE_SIZE);
 * - /Rotate must be a multiple of 90; 90 / 270 swap width and height, so the reported size is
 *   the page as displayed and printed.
 *
 * Fails closed: an encrypted file (ENCRYPTED), a compressed cross-reference stream — PDF 1.5+
 * object streams, not supported by the free parser (UNSUPPORTED) — and any other parser error,
 * a page count of 0 or over MAX_PAGES, or a page tree that does not hold /Count pages (MALFORMED).
 */
class FpdiPdfInspector implements CatalogPdfInspector
{
    public const MAX_PAGES = 1000;

    public function available(): bool
    {
        return class_exists(PdfReader::class);
    }

    public function inspect(string $absolutePath): PdfStructure
    {
        try {
            $parser = new PdfParser(StreamReader::createByFile($absolutePath));
            try {
                $reader = new PdfReader($parser);
                $count = $reader->getPageCount();
                if ($count < 1 || $count > self::MAX_PAGES) {
                    throw new PdfValidationException(PdfValidationException::MALFORMED, "page count {$count}");
                }

                $sizes = [];
                for ($number = 1; $number <= $count; $number++) {
                    $sizes[] = $this->displayedSize($reader->getPage($number), $number);
                }
            } finally {
                $parser->cleanUp();
            }
        } catch (PdfValidationException $e) {
            throw $e;
        } catch (CrossReferenceException $e) {
            throw new PdfValidationException(match ($e->getCode()) {
                CrossReferenceException::ENCRYPTED => PdfValidationException::ENCRYPTED,
                CrossReferenceException::COMPRESSED_XREF => PdfValidationException::UNSUPPORTED,
                default => PdfValidationException::MALFORMED,
            }, 'xref '.$e->getCode());
        } catch (Throwable $e) {
            throw new PdfValidationException(PdfValidationException::MALFORMED, class_basename($e));
        }

        return new PdfStructure($count, $sizes);
    }

    /** @return array{0: float, 1: float} [width, height] in points, as displayed */
    private function displayedSize(mixed $page, int $number): array
    {
        if (! $page instanceof Page) {
            throw new PdfValidationException(PdfValidationException::MALFORMED, "page {$number} missing");
        }

        $media = $page->getBoundary(PageBoundaries::MEDIA_BOX, false);
        if (! $media instanceof Rectangle) {
            throw new PdfValidationException(PdfValidationException::MALFORMED, "page {$number} without MediaBox");
        }
        $crop = $page->getBoundary(PageBoundaries::CROP_BOX, false);
        $crop = $crop instanceof Rectangle ? $crop : $media;

        $width = min($crop->getUrx(), $media->getUrx()) - max($crop->getLlx(), $media->getLlx());
        $height = min($crop->getUry(), $media->getUry()) - max($crop->getLly(), $media->getLly());
        if ($width <= 0 || $height <= 0 || $media->getWidth() <= 0 || $media->getHeight() <= 0) {
            throw new PdfValidationException(PdfValidationException::MALFORMED, "page {$number} empty box");
        }
        if (abs($width - $media->getWidth()) > CatalogPdfValidator::A4_TOLERANCE_PT
            || abs($height - $media->getHeight()) > CatalogPdfValidator::A4_TOLERANCE_PT) {
            throw new PdfValidationException(PdfValidationException::PAGE_SIZE, "page {$number} is cropped");
        }

        $rotation = $page->getRotation();
        if ($rotation % 90 !== 0) {
            throw new PdfValidationException(PdfValidationException::MALFORMED, "page {$number} rotation {$rotation}");
        }

        return $rotation % 180 === 0 ? [(float) $width, (float) $height] : [(float) $height, (float) $width];
    }
}
