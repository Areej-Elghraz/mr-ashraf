<?php

namespace Database\Seeders\Dev;

use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Placeholder images for the development seed data, drawn with GD (no existing image is read):
 * a coloured gradient, a simple furniture-like shape, a "صورة تجريبية" badge and the record's
 * Arabic label, so seeded records are easy to recognise in the dashboard and in Postman.
 * JPEG / PNG only (formats every GD build and the catalog renderer read).
 *
 * Each call writes a fresh temporary file and wraps it as a test-mode UploadedFile, so it goes
 * through the same Form Request validation and ImageStorage::store() as a real upload.
 *
 * GD draws glyphs left to right without Arabic shaping, so labels are reshaped here
 * (contextual presentation forms, lam-alef ligatures, visual RTL order). Without a font that
 * has those glyphs the label falls back to the Latin identifier only.
 */
final class DevImages
{
    /** Candidate fonts with Arabic Presentation Forms-B glyphs. */
    private const FONTS = [
        'C:\\Windows\\Fonts\\tahoma.ttf',
        'C:\\Windows\\Fonts\\arial.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/dejavu/DejaVuSans.ttf',
        '/Library/Fonts/Arial Unicode.ttf',
    ];

    /** letter => [isolated, final, initial, medial]; two forms = joins to the previous letter only. */
    private const FORMS = [
        'ء' => [0xFE80], 'آ' => [0xFE81, 0xFE82], 'أ' => [0xFE83, 0xFE84], 'ؤ' => [0xFE85, 0xFE86],
        'إ' => [0xFE87, 0xFE88], 'ئ' => [0xFE89, 0xFE8A, 0xFE8B, 0xFE8C], 'ا' => [0xFE8D, 0xFE8E],
        'ب' => [0xFE8F, 0xFE90, 0xFE91, 0xFE92], 'ة' => [0xFE93, 0xFE94], 'ت' => [0xFE95, 0xFE96, 0xFE97, 0xFE98],
        'ث' => [0xFE99, 0xFE9A, 0xFE9B, 0xFE9C], 'ج' => [0xFE9D, 0xFE9E, 0xFE9F, 0xFEA0],
        'ح' => [0xFEA1, 0xFEA2, 0xFEA3, 0xFEA4], 'خ' => [0xFEA5, 0xFEA6, 0xFEA7, 0xFEA8],
        'د' => [0xFEA9, 0xFEAA], 'ذ' => [0xFEAB, 0xFEAC], 'ر' => [0xFEAD, 0xFEAE], 'ز' => [0xFEAF, 0xFEB0],
        'س' => [0xFEB1, 0xFEB2, 0xFEB3, 0xFEB4], 'ش' => [0xFEB5, 0xFEB6, 0xFEB7, 0xFEB8],
        'ص' => [0xFEB9, 0xFEBA, 0xFEBB, 0xFEBC], 'ض' => [0xFEBD, 0xFEBE, 0xFEBF, 0xFEC0],
        'ط' => [0xFEC1, 0xFEC2, 0xFEC3, 0xFEC4], 'ظ' => [0xFEC5, 0xFEC6, 0xFEC7, 0xFEC8],
        'ع' => [0xFEC9, 0xFECA, 0xFECB, 0xFECC], 'غ' => [0xFECD, 0xFECE, 0xFECF, 0xFED0],
        'ف' => [0xFED1, 0xFED2, 0xFED3, 0xFED4], 'ق' => [0xFED5, 0xFED6, 0xFED7, 0xFED8],
        'ك' => [0xFED9, 0xFEDA, 0xFEDB, 0xFEDC], 'ل' => [0xFEDD, 0xFEDE, 0xFEDF, 0xFEE0],
        'م' => [0xFEE1, 0xFEE2, 0xFEE3, 0xFEE4], 'ن' => [0xFEE5, 0xFEE6, 0xFEE7, 0xFEE8],
        'ه' => [0xFEE9, 0xFEEA, 0xFEEB, 0xFEEC], 'و' => [0xFEED, 0xFEEE], 'ى' => [0xFEEF, 0xFEF0],
        'ي' => [0xFEF1, 0xFEF2, 0xFEF3, 0xFEF4],
    ];

    /** alef variant => [isolated, final] lam-alef ligature. */
    private const LAM_ALEF = ['آ' => [0xFEF5, 0xFEF6], 'أ' => [0xFEF7, 0xFEF8], 'إ' => [0xFEF9, 0xFEFA], 'ا' => [0xFEFB, 0xFEFC]];

    private const MIRROR = ['(' => ')', ')' => '(', '[' => ']', ']' => '[', '«' => '»', '»' => '«'];

