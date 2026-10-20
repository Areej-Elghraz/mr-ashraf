<?php

namespace Tests\Unit;

use App\Support\CatalogDelivery\CatalogDownloadName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** S7: user-visible catalog file name `{supplier_name}-كتالوج-mr ashraf.pdf` and its header. */
class CatalogDownloadNameTest extends TestCase
{
    public function test_the_approved_format_and_order(): void
    {
        $this->assertSame('الرواد للأثاث-كتالوج-mr ashraf.pdf', CatalogDownloadName::for('الرواد للأثاث'));
    }

    public function test_the_content_disposition_carries_the_utf8_name_and_an_ascii_fallback_without_the_id(): void
    {
        $this->assertSame(
            "attachment; filename=mr-ashraf-catalog.pdf; filename*=utf-8''".rawurlencode('الرواد للأثاث-كتالوج-mr ashraf.pdf'),
            CatalogDownloadName::contentDisposition('الرواد للأثاث'),
        );
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function unsafeNames(): array
    {
        return [
            'CR / LF (header injection)' => ["معرض\r\nSet-Cookie: x=1", 'معرض Set-Cookie x=1'],
            'NUL and other controls' => ["معرض\0\x07\x1B النخبة", 'معرض النخبة'],
            'path separators' => ['../../etc/passwd\\معرض', 'etc passwd معرض'],
            'reserved characters' => ['معرض "النخبة" <*?|:>', 'معرض النخبة'],
            'bidi override (extension spoofing)' => ["معرض\u{202E}fdp.exe", 'معرض fdp.exe'],
            'bidi isolates and marks' => ["\u{2066}معرض\u{2069}\u{200F}\u{061C}", 'معرض'],
            'line separator and BOM' => ["معرض\u{2028}\u{FEFF}الأمل", 'معرض الأمل'],
            'whitespace runs, tabs and NBSP' => ["  معرض\t\u{00A0}  الأمل  ", 'معرض الأمل'],
            'surrounding dots' => ['...معرض...', 'معرض'],
            'invalid UTF-8' => ["معرض\xC3\x28", 'معرض ('],
        ];
    }

    #[DataProvider('unsafeNames')]
    public function test_unsafe_characters_are_removed(string $name, string $expected): void
    {
        $sanitized = CatalogDownloadName::sanitize($name);

        $this->assertSame($expected, $sanitized);
        $this->assertTrue(mb_check_encoding($sanitized, 'UTF-8'));
        $this->assertDoesNotMatchRegularExpression('/[\x00-\x1F\x7F\/\\\\"]/', $sanitized);
        // The header is always buildable (HeaderUtils rejects separators) and single-line.
        $this->assertStringNotContainsString("\n", CatalogDownloadName::contentDisposition($name));
    }

    public function test_an_empty_or_fully_unsafe_name_falls_back_to_the_suffix(): void
    {
        foreach (['', '   ', "\r\n\t", '///', '...', "\u{202E}"] as $name) {
            $this->assertSame('كتالوج-mr ashraf.pdf', CatalogDownloadName::for($name));
        }
        $this->assertSame('كتالوج-mr ashraf.pdf', CatalogDownloadName::for(null));
    }

    public function test_long_names_are_cut_at_a_grapheme_boundary_within_the_limits(): void
    {
        $long = CatalogDownloadName::sanitize(str_repeat('مُحَمَّد ', 60));
        preg_match_all('/\X/u', $long, $graphemes);
        $this->assertLessThanOrEqual(CatalogDownloadName::MAX_NAME_GRAPHEMES, count($graphemes[0]));
        $this->assertLessThanOrEqual(CatalogDownloadName::MAX_NAME_BYTES, strlen($long));
        $this->assertTrue(mb_check_encoding($long, 'UTF-8'));
        // Never a dangling combining mark: every kept cluster starts with its base letter.
        $this->assertStringStartsWith('مُحَمَّد', $long);
        $this->assertDoesNotMatchRegularExpression('/(^|\s)\p{M}/u', $long);

        // Multi-code-point emoji are kept or dropped whole.
        $emoji = CatalogDownloadName::sanitize(str_repeat('👨‍👩‍👧', 40));
        $this->assertSame(0, strlen($emoji) % strlen('👨‍👩‍👧'));
        $this->assertLessThanOrEqual(CatalogDownloadName::MAX_NAME_BYTES, strlen($emoji));

        $file = CatalogDownloadName::for(str_repeat('أ', 500));
        $this->assertLessThan(255, strlen($file));
        $this->assertStringEndsWith('-كتالوج-mr ashraf.pdf', $file);
    }

    public function test_ordinary_punctuation_and_digits_are_kept(): void
    {
        $this->assertSame('معرض النخبة (2) - فرع دمياط & شركاه-كتالوج-mr ashraf.pdf', CatalogDownloadName::for('معرض النخبة (2) - فرع دمياط & شركاه'));
    }
}
