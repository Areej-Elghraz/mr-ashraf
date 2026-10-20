<?php

namespace Tests\Feature;

use App\Support\Catalog\Pdf\CatalogPdfValidator;
use App\Support\Catalog\Pdf\FpdiPdfInspector;
use App\Support\Catalog\Pdf\PdfValidationException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MinimalPdf;
use Tests\TestCase;

/**
 * S6: structural PDF validation with FPDI (FpdiPdfInspector) through CatalogPdfValidator — real
 * Chrome output, page counts, page geometry (MediaBox, CropBox, inherited boxes, /Rotate) and the
 * fail-closed cases (encrypted, compressed cross-reference, malformed, truncated).
 */
class CatalogPdfInspectorTest extends TestCase
{
    private const CHROME_SAMPLE = __DIR__.'/../Fixtures/catalog-pdf/chrome-a4-1-page.pdf';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/catalog-pdf-'.Str::random(8));
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function write(string $bytes): string
    {
        $path = $this->dir.'/'.Str::random(8).'.pdf';
        file_put_contents($path, $bytes);

        return $path;
    }

    private function validator(): CatalogPdfValidator
    {
        return new CatalogPdfValidator(new FpdiPdfInspector);
    }

    private function rejection(string $path, int $pages): string
    {
        try {
            $this->validator()->validate($path, $pages);
        } catch (PdfValidationException $e) {
            return $e->reason;
        }
        $this->fail('expected a rejection');
    }

    public function test_real_chrome_output_is_a4_portrait(): void
    {
        $inspector = new FpdiPdfInspector;
        $this->assertTrue($inspector->available());

        $structure = $inspector->inspect(self::CHROME_SAMPLE);
        $this->assertSame(1, $structure->pageCount);
        $this->assertEqualsWithDelta(594.96, $structure->pageSizes[0][0], 0.01);
        $this->assertEqualsWithDelta(841.92, $structure->pageSizes[0][1], 0.01);

        $pdf = $this->validator()->validate(self::CHROME_SAMPLE, 1);
        $this->assertSame([filesize(self::CHROME_SAMPLE), hash_file('sha256', self::CHROME_SAMPLE), 1], [$pdf->bytes, $pdf->sha256, $pdf->pageCount]);
    }

    public function test_multi_page_documents_and_inherited_boxes_are_read_page_by_page(): void
    {
        $this->assertSame(12, $this->validator()->validate($this->write(MinimalPdf::pages(12, MinimalPdf::CHROME_A4)), 12)->pageCount);

        $inherited = MinimalPdf::build(array_fill(0, 3, ['media' => null]), ['inherited_media' => MinimalPdf::A4]);
        $this->assertSame(3, $this->validator()->validate($this->write($inherited), 3)->pageCount);
    }

    public static function geometry(): array
    {
        $a4 = MinimalPdf::A4;
        $landscape = [$a4[1], $a4[0]];

        return [
            'rotate 180' => [[['rotate' => 180]], null],
            'rotate -360' => [[['rotate' => -360]], null],
            'landscape media rotated 90 is displayed A4 portrait' => [[['media' => $landscape, 'rotate' => 90]], null],
            'landscape media rotated 270' => [[['media' => $landscape, 'rotate' => 270]], null],
            'CropBox equal to the MediaBox' => [[['crop' => [0, 0, $a4[0], $a4[1]]]], null],
            'CropBox larger than the MediaBox is clipped to it' => [[['crop' => [-20, -20, 700, 900]]], null],
            'A4 rotated 90 is displayed landscape' => [[['rotate' => 90]], PdfValidationException::PAGE_SIZE],
            'landscape A4' => [[['media' => $landscape]], PdfValidationException::PAGE_SIZE],
            'US Letter' => [[['media' => [612, 792]]], PdfValidationException::PAGE_SIZE],
            'A4 MediaBox cropped to A5' => [[['crop' => [0, 0, 420.94, 595.28]]], PdfValidationException::PAGE_SIZE],
            'one page of three is Letter' => [[[], ['media' => [612, 792]], []], PdfValidationException::PAGE_SIZE],
            'rotation not a multiple of 90' => [[['rotate' => 45]], PdfValidationException::MALFORMED],
            'page without any MediaBox' => [[['media' => null]], PdfValidationException::MALFORMED],
            'empty MediaBox' => [[['media' => [0, 0]]], PdfValidationException::MALFORMED],
            'CropBox outside the MediaBox' => [[['crop' => [700, 900, 800, 1000]]], PdfValidationException::MALFORMED],
        ];
    }

    #[DataProvider('geometry')]
    public function test_page_geometry_uses_boxes_and_rotation(array $pages, ?string $reason): void
    {
        $path = $this->write(MinimalPdf::build($pages));

        if ($reason === null) {
            $this->assertSame(count($pages), $this->validator()->validate($path, count($pages))->pageCount);
        } else {
            $this->assertSame($reason, $this->rejection($path, count($pages)));
        }
    }

    public function test_the_page_count_must_match_the_plan_and_the_page_tree(): void
    {
        $this->assertSame(PdfValidationException::PAGE_COUNT, $this->rejection($this->write(MinimalPdf::pages(3)), 4));
        $this->assertSame(PdfValidationException::PAGE_COUNT, $this->rejection($this->write(MinimalPdf::pages(3)), 2));
        // /Count claims more pages than the tree holds, or none at all.
        $this->assertSame(PdfValidationException::MALFORMED, $this->rejection($this->write(MinimalPdf::build([[], []], ['count' => 3])), 3));
        $this->assertSame(PdfValidationException::MALFORMED, $this->rejection($this->write(MinimalPdf::build([[]], ['count' => 0])), 0));
    }

    public function test_encrypted_and_unsupported_structures_fail_closed(): void
    {
        $this->assertSame(PdfValidationException::ENCRYPTED, $this->rejection($this->write(MinimalPdf::build([[]], ['encrypt' => true])), 1));
        $this->assertSame(PdfValidationException::UNSUPPORTED, $this->rejection($this->write(MinimalPdf::withCrossReferenceStream()), 1));
    }

    public function test_malformed_and_truncated_files_are_rejected(): void
    {
        $chrome = (string) file_get_contents(self::CHROME_SAMPLE);

        $cases = [
            'garbage body' => ["%PDF-1.4\ngarbage\nstartxref\n9\n%%EOF\n", PdfValidationException::MALFORMED],
            'startxref to the wrong offset' => [preg_replace('/startxref\s+\d+/', 'startxref 20', $chrome), PdfValidationException::MALFORMED],
            'xref table damaged' => [str_replace("\nxref\n", "\nxrf \n", $chrome), PdfValidationException::MALFORMED],
            'cut in the middle' => [substr($chrome, 0, intdiv(strlen($chrome), 2)), PdfValidationException::TRUNCATED],
            'end marker missing' => [substr($chrome, 0, -7), PdfValidationException::TRUNCATED],
            'not a PDF' => ['<html>error</html>', PdfValidationException::NOT_A_PDF],
            'empty' => ['', PdfValidationException::EMPTY],
        ];
        foreach ($cases as $name => [$bytes, $reason]) {
            $this->assertSame($reason, $this->rejection($this->write($bytes), 1), $name);
        }

        // The parser alone never trusts a broken file either.
        try {
            (new FpdiPdfInspector)->inspect($this->write(substr($chrome, 0, intdiv(strlen($chrome), 2))."\nstartxref\n9\n%%EOF\n"));
            $this->fail('expected malformed');
        } catch (PdfValidationException $e) {
            $this->assertSame(PdfValidationException::MALFORMED, $e->reason);
        }
    }
}