    /** @var array<int, string> */
    private array $temporary = [];

    private int $sequence = 0;

    private ?string $font;

    public function __construct()
    {
        $this->font = null;
        foreach (self::FONTS as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $this->font = $candidate;
                break;
            }
        }
    }

    public function __destruct()
    {
        foreach ($this->temporary as $path) {
            @unlink($path);
        }
    }

    public function hasArabicFont(): bool
    {
        return $this->font !== null;
    }

    public function productPhoto(int $seed, string $label, string $id): UploadedFile
    {
        return $this->make(1200, 900, $seed, 'jpg', 'product', $label, $id);
    }

    public function logo(int $seed, string $label, string $id): UploadedFile
    {
        return $this->make(600, 600, $seed, 'png', 'logo', $label, $id);
    }

    public function cover(int $seed, string $label, string $id): UploadedFile
    {
        return $this->make(1600, 900, $seed, 'jpg', 'cover', $label, $id);
    }

    /** Portrait A4-like page for catalog covers. */
    public function catalogCover(int $seed, string $label, string $id): UploadedFile
    {
        return $this->make(1240, 1754, $seed, 'jpg', 'catalog', $label, $id);
    }

    public function categoryImage(int $seed, string $label, string $id): UploadedFile
    {
        return $this->make(1000, 750, $seed, 'jpg', 'category', $label, $id);
    }

    private function make(int $width, int $height, int $seed, string $format, string $kind, string $label, string $id): UploadedFile
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('The GD extension is required to generate the development seed images.');
        }

        // Deterministic palette per seed; each image kind gets its own hue family.
        $palettes = [
            'product' => [[214, 196, 168], [176, 138, 104], [196, 170, 140], [150, 112, 90]],
            'logo' => [[44, 62, 80], [22, 101, 92], [120, 40, 60], [70, 60, 130]],
            'cover' => [[112, 128, 144], [128, 140, 112], [96, 110, 140]],
            'catalog' => [[60, 48, 40], [40, 56, 66], [70, 50, 70]],
            'category' => [[200, 150, 90], [120, 160, 140], [170, 120, 140], [140, 150, 190]],
        ];
        $palette = $palettes[$kind];
        [$r, $g, $b] = $palette[$seed % count($palette)];
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y++) {
            $t = 0.35 * (1 - $y / max(1, $height - 1));
            imageline($image, 0, $y, $width, $y, imagecolorallocate($image, (int) ($r + (255 - $r) * $t), (int) ($g + (255 - $g) * $t), (int) ($b + (255 - $b) * $t)));
        }

        $dark = imagecolorallocate($image, (int) ($r * 0.45), (int) ($g * 0.45), (int) ($b * 0.45));
        $light = imagecolorallocate($image, min(255, $r + 50), min(255, $g + 50), min(255, $b + 50));
        $white = imagecolorallocate($image, 255, 255, 255);
        $shade = imagecolorallocatealpha($image, 0, 0, 0, 70);
        $badge = imagecolorallocate($image, 200, 40, 40);

        if ($kind === 'logo') {
            imagefilledellipse($image, intdiv($width, 2), (int) ($height * 0.42), (int) ($width * 0.55), (int) ($height * 0.55), $dark);
            imagefilledellipse($image, intdiv($width, 2), (int) ($height * 0.42), (int) ($width * 0.35), (int) ($height * 0.35), $light);
        } else {
            $floorY = (int) ($height * 0.70);
            imagefilledrectangle($image, 0, $floorY, $width, $height, imagecolorallocate($image, (int) ($r * 0.7), (int) ($g * 0.7), (int) ($b * 0.7)));
            $w = (int) ($width * (0.30 + ($seed % 4) * 0.06));
            $h = (int) ($height * (0.22 + ($seed % 3) * 0.06));
            $x = intdiv($width - $w, 2);
            $y = $floorY - $h;
            imagefilledrectangle($image, $x, $y, $x + $w, $y + $h, $dark);
            imagefilledrectangle($image, $x + 12, $y + 12, $x + intdiv($w, 2) - 6, $y + $h - 12, $light);
            imagefilledrectangle($image, $x + intdiv($w, 2) + 6, $y + 12, $x + $w - 12, $y + $h - 12, $light);
        }

        // Label band at the bottom: Arabic label, then the Latin identifier.
        $bandTop = (int) ($height * ($kind === 'logo' ? 0.74 : 0.76));
        imagefilledrectangle($image, 0, $bandTop, $width, $height, $shade);
        $this->text($image, $label, $width, (int) ($bandTop + ($height - $bandTop) * 0.48), (int) ($height * 0.055), $white, $width * 0.9);
        $this->text($image, $id, $width, (int) ($bandTop + ($height - $bandTop) * 0.85), (int) ($height * 0.03), $white, $width * 0.9, latin: true);

        // "صورة تجريبية" badge (top corner) so a seeded image is never mistaken for a real one.
        $badgeH = max(28, (int) ($height * 0.07));
        $badgeW = (int) min($width * 0.5, $badgeH * 5.2);
        imagefilledrectangle($image, $width - $badgeW - 16, 16, $width - 16, 16 + $badgeH, $badge);
        $this->text($image, 'صورة تجريبية', 2 * ($width - 16) - $badgeW, 16 + (int) ($badgeH * 0.72), (int) ($badgeH * 0.5), $white, $badgeW * 0.9);

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mr-ashraf-dev-seed-'.getmypid().'-'.(++$this->sequence).'.'.$format;
        $ok = $format === 'png' ? imagepng($image, $path, 6) : imagejpeg($image, $path, 85);
        if (! $ok) {
            throw new RuntimeException('Could not write a development seed image.');
        }
        $this->temporary[] = $path;

        return new UploadedFile($path, "dev-{$kind}-{$seed}.{$format}", $format === 'png' ? 'image/png' : 'image/jpeg', null, true);
    }

    /**
     * Draws text horizontally centred on $centerTwice / 2 with its baseline at $baseline,
     * shrinking the size until it fits $maxWidth.
     */
    private function text(\GdImage $image, string $text, int $centerTwice, int $baseline, int $size, int $color, float $maxWidth, bool $latin = false): void
    {
        if ($this->font === null) {
            if ($latin) {
                imagestring($image, 5, max(0, intdiv($centerTwice, 2) - intdiv(strlen($text) * 9, 2)), $baseline - 14, $text, $color);
            }

            return;
        }

        $visual = $latin ? $text : $this->arabicVisual($text);
        $size = max(10, $size);
        do {
            $box = imagettfbbox($size, 0, $this->font, $visual);
            $textWidth = abs($box[2] - $box[0]);
            $size -= 2;
        } while ($textWidth > $maxWidth && $size > 10);

        imagettftext($image, $size + 2, 0, (int) (intdiv($centerTwice, 2) - $textWidth / 2), $baseline, $color, $this->font, $visual);
    }

    /** Arabic shaping + visual right-to-left order (Latin / digit runs keep their own order). */
    public function arabicVisual(string $text): string
    {
        $chars = mb_str_split($text);
        $count = count($chars);
        $joins = fn (?string $c) => $c !== null && isset(self::FORMS[$c]) && $c !== 'ء';
        $dual = fn (?string $c) => $c !== null && isset(self::FORMS[$c]) && count(self::FORMS[$c]) === 4;

        $shaped = [];
        for ($i = 0; $i < $count; $i++) {
            $c = $chars[$i];
            $prev = $chars[$i - 1] ?? null;
            $next = $chars[$i + 1] ?? null;
            if (! isset(self::FORMS[$c])) {
                $shaped[] = $c;

                continue;
            }
            $joinsPrev = $dual($prev) && $joins($c);
            if ($c === 'ل' && $next !== null && isset(self::LAM_ALEF[$next])) {
                $shaped[] = mb_chr(self::LAM_ALEF[$next][$joinsPrev ? 1 : 0]);
                $i++;

                continue;
            }
            $joinsNext = $dual($c) && $joins($next);
            $forms = self::FORMS[$c];
            $form = match (true) {
                $joinsPrev && $joinsNext => $forms[3],
                $joinsPrev => $forms[1] ?? $forms[0],
                $joinsNext => $forms[2],
                default => $forms[0],
            };
            $shaped[] = mb_chr($form);
        }

        // Split into LTR runs (Latin letters, digits and their joiners) and the rest; reverse
        // the run order and the characters of non-LTR runs; mirror brackets.
        $runs = [];
        foreach ($shaped as $c) {
            $ltr = (bool) preg_match('/[A-Za-z0-9.,:×%+\-\/]/u', $c);
            if ($runs !== [] && $runs[count($runs) - 1][0] === $ltr) {
                $runs[count($runs) - 1][1][] = $c;
            } else {
                $runs[] = [$ltr, [$c]];
            }
        }
        $out = '';
        foreach (array_reverse($runs) as [$ltr, $run]) {
            $out .= $ltr ? implode('', $run) : implode('', array_map(fn ($c) => self::MIRROR[$c] ?? $c, array_reverse($run)));
        }

        return $out;
    }
}
