<?php

namespace Tests\Feature;

use App\Support\Catalog\ImageRef;
use App\Support\Catalog\Images\CatalogImageCache;
use App\Support\Catalog\Images\CatalogImagePreparer;
use App\Support\Catalog\Images\IccProfile;
use App\Support\Catalog\Images\ImagePreparationException;
use App\Support\Catalog\Images\ImageRole;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * RGB ICC profiles of JPEG / PNG / WebP sources are re-attached to derivatives unchanged (no
 * colour conversion: pixel values are identical with and without the profile); grayscale, CMYK,
 * incomplete, malformed and incompatible profiles are not attached; oversized ones are refused.
 */
class CatalogImageColorProfileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
    }

    /** A minimal matrix/TRC ICC profile (Display P3 primaries), optionally padded with a private tag. */
    private function profile(string $colorSpace = 'RGB ', string $class = 'mntr', int $padding = 0, bool $trc = true): string
    {
        $xyz = fn (float $x, float $y, float $z) => 'XYZ '."\0\0\0\0".pack('N3', ...array_map(fn ($v) => (int) round($v * 65536) & 0xFFFFFFFF, [$x, $y, $z]));
        $tags = [
            'wtpt' => $xyz(0.9642, 1.0, 0.8249),
            'rXYZ' => $xyz(0.5151, 0.2412, -0.0011),
            'gXYZ' => $xyz(0.2920, 0.6922, 0.0419),
            'bXYZ' => $xyz(0.1571, 0.0666, 0.7841),
        ];
        if ($trc) {
            foreach (['rTRC', 'gTRC', 'bTRC'] as $t) {
                $tags[$t] = 'curv'."\0\0\0\0".pack('N', 1).pack('n', 0x0233)."\0\0"; // gamma 2.2
            }
        }
        if ($padding > 0) {
            $tags['zzzz'] = 'data'."\0\0\0\0".str_repeat("\x5A", $padding);
        }

        $table = '';
        $data = '';
        $offset = 128 + 4 + count($tags) * 12;
        foreach ($tags as $signature => $value) {
            $table .= $signature.pack('N2', $offset + strlen($data), strlen($value));
            $data .= $value.str_repeat("\0", (4 - strlen($value) % 4) % 4);
        }
        $size = $offset + strlen($data);
        $header = pack('N', $size).'test'."\x04\x20\x00\x00".$class.$colorSpace.'XYZ '.str_repeat("\0", 12).'acsp'.str_repeat("\0", 24)
            .pack('N', 0).pack('N3', 0xF6D6, 0x10000, 0xD32D).str_repeat("\0", 48);

        return $header.pack('N', count($tags)).$table.$data;
    }

    private function jpeg(int $w = 600, int $h = 400): string
    {
        $im = imagecreatetruecolor($w, $h);
        for ($x = 0; $x < $w; $x += 6) {
            imagefilledrectangle($im, $x, 0, $x + 5, $h - 1, imagecolorallocate($im, ($x * 5) % 256, 180, 60));
        }
        ob_start();
        imagejpeg($im, null, 90);

        return (string) ob_get_clean();
    }

    /** APP2 chunks of an ICC profile in a JPEG, written independently of IccProfile. */
    private function app2(string $profile, ?int $declaredCount = null, ?array $only = null): string
    {
        $parts = str_split($profile, 65519);
        $out = '';
        foreach ($parts as $i => $part) {
            if ($only !== null && ! in_array($i + 1, $only, true)) {
                continue;
            }
            $payload = "ICC_PROFILE\0".chr($i + 1).chr($declaredCount ?? count($parts)).$part;
            $out .= "\xFF\xE2".pack('n', strlen($payload) + 2).$payload;
        }

        return $out;
    }

    private function jpegWithProfile(string $profile, ?int $declaredCount = null, ?array $only = null): string
    {
        return "\xFF\xD8".$this->app2($profile, $declaredCount, $only).substr($this->jpeg(), 2);
    }

    private function chunk(string $type, string $data, bool $badCrc = false): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data) ^ ($badCrc ? 1 : 0));
    }

    private function pngWithProfile(string $profile, bool $alpha = true, bool $badCrc = false, ?string $compressed = null): string
    {
        $im = imagecreatetruecolor(400, 200);
        if ($alpha) {
            imagealphablending($im, false);
            imagesavealpha($im, true);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        }
        imagefilledrectangle($im, 100, 50, 300, 150, imagecolorallocatealpha($im, 200, 30, 30, 0));
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();

        return substr($png, 0, 33).$this->chunk('iCCP', "icc\0\0".($compressed ?? gzcompress($profile)), $badCrc).substr($png, 33);
    }

    private function grayPngWithProfile(string $profile): string
    {
        $raw = str_repeat("\0".str_repeat("\x80", 40), 30);

        return "\x89PNG\r\n\x1a\n".$this->chunk('IHDR', pack('NNCCCCC', 40, 30, 8, 0, 0, 0, 0))
            .$this->chunk('iCCP', "icc\0\0".gzcompress($profile)).$this->chunk('IDAT', gzcompress($raw)).$this->chunk('IEND', '');
    }

    private function webpWithProfile(string $profile, bool $flag = true): string
    {
        $im = imagecreatetruecolor(300, 200);
        imagefilledrectangle($im, 0, 0, 150, 200, imagecolorallocate($im, 20, 160, 90));
        ob_start();
        imagewebp($im, null, 90);
        $simple = (string) ob_get_clean(); // RIFF....WEBPVP8 ...
        $vp8x = 'VP8X'.pack('V', 10).chr($flag ? 0x20 : 0)."\0\0\0".substr(pack('V', 299), 0, 3).substr(pack('V', 199), 0, 3);
        $iccp = 'ICCP'.pack('V', strlen($profile)).$profile.(strlen($profile) % 2 ? "\0" : '');
        $body = 'WEBP'.$vp8x.$iccp.substr($simple, 12);

        return 'RIFF'.pack('V', strlen($body)).$body;
    }

    /** Profile in a derivative (APP2 for JPEG, iCCP for PNG), parsed independently; null if none. */
    private function embedded(string $bytes): ?string
    {
        if (str_starts_with($bytes, "\xFF\xD8")) {
            $chunks = [];
            $offset = 2;
            while ($offset + 4 <= strlen($bytes) && $bytes[$offset] === "\xFF" && $bytes[$offset + 1] !== "\xDA") {
                $len = unpack('n', substr($bytes, $offset + 2, 2))[1];
                if ($bytes[$offset + 1] === "\xE2" && substr($bytes, $offset + 4, 12) === "ICC_PROFILE\0") {
                    $chunks[ord($bytes[$offset + 16])] = substr($bytes, $offset + 18, $len - 16);
                }
                $offset += 2 + $len;
            }
            ksort($chunks);

            return $chunks === [] ? null : implode('', $chunks);
        }

        $offset = 8;
        while ($offset + 12 <= strlen($bytes)) {
            $len = unpack('N', substr($bytes, $offset, 4))[1];
            if (substr($bytes, $offset + 4, 4) === 'iCCP') {
                $data = substr($bytes, $offset + 8, $len);

                return gzuncompress(substr($data, strpos($data, "\0") + 2));
            }
            $offset += 12 + $len;
        }

        return null;
    }

    private function prepare(string $relative, string $bytes, ImageRole $role = ImageRole::GridCard)
    {
        Storage::disk('public')->put($relative, $bytes);
        $path = Storage::disk('public')->path($relative);
        clearstatcache(true, $path);

        return (new CatalogImagePreparer(new CatalogImageCache))->prepare(new ImageRef($relative, true, filesize($path), filemtime($path)), $role);
    }

    public function test_an_rgb_jpeg_profile_is_reattached_unchanged_and_pixels_are_not_converted(): void
    {
        $profile = $this->profile();
        $this->assertTrue(IccProfile::isUsableRgb($profile));

        $with = $this->prepare('product_images/p3.jpg', $this->jpegWithProfile($profile));
        $without = $this->prepare('product_images/plain.jpg', "\xFF\xD8".substr($this->jpeg(), 2));

        $this->assertSame($profile, $this->embedded($with->bytes));
        $this->assertNull($this->embedded($without->bytes));
        $this->assertSame(substr($with->bytes, 0, 4), "\xFF\xD8\xFF\xE0", 'JFIF APP0 stays first');
        $a = imagecreatefromstring($with->bytes);
        $b = imagecreatefromstring($without->bytes);
        for ($y = 0; $y < $with->height; $y += 7) {
            for ($x = 0; $x < $with->width; $x += 7) {
                $this->assertSame(imagecolorat($b, $x, $y), imagecolorat($a, $x, $y), 'the profile is metadata only');
            }
        }
    }

    public function test_a_multi_segment_jpeg_profile_round_trips(): void
    {
        $profile = $this->profile(padding: 100_000); // > one 65519-byte APP2 segment
        $image = $this->prepare('product_images/big-icc.jpg', $this->jpegWithProfile($profile));

        $this->assertSame($profile, $this->embedded($image->bytes));
        $this->assertSame(2, substr_count($image->bytes, "ICC_PROFILE\0"));
    }

    public function test_png_and_webp_rgb_profiles_are_reattached(): void
    {
        $profile = $this->profile();

        $logo = $this->prepare('product_images/logo.png', $this->pngWithProfile($profile), ImageRole::SupplierLogo);
        $this->assertSame('image/png', $logo->mime);
        $this->assertSame($profile, $this->embedded($logo->bytes));
        $this->assertSame(127, (imagecolorat(imagecreatefromstring($logo->bytes), 1, 1) >> 24) & 0x7F, 'transparency kept');

        $photo = $this->prepare('product_images/photo.png', $this->pngWithProfile($profile, alpha: false), ImageRole::TocThumb);
        $this->assertSame($profile, $this->embedded($photo->bytes), 'PNG source, JPEG derivative');

        $webp = $this->prepare('product_images/photo.webp', $this->webpWithProfile($profile));
        $this->assertSame([269, 200], [$webp->width, $webp->height]);
        $this->assertSame($profile, $this->embedded($webp->bytes));
    }

    public function test_grayscale_cmyk_incomplete_malformed_and_incompatible_profiles_are_not_attached(): void
    {
        $rgb = $this->profile();
        $broken = substr_replace($rgb, pack('N', strlen($rgb) + 4), 0, 4); // declared size mismatch

        $cases = [
            'gray profile' => $this->jpegWithProfile($this->profile('GRAY')),
            'cmyk profile on rgb pixels' => $this->jpegWithProfile($this->profile('CMYK')),
            'device link' => $this->jpegWithProfile($this->profile(class: 'link')),
            'no TRC or A2B tags' => $this->jpegWithProfile($this->profile(trc: false)),
            'size mismatch' => $this->jpegWithProfile($broken),
            'not a profile' => $this->jpegWithProfile(str_repeat('x', 400)),
            'missing segment' => $this->jpegWithProfile($this->profile(padding: 100_000), only: [1]),
            'inconsistent count' => $this->jpegWithProfile($rgb, declaredCount: 2),
            'png bad crc' => $this->pngWithProfile($rgb, badCrc: true),
            'png truncated zlib' => $this->pngWithProfile($rgb, compressed: substr(gzcompress($rgb), 0, 40)),
            'gray png' => $this->grayPngWithProfile($rgb),
            'webp without the icc flag' => $this->webpWithProfile($rgb, flag: false),
        ];

        foreach ($cases as $label => $bytes) {
            $ext = str_starts_with($label, 'png') || $label === 'gray png' ? 'png' : (str_starts_with($label, 'webp') ? 'webp' : 'jpg');
            $image = $this->prepare('product_images/'.md5($label).'.'.$ext, $bytes);
            $this->assertNull($this->embedded($image->bytes), $label);
        }
    }

    public function test_an_oversized_profile_is_refused_not_truncated(): void
    {
        $huge = $this->profile(padding: IccProfile::MAX_BYTES);

        foreach (['product_images/huge.jpg' => $this->jpegWithProfile($huge), 'product_images/huge.png' => $this->pngWithProfile($huge), 'product_images/huge.webp' => $this->webpWithProfile($huge)] as $path => $bytes) {
            try {
                $this->prepare($path, $bytes);
                $this->fail("{$path}: expected unsupported_colorspace");
            } catch (ImagePreparationException $e) {
                $this->assertSame(ImagePreparationException::UNSUPPORTED_COLORSPACE, $e->reason, $path);
            }
        }

        // A zlib bomb in iCCP stops inflating just past the limit.
        try {
            $this->prepare('product_images/bomb.png', $this->pngWithProfile('', compressed: gzcompress(str_repeat("\0", 8 * 1024 * 1024), 9)));
            $this->fail('expected unsupported_colorspace');
        } catch (ImagePreparationException $e) {
            $this->assertSame(ImagePreparationException::UNSUPPORTED_COLORSPACE, $e->reason);
        }
    }
}
