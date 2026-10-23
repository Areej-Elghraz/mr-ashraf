<?php

namespace Tests\Feature;

use App\Support\Catalog\ImageRef;
use App\Support\Catalog\Images\CatalogImageCache;
use App\Support\Catalog\Images\CatalogImagePreparer;
use App\Support\Catalog\Images\GdCapabilities;
use App\Support\Catalog\Images\ImagePreparationException;
use App\Support\Catalog\Images\ImageRole;
use App\Support\Catalog\Images\SourceIdentity;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogImagePreparerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
    }

    private function preparer(): CatalogImagePreparer
    {
        return new CatalogImagePreparer(new CatalogImageCache);
    }

    private function abs(string $relative): string
    {
        return Storage::disk('public')->path($relative);
    }

    private function ref(string $relative): ImageRef
    {
        $path = $this->abs($relative);
        clearstatcache(true, $path);

        return new ImageRef($relative, true, filesize($path), filemtime($path));
    }

    /** A gradient image so resampling and compression behave like a photo. */
    private function image(string $relative, int $w, int $h, string $format = 'jpeg', bool $alpha = false): string
    {
        $im = imagecreatetruecolor($w, $h);
        if ($alpha) {
            imagealphablending($im, false);
            imagesavealpha($im, true);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
            imagefilledrectangle($im, (int) ($w / 4), (int) ($h / 4), (int) ($w * 3 / 4), (int) ($h * 3 / 4), imagecolorallocatealpha($im, 255, 0, 0, 0));
        } else {
            for ($x = 0; $x < $w; $x += 4) {
                imagefilledrectangle($im, $x, 0, $x + 3, $h - 1, imagecolorallocate($im, ($x * 7) % 256, ($x * 3) % 256, 120));
            }
        }
        ob_start();
        match ($format) {
            'png' => imagepng($im),
            'webp' => imagewebp($im),
            'gif' => imagegif($im),
            default => imagejpeg($im, null, 90),
        };
        Storage::disk('public')->put($relative, (string) ob_get_clean());

        return $relative;
    }

    private function decode(string $bytes): GdImage
    {
        return imagecreatefromstring($bytes);
    }

    private function assertReason(string $reason, callable $callback): void
    {
        try {
            $callback();
            $this->fail("expected {$reason}");
        } catch (ImagePreparationException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_cover_crops_have_the_slot_aspect_ratio_and_the_role_scale_at_most(): void
    {
        // Large enough to reach 2x every slot (3x the TOC thumbnail, images.role_scale) except the
        // cover; small enough to decode within the real memory_limit even late in the full suite.
        $this->image('product_images/big.jpg', 1300, 975);
        $expected = [
            ImageRole::GridCard->value => [646, 480],
            ImageRole::FeaturedHero->value => [812, 920],
            ImageRole::GalleryWide->value => [600, 390],
            ImageRole::GalleryThird->value => [423, 390],
            ImageRole::GalleryQuarter->value => [309, 390],
            ImageRole::TocThumb->value => [240, 240],     // role_scale 3
            ImageRole::Cover->value => [689, 975],   // cropped to the cover aspect, not upscaled
        ];

        foreach ($expected as $role => [$w, $h]) {
            $image = $this->preparer()->prepare($this->ref('product_images/big.jpg'), ImageRole::from($role));
            $this->assertSame('image/jpeg', $image->mime, $role);
            $this->assertSame([$w, $h], [$image->width, $image->height], $role);
            $this->assertSame([$w, $h], array_slice(getimagesizefromstring($image->bytes), 0, 2), $role);
            [$boxW, $boxH] = ImageRole::from($role)->box();
            $this->assertEqualsWithDelta($boxW / $boxH, $w / $h, 0.005, "{$role} aspect");
        }
    }

    public function test_images_are_never_upscaled(): void
    {
        $this->image('product_images/small.jpg', 120, 120);

        $image = $this->preparer()->prepare($this->ref('product_images/small.jpg'), ImageRole::GridCard);

        $this->assertSame([120, 89], [$image->width, $image->height]);
    }

    public function test_logo_keeps_transparency_and_photos_are_flattened_on_white(): void
    {
        $this->image('product_images/logo.png', 600, 300, 'png', true);

        $logo = $this->preparer()->prepare($this->ref('product_images/logo.png'), ImageRole::SupplierLogo);
        $this->assertSame('image/png', $logo->mime);
        // Cut to the square 40px inner area (cover, centred), x role_scale 6 = 240px.
        $this->assertSame([240, 240], [$logo->width, $logo->height]);
        $im = $this->decode($logo->bytes);
        $this->assertSame(127, (imagecolorat($im, 1, 1) >> 24) & 0x7F, 'corner stays transparent');
        $this->assertSame(0, (imagecolorat($im, 120, 120) >> 24) & 0x7F, 'centre stays opaque');

        $photo = $this->preparer()->prepare($this->ref('product_images/logo.png'), ImageRole::TocThumb);
        $this->assertSame('image/jpeg', $photo->mime);
        $corner = imagecolorat($this->decode($photo->bytes), 1, 1);
        $this->assertGreaterThan(240, ($corner >> 16) & 255, 'transparent becomes white, not black');

        // A JPEG logo is re-encoded losslessly as PNG (sharp edges, no second JPEG pass).
        $this->image('product_images/logo.jpg', 600, 300);
        $jpegLogo = $this->preparer()->prepare($this->ref('product_images/logo.jpg'), ImageRole::SupplierLogo);
        $this->assertSame('image/png', $jpegLogo->mime);
        $this->assertSame([240, 240], [$jpegLogo->width, $jpegLogo->height]);
    }

    public function test_a_small_logo_is_never_upscaled(): void
    {
        $this->image('product_images/small-logo.png', 90, 60, 'png', true);

        $logo = $this->preparer()->prepare($this->ref('product_images/small-logo.png'), ImageRole::SupplierLogo);

        // Square crop of the 90x60 source (60x60); never scaled up to 240.
        $this->assertSame('image/png', $logo->mime);
        $this->assertSame([60, 60], [$logo->width, $logo->height]);
    }

    public function test_a_source_type_this_gd_cannot_decode_fails_explicitly_as_unsupported(): void
    {
        $this->image('product_images/a.webp', 800, 600, 'webp');
        $this->image('product_images/a.jpg', 800, 600);
        // A GD build with JPEG + PNG only (no WebP / GIF).
        $preparer = new CatalogImagePreparer(new CatalogImageCache, new class extends GdCapabilities
        {
            protected function types(): int
            {
                return IMG_JPG | IMG_PNG;
            }
        });

        try {
            $preparer->prepare($this->ref('product_images/a.webp'), ImageRole::GridCard);
            $this->fail('expected unsupported');
        } catch (ImagePreparationException $e) {
            $this->assertSame(ImagePreparationException::UNSUPPORTED, $e->reason);
            $this->assertStringContainsString('image/webp decoding is not available', $e->getMessage());
        }
        $this->assertSame(646, $preparer->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard)->width);
    }

    public function test_the_gd_of_this_php_decodes_every_supported_type(): void
    {
        $gd = new GdCapabilities;

        $this->assertTrue($gd->available());
        foreach ([IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP] as $type) {
            $this->assertTrue($gd->decodes($type), image_type_to_mime_type($type));
        }
        $this->assertFalse($gd->decodes(IMAGETYPE_BMP));
    }

    public function test_webp_and_gif_sources_are_supported(): void
    {
        $this->image('product_images/a.webp', 800, 600, 'webp');
        $this->image('product_images/a.gif', 800, 600, 'gif');

        $this->assertSame([646, 480], [$this->preparer()->prepare($this->ref('product_images/a.webp'), ImageRole::GridCard)->width, 480]);
        $this->assertSame(646, $this->preparer()->prepare($this->ref('product_images/a.gif'), ImageRole::GridCard)->width);
    }

    public function test_exif_orientation_is_applied(): void
    {
        // 40x20: left half red, right half blue; orientation 6 = rotate 90 degrees clockwise.
        $im = imagecreatetruecolor(40, 20);
        imagefilledrectangle($im, 0, 0, 19, 19, imagecolorallocate($im, 255, 0, 0));
        imagefilledrectangle($im, 20, 0, 39, 19, imagecolorallocate($im, 0, 0, 255));
        ob_start();
        imagejpeg($im, null, 95);
        $jpeg = (string) ob_get_clean();

        foreach ([6 => ['red', 'blue'], 8 => ['blue', 'red']] as $orientation => [$top, $bottom]) {
            $tiff = "MM\x00\x2A\x00\x00\x00\x08"."\x00\x01"."\x01\x12\x00\x03\x00\x00\x00\x01\x00".chr($orientation)."\x00\x00"."\x00\x00\x00\x00";
            $app1 = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\x00\x00".$tiff;
            Storage::disk('public')->put("product_images/o{$orientation}.jpg", "\xFF\xD8".$app1.substr($jpeg, 2));

            // A portrait cover role keeps the rotated 20x40 shape (cut to 154.5:195 => 20x25).
            $image = $this->preparer()->prepare($this->ref("product_images/o{$orientation}.jpg"), ImageRole::GalleryQuarter);
            $this->assertSame([20, 25], [$image->width, $image->height], "orientation {$orientation}");
            $out = $this->decode($image->bytes);
            $color = fn ($y) => (imagecolorat($out, 10, $y) >> 16 & 255) > 128 ? 'red' : 'blue';
            $this->assertSame([$top, $bottom], [$color(3), $color(22)], "orientation {$orientation}");
        }
    }

    private function withOrientation(string $jpeg, int $orientation): string
    {
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"."\x00\x01"."\x01\x12\x00\x03\x00\x00\x00\x01\x00".chr($orientation)."\x00\x00"."\x00\x00\x00\x00";

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\x00\x00".$tiff.substr($jpeg, 2);
    }

    public function test_all_eight_exif_orientations_match_the_displayed_image(): void
    {
        // 300x200 in four flat regions split at one third (asymmetric): every orientation permutes
        // them differently, and a wrong crop or squash moves the edges.
        [$w, $h] = [300, 200];
        $src = imagecreatetruecolor($w, $h);
        $colors = [[230, 20, 20], [20, 200, 20], [20, 20, 230], [230, 230, 20]];
        [$sx, $sy] = [100, 67];
        foreach ([[0, 0, $sx - 1, $sy - 1], [$sx, 0, $w - 1, $sy - 1], [0, $sy, $sx - 1, $h - 1], [$sx, $sy, $w - 1, $h - 1]] as $i => $rect) {
            imagefilledrectangle($src, ...[...$rect, imagecolorallocate($src, ...$colors[$i])]);
        }
        ob_start();
        imagejpeg($src, null, 95);
        $jpeg = (string) ob_get_clean();
        $stored = imagecreatefromstring($jpeg);

        // EXIF: displayed pixel (x, y) = stored pixel at these coordinates (independent of GD).
        $mapping = [
            1 => fn ($x, $y) => [$x, $y],
            2 => fn ($x, $y) => [$w - 1 - $x, $y],
            3 => fn ($x, $y) => [$w - 1 - $x, $h - 1 - $y],
            4 => fn ($x, $y) => [$x, $h - 1 - $y],
            5 => fn ($x, $y) => [$y, $x],
            6 => fn ($x, $y) => [$y, $h - 1 - $x],
            7 => fn ($x, $y) => [$w - 1 - $y, $h - 1 - $x],
            8 => fn ($x, $y) => [$w - 1 - $y, $x],
        ];

        foreach ($mapping as $orientation => $map) {
            Storage::disk('public')->put("product_images/o{$orientation}.jpg", $this->withOrientation($jpeg, $orientation));
            $image = $this->preparer()->prepare($this->ref("product_images/o{$orientation}.jpg"), ImageRole::GridCard);

            [$dw, $dh] = $orientation >= 5 ? [$h, $w] : [$w, $h];
            $display = imagecreatetruecolor($dw, $dh);
            for ($y = 0; $y < $dh; $y++) {
                for ($x = 0; $x < $dw; $x++) {
                    imagesetpixel($display, $x, $y, imagecolorat($stored, ...$map($x, $y)));
                }
            }
            // Expected: centre crop of the displayed image to the 323:240 slot, at the output size.
            $cropW = (int) round(min($dw, $dh * 323 / 240));
            $cropH = (int) round(min($dh, $cropW * 240 / 323));
            $expected = imagecreatetruecolor($image->width, $image->height);
            imagecopyresampled($expected, $display, 0, 0, intdiv($dw - $cropW, 2), intdiv($dh - $cropH, 2), $image->width, $image->height, $cropW, $cropH);

            $this->assertSame($orientation >= 5 ? [200, 149] : [269, 200], [$image->width, $image->height], "orientation {$orientation}");
            $out = $this->decode($image->bytes);
            $diff = 0;
            $n = 0;
            for ($y = 0; $y < $image->height; $y += 3) {
                for ($x = 0; $x < $image->width; $x += 3) {
                    [$a, $b] = [imagecolorat($out, $x, $y), imagecolorat($expected, $x, $y)];
                    $diff += max(abs(($a >> 16 & 255) - ($b >> 16 & 255)), abs(($a >> 8 & 255) - ($b >> 8 & 255)), abs(($a & 255) - ($b & 255)));
                    $n++;
                }
            }
            $this->assertLessThan(4, $diff / $n, "orientation {$orientation}: mean difference from the displayed image");
        }
    }

    public function test_a_corrupt_or_unexpected_cache_entry_is_rebuilt_from_the_original(): void
    {
        $this->image('product_images/a.jpg', 800, 600);
        $good = $this->preparer()->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard);
        $entry = glob(Storage::disk('local')->path('catalog-cache/images').'/*/*.jpg')[0];
        $usage = fn () => (int) file_get_contents(Storage::disk('local')->path('catalog-cache/images/.usage'));
        $this->assertSame(strlen($good->bytes), $usage());

        ob_start();
        imagepng(imagecreatetruecolor(646, 480));
        $png = (string) ob_get_clean();
        ob_start();
        imagejpeg(imagecreatetruecolor(100, 74));
        $otherSize = (string) ob_get_clean();

        $bad = [
            'garbage' => 'not an image at all',
            'truncated' => substr($good->bytes, 0, intdiv(strlen($good->bytes), 2)),
            'no end marker' => substr($good->bytes, 0, -2),
            'wrong format' => $png,
            'wrong size' => $otherSize,
            'over the output cap' => str_repeat('x', (int) config('mr_ashraf.catalog.images.max_output_bytes') + 1),
        ];

        foreach ($bad as $label => $bytes) {
            file_put_contents($entry, $bytes);

            $image = $this->preparer()->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard);

            $this->assertFalse($image->fromCache, $label);
            $this->assertSame([646, 480], [$image->width, $image->height], $label);
            $this->assertInstanceOf(GdImage::class, $this->decode($image->bytes), $label);
        }

        // Each rebuild replaced the entry, and the usage total stayed exact.
        clearstatcache();
        $this->assertSame(file_get_contents($entry), $image->bytes);
        $this->assertSame(filesize($entry), $usage());
        $this->assertTrue($this->preparer()->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard)->fromCache);
    }

    public function test_input_limits_are_checked_before_decoding(): void
    {
        $this->image('product_images/big.jpg', 2000, 1500);

        config(['mr_ashraf.catalog.images.max_input_bytes' => 100]);
        $this->assertReason(ImagePreparationException::TOO_LARGE, fn () => $this->preparer()->prepare($this->ref('product_images/big.jpg'), ImageRole::GridCard));

        config(['mr_ashraf.catalog.images.max_input_bytes' => 10 * 1024 * 1024, 'mr_ashraf.catalog.images.max_pixels' => 2_000_000]);
        $this->assertReason(ImagePreparationException::TOO_MANY_PIXELS, fn () => $this->preparer()->prepare($this->ref('product_images/big.jpg'), ImageRole::GridCard));

        config(['mr_ashraf.catalog.images.max_pixels' => 16_000_000, 'mr_ashraf.catalog.images.max_side' => 1999]);
        $this->assertReason(ImagePreparationException::TOO_MANY_PIXELS, fn () => $this->preparer()->prepare($this->ref('product_images/big.jpg'), ImageRole::GridCard));

        config(['mr_ashraf.catalog.images.max_side' => 8000, 'mr_ashraf.catalog.images.memory_limit_bytes' => 32 * 1024 * 1024]);
        $this->assertReason(ImagePreparationException::INSUFFICIENT_MEMORY, fn () => $this->preparer()->prepare($this->ref('product_images/big.jpg'), ImageRole::GridCard));
    }

    public function test_output_size_is_capped_with_one_lower_quality_retry(): void
    {
        $this->image('product_images/a.jpg', 1600, 1200);
        $q82 = strlen($this->preparer()->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard)->bytes);

        Storage::fake('local'); // empty cache
        config(['mr_ashraf.catalog.images.max_output_bytes' => $q82 - 1]);
        $retried = $this->preparer()->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard);
        $this->assertLessThan($q82, strlen($retried->bytes));

        Storage::fake('local');
        config(['mr_ashraf.catalog.images.max_output_bytes' => 100]);
        $this->assertReason(ImagePreparationException::OUTPUT_TOO_LARGE, fn () => $this->preparer()->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard));
    }

    public function test_unsupported_cmyk_svg_corrupt_and_missing_sources(): void
    {
        // A JPEG header whose frame declares 4 components (CMYK): rejected before decoding.
        $sof = "\xFF\xC0".pack('n', 20)."\x08".pack('n', 10).pack('n', 10)."\x04"."\x01\x11\x00\x02\x11\x00\x03\x11\x00\x04\x11\x00";
        Storage::disk('public')->put('product_images/cmyk.jpg', "\xFF\xD8".$sof."\xFF\xD9");
        $this->assertReason(ImagePreparationException::UNSUPPORTED_COLORSPACE, fn () => $this->preparer()->prepare($this->ref('product_images/cmyk.jpg'), ImageRole::GridCard));

        Storage::disk('public')->put('product_images/a.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>');
        $this->assertReason(ImagePreparationException::UNSUPPORTED, fn () => $this->preparer()->prepare($this->ref('product_images/a.svg'), ImageRole::GridCard));

        // Valid 3-component header, no image data.
        $rgb = "\xFF\xC0".pack('n', 17)."\x08".pack('n', 10).pack('n', 10)."\x03"."\x01\x11\x00\x02\x11\x00\x03\x11\x00";
        Storage::disk('public')->put('product_images/broken.jpg', "\xFF\xD8".$rgb.random_bytes(64)."\xFF\xD9");
        $this->assertReason(ImagePreparationException::UNREADABLE, fn () => $this->preparer()->prepare($this->ref('product_images/broken.jpg'), ImageRole::GridCard));

        Storage::disk('public')->put('product_images/noise.jpg', random_bytes(500));
        $this->assertReason(ImagePreparationException::UNREADABLE, fn () => $this->preparer()->prepare($this->ref('product_images/noise.jpg'), ImageRole::GridCard));

        $this->assertReason(ImagePreparationException::MISSING, fn () => $this->preparer()->prepare(new ImageRef('product_images/none.jpg', false, null, null), ImageRole::GridCard));
        $this->assertSame([], glob(Storage::disk('local')->path('catalog-cache/images').'/*/*'), 'failures leave nothing in the cache');
    }

    public function test_a_source_changed_since_the_snapshot_or_during_the_read_is_stale(): void
    {
        $this->image('product_images/a.jpg', 800, 600);
        $ref = $this->ref('product_images/a.jpg');

        $this->assertReason(ImagePreparationException::STALE, fn () => $this->preparer()->prepare(new ImageRef($ref->path, true, $ref->size + 1, $ref->lastModified), ImageRole::GridCard));
        $this->assertReason(ImagePreparationException::STALE, fn () => $this->preparer()->prepare(new ImageRef($ref->path, true, $ref->size, $ref->lastModified - 1), ImageRole::GridCard));

        // Replaced between the identity check and the read — growing, and with the same size
        // (a different file renamed over it: only ctime / inode reveal the change).
        foreach (['append' => fn ($p) => file_put_contents($p, file_get_contents($p).'x'), 'same-size replace' => function ($p) {
            file_put_contents($p.'.new', strrev((string) file_get_contents($p)));
            rename($p.'.new', $p);
        }] as $label => $change) {
            $racing = new class(new CatalogImageCache, $change) extends CatalogImagePreparer
            {
                public function __construct(CatalogImageCache $cache, private $change)
                {
                    parent::__construct($cache);
                }

                protected function readSource(string $path, SourceIdentity $before, string $relative): string
                {
                    ($this->change)($path);

                    return parent::readSource($path, $before, $relative);
                }
            };
            $this->image('product_images/a.jpg', 800, 600);
            $this->assertReason(ImagePreparationException::STALE, fn () => $racing->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard));
        }
        $this->assertSame([], glob(Storage::disk('local')->path('catalog-cache/images').'/*/*'));
    }

    public function test_a_same_size_replacement_after_the_snapshot_is_stale_with_a_full_identity(): void
    {
        $this->image('product_images/a.jpg', 800, 600);
        $path = $this->abs('product_images/a.jpg');
        $snapshotRef = ImageRef::of('product_images/a.jpg', SourceIdentity::of($path)); // as the S5 loader captures it

        // Another file of the same size renamed over it, mtime restored: only ctime / inode differ.
        [$size, $mtime] = [filesize($path), filemtime($path)];
        sleep(1);
        file_put_contents($path.'.new', str_pad(strrev((string) file_get_contents($path)), $size, "\0"));
        rename($path.'.new', $path);
        touch($path, $mtime);
        clearstatcache(true, $path);
        $this->assertSame([$size, $mtime], [filesize($path), filemtime($path)]);

        $this->assertReason(ImagePreparationException::STALE, fn () => $this->preparer()->prepare($snapshotRef, ImageRole::GridCard));
        $this->assertSame([], glob(Storage::disk('local')->path('catalog-cache/images').'/*/*'));
    }

    public function test_each_identity_field_is_compared_when_captured(): void
    {
        $this->image('product_images/b.jpg', 800, 600);
        $now = SourceIdentity::of($this->abs('product_images/b.jpg'));
        $ref = fn (int $ds = 0, int $dm = 0, ?int $ctime = null, ?int $inode = null) => new ImageRef('product_images/b.jpg', true, $now->size + $ds, $now->mtime + $dm, $ctime, $inode);

        foreach (['size' => $ref(ds: 1), 'mtime' => $ref(dm: -1), 'ctime' => $ref(ctime: $now->ctime - 1, inode: $now->inode), 'inode' => $ref(ctime: $now->ctime, inode: $now->inode + 1)] as $label => $stale) {
            $this->assertFalse($stale->matches($now), $label);
            $this->assertReason(ImagePreparationException::STALE, fn () => $this->preparer()->prepare($stale, ImageRole::GridCard));
        }
        $this->assertTrue($ref(ctime: $now->ctime, inode: $now->inode)->matches($now));
        $this->assertTrue($ref()->matches($now), 'older references without ctime / inode still work');
        $this->assertSame(646, $this->preparer()->prepare($ref(ctime: $now->ctime, inode: $now->inode), ImageRole::GridCard)->width);
    }

    public function test_cache_hits_skip_decoding_and_a_same_path_replacement_is_not_reused(): void
    {
        $this->image('product_images/a.jpg', 800, 600);
        $decodes = 0;
        $counting = new class(new CatalogImageCache, $decodes) extends CatalogImagePreparer
        {
            public function __construct(CatalogImageCache $cache, private int &$count)
            {
                parent::__construct($cache);
            }

            protected function decode(string $bytes, string $relative): GdImage
            {
                $this->count++;

                return parent::decode($bytes, $relative);
            }
        };

        $first = $counting->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard);
        $second = $counting->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard);
        $this->assertFalse($first->fromCache);
        $this->assertTrue($second->fromCache);
        $this->assertSame($first->bytes, $second->bytes);
        $this->assertSame(1, $decodes);

        // Same path, same size, same mtime, different file: ctime/inode change, so no reuse.
        $path = $this->abs('product_images/a.jpg');
        clearstatcache(true, $path);
        [$size, $mtime] = [filesize($path), filemtime($path)];
        sleep(1);
        $im = imagecreatetruecolor(800, 600);
        imagefill($im, 0, 0, imagecolorallocate($im, 0, 200, 0));
        ob_start();
        imagejpeg($im, null, 90);
        $replacement = str_pad((string) ob_get_clean(), $size, "\0");
        file_put_contents($path.'.new', substr($replacement, 0, $size));
        rename($path.'.new', $path);
        touch($path, $mtime);

        $third = $counting->prepare($this->ref('product_images/a.jpg'), ImageRole::GridCard);
        $this->assertFalse($third->fromCache);
        $this->assertNotSame($first->bytes, $third->bytes);
        $this->assertSame(2, $decodes);
    }

    public function test_original_files_are_never_modified(): void
    {
        $files = [$this->image('product_images/a.jpg', 1000, 750), $this->image('product_images/b.png', 300, 300, 'png', true), $this->image('product_images/c.webp', 500, 500, 'webp')];
        $before = array_map(fn ($f) => [hash_file('sha256', $this->abs($f)), filemtime($this->abs($f))], $files);

        foreach ($files as $file) {
            foreach (ImageRole::cases() as $role) {
                $this->preparer()->prepare($this->ref($file), $role);
            }
        }

        clearstatcache();
        $this->assertSame($before, array_map(fn ($f) => [hash_file('sha256', $this->abs($f)), filemtime($this->abs($f))], $files));
    }
}
