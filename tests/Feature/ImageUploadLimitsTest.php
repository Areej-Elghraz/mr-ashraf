<?php

namespace Tests\Feature;

use App\Models\About;
use App\Models\User;
use App\Support\Catalog\ImageRef;
use App\Support\Catalog\Images\CatalogImagePreparer;
use App\Support\Catalog\Images\ImageRole;
use App\Support\ImagePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ImagePolicy::rule() on every upload: 2048 KB, the configured formats, max 6000 x 6000 and
 * 16,000,000 pixels, no CMYK JPEG, no embedded ICC profile over 128 KB — read from METADATA only.
 * Oversized-dimension fixtures are small, valid files whose header declares the size (exactly
 * what the rule reads, and the "decompression bomb" case), so no huge image is ever decoded.
 */
class ImageUploadLimitsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $temporary = [];

    protected function tearDown(): void
    {
        foreach ($this->temporary as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function file(string $bytes, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $bytes);
        $this->temporary[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }

    private function gd(int $w, int $h, string $format, bool $alpha = false, bool $gray = false): string
    {
        $im = $gray ? imagecreate($w, $h) : imagecreatetruecolor($w, $h);
        if ($gray) {
            for ($i = 0; $i < 4; $i++) {
                imagefilledrectangle($im, $i * intdiv($w, 4), 0, $w - 1, $h - 1, imagecolorallocate($im, $i * 60, $i * 60, $i * 60));
            }
        } elseif ($alpha) {
            imagealphablending($im, false);
            imagesavealpha($im, true);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
            imagefilledrectangle($im, intdiv($w, 4), intdiv($h, 4), intdiv($w * 3, 4), intdiv($h * 3, 4), imagecolorallocatealpha($im, 200, 30, 30, 0));
        } else {
            imagefill($im, 0, 0, imagecolorallocate($im, 30, 120, 200));
        }
        ob_start();
        match ($format) {
            'png' => imagepng($im),
            'webp' => imagewebp($im, null, 90),
            'gif' => imagegif($im),
            default => imagejpeg($im, null, 85),
        };

        return (string) ob_get_clean();
    }

    /** A valid 8x8 PNG whose IHDR declares $w x $h (CRC recomputed). */
    private function pngDeclaring(int $w, int $h): string
    {
        $png = $this->gd(8, 8, 'png');
        $ihdr = 'IHDR'.pack('NN', $w, $h).substr($png, 24, 5);

        return substr($png, 0, 12).$ihdr.pack('N', crc32($ihdr)).substr($png, 33);
    }

    /** A valid JPEG whose SOF header declares $w x $h and $channels components. */
    private function jpegDeclaring(int $w, int $h, int $channels = 3): string
    {
        $jpeg = $this->gd(16, 16, 'jpeg');
        $sof = strpos($jpeg, "\xFF\xC0");
        $this->assertNotFalse($sof);

        return substr($jpeg, 0, $sof + 5).pack('nn', $h, $w).chr($channels).substr($jpeg, $sof + 10);
    }

    /** A JPEG carrying an embedded ICC profile of about $kb KB (APP2 ICC_PROFILE chunks). */
    private function jpegWithIcc(int $kb): string
    {
        $jpeg = $this->gd(16, 16, 'jpeg');
        $chunks = str_split(str_repeat("\x00", $kb * 1024), 60000);
        $app2 = '';
        foreach ($chunks as $i => $chunk) {
            $payload = "ICC_PROFILE\0".chr($i + 1).chr(count($chunks)).$chunk;
            $app2 .= "\xFF\xE2".pack('n', strlen($payload) + 2).$payload;
        }

        return "\xFF\xD8".$app2.substr($jpeg, 2);
    }

    /** @return array<int, string> validation messages for the file (empty = accepted) */
    private function errors(UploadedFile $file): array
    {
        return Validator::make(['image' => $file], ['image' => ['required', ImagePolicy::rule()]])->errors()->get('image');
    }

    public function test_dimension_and_pixel_boundaries(): void
    {
        $this->assertSame([], $this->errors($this->file($this->pngDeclaring(6000, 2666), 'a.png')), '6000 x 2666 (16.0M - ) accepted');
        $this->assertSame([], $this->errors($this->file($this->pngDeclaring(4000, 4000), 'a.png')), 'exactly 16,000,000 pixels accepted');
        $this->assertSame([], $this->errors($this->file($this->jpegDeclaring(6000, 1000), 'a.jpg')), 'JPEG at the max side accepted');

        $wide = $this->errors($this->file($this->pngDeclaring(6001, 100), 'a.png'));
        $this->assertCount(1, $wide);
        $this->assertStringContainsString('6000×6000', $wide[0]);
        $this->assertNotSame([], $this->errors($this->file($this->jpegDeclaring(100, 6001), 'a.jpg')), 'height over the max side');

        // Under 2 MB, sides within 6000, but 4001 x 4000 = 16,004,000 pixels.
        $pixels = $this->errors($this->file($this->pngDeclaring(4001, 4000), 'a.png'));
        $this->assertCount(1, $pixels);
        $this->assertStringContainsString('بكسلات', $pixels[0]);
        // Under 2 MB, 8000 x 8000 (the decompression-bomb shape): rejected without decoding.
        $this->assertNotSame([], $this->errors($this->file($this->pngDeclaring(8000, 8000), 'a.png')));
    }

    public function test_supported_formats_grayscale_and_transparency_are_accepted(): void
    {
        foreach ([
            'rgb.jpg' => $this->gd(300, 200, 'jpeg'),
            'rgb.png' => $this->gd(300, 200, 'png'),
            'alpha.png' => $this->gd(300, 200, 'png', true),
            'alpha.webp' => $this->gd(300, 200, 'webp', true),
            'gray.png' => $this->gd(300, 200, 'png', false, true),
            'anim.gif' => $this->gd(300, 200, 'gif'),
            'gray-1-channel.jpg' => $this->jpegDeclaring(300, 200, 1), // a 1-channel (grayscale) JPEG is not CMYK
        ] as $name => $bytes) {
            $this->assertSame([], $this->errors($this->file($bytes, $name)), $name);
        }
    }

    public function test_cmyk_jpeg_and_oversized_icc_profiles_are_rejected(): void
    {
        $cmyk = $this->errors($this->file($this->jpegDeclaring(300, 200, 4), 'cmyk.jpg'));
        $this->assertCount(1, $cmyk);
        $this->assertStringContainsString('CMYK', $cmyk[0]);

        $this->assertSame([], $this->errors($this->file($this->jpegWithIcc(100), 'icc-ok.jpg')), 'ICC profile under 128 KB accepted');
        $icc = $this->errors($this->file($this->jpegWithIcc(130), 'icc-big.jpg'));
        $this->assertCount(1, $icc);
        $this->assertStringContainsString('ICC', $icc[0]);
    }

    public function test_file_size_boundary_and_other_rules_still_apply(): void
    {
        $this->assertSame([], $this->errors(UploadedFile::fake()->image('ok.jpg', 100, 100)->size(2048)));
        $this->assertNotSame([], $this->errors(UploadedFile::fake()->image('big.jpg', 100, 100)->size(2049)));
        $this->assertNotSame([], $this->errors($this->file('<svg xmlns="http://www.w3.org/2000/svg"/>', 'a.svg')), 'SVG still rejected');
        $this->assertNotSame([], $this->errors($this->file('not an image', 'a.jpg')), 'non-image still rejected');
    }

    public function test_limits_stay_within_what_the_catalog_preparer_accepts(): void
    {
        $catalog = config('mr_ashraf.catalog.images');

        $this->assertLessThanOrEqual($catalog['max_side'], ImagePolicy::maxWidth());
        $this->assertLessThanOrEqual($catalog['max_side'], ImagePolicy::maxHeight());
        $this->assertLessThanOrEqual($catalog['max_pixels'], ImagePolicy::maxPixels());
        $this->assertLessThanOrEqual($catalog['max_input_bytes'], ImagePolicy::maxKilobytes() * 1024);
    }

    public function test_accepted_grayscale_and_transparent_images_are_prepared_by_the_catalog(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        foreach (['product_images/gray.png' => $this->gd(400, 300, 'png', false, true), 'product_images/alpha.webp' => $this->gd(400, 300, 'webp', true)] as $relative => $bytes) {
            $this->assertSame([], $this->errors($this->file($bytes, basename($relative))));
            Storage::disk('public')->put($relative, $bytes);
            $path = Storage::disk('public')->path($relative);
            clearstatcache(true, $path);

            $image = app(CatalogImagePreparer::class)->prepare(new ImageRef($relative, true, filesize($path), filemtime($path)), ImageRole::GridCard);
            $this->assertSame('image/jpeg', $image->mime, $relative);
        }
    }

    public function test_upload_endpoint_returns_the_standard_422_envelope(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['access']);
        About::create(['image' => 'about/existing.jpg']);

        $this->post('/api/v1/admin/platform/about', ['_method' => 'PATCH', 'image' => $this->file($this->pngDeclaring(6001, 10), 'big.png')], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('image');

        $this->post('/api/v1/admin/platform/about', ['_method' => 'PATCH', 'image' => UploadedFile::fake()->image('ok.jpg', 1200, 800)], ['Accept' => 'application/json'])
            ->assertOk();
    }
}
