<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Support\Catalog\CatalogImagePath;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\CatalogReadinessResult;
use App\Support\Catalog\ImageRef;
use App\Support\Catalog\Images\CatalogImageCache;
use App\Support\Catalog\Images\CatalogImagePreparer;
use App\Support\Catalog\Images\ImagePreparationException;
use App\Support\Catalog\Images\ImageRole;
use App\Support\Catalog\UnsafeImagePathException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * S5: stored image paths are validated before any filesystem access (CatalogImagePath), resolved
 * inside the real public disk root only, and reported as invalid_image_paths by readiness.
 */
class CatalogImagePathTest extends TestCase
{
    use RefreshDatabase;

    private string $outside;

    /** @var list<string> links created by the test (removed without touching their targets) */
    private array $links = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        config(['mr_ashraf.catalog.enabled' => true]);
        $this->outside = storage_path('framework/testing/catalog-outside-'.Str::random(6));
        File::ensureDirectoryExists($this->outside);
    }

    protected function tearDown(): void
    {
        foreach ($this->links as $link) {
            PHP_OS_FAMILY === 'Windows' ? exec('cmd /c rmdir "'.$link.'"') : @unlink($link);
        }
        File::deleteDirectory($this->outside);

        parent::tearDown();
    }

    private function jpeg(): string
    {
        $im = imagecreatetruecolor(600, 500);
        imagefill($im, 0, 0, imagecolorallocate($im, 120, 80, 40));
        ob_start();
        imagejpeg($im);

        return (string) ob_get_clean();
    }

    private function file(string $directory): string
    {
        $path = $directory.'/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, $this->jpeg());

        return $path;
    }

    /**
     * A directory link inside the public disk: a symlink, or on Windows (where symlinks need a
     * privilege) a directory junction. Skips only when neither can be created.
     */
    private function directoryLink(string $targetDirectory, string $relative): void
    {
        $link = str_replace('/', DIRECTORY_SEPARATOR, Storage::disk('public')->path($relative));
        File::ensureDirectoryExists(dirname($link));
        $target = str_replace('/', DIRECTORY_SEPARATOR, $targetDirectory);
        $created = @symlink($target, $link);
        if (! $created && PHP_OS_FAMILY === 'Windows') {
            exec('cmd /c mklink /J "'.$link.'" "'.$target.'"', $output, $code);
            $created = $code === 0;
        }
        if (! $created) {
            $this->markTestSkipped('Neither a symlink nor a junction can be created on this system.');
        }
        $this->links[] = $link;
    }

    public function test_paths_follow_the_upload_directories_and_reject_unsafe_forms(): void
    {
        $allowed = [
            'product_images/5f1c2e.jpg',
            'products/23/eact35IkiNSp9UhyOPN87mnzTiWu5k5Mi9qiuD5n.webp', // legacy nested layout
            'categories/catalog_covers/a-b_c.png',
            'categories/x.jpg',
            'suppliers/logos/x.jpg',
            'suppliers/catalog_covers/x.jpg',
        ];
        foreach ($allowed as $path) {
            $this->assertTrue(CatalogImagePath::isAllowed($path), $path);
        }

        $rejected = [
            '', 'img1.jpg', 'unknown/x.jpg', 'product_images', 'product_images/',
            '../product_images/x.jpg', 'product_images/../../.env', 'product_images/./x.jpg', 'product_images//x.jpg',
            '/etc/passwd', '/product_images/x.jpg', 'C:/Windows/win.ini', 'C:\\x.jpg', 'product_images\\x.jpg',
            'https://via.placeholder.com/640x480.png', 'product_images/x.jpg?x=1', "product_images/x\0.jpg",
            'product_images/.hidden', 'product_images/a..jpg', 'product_images/ x.jpg', 'product_images/صورة.jpg',
            'product_images/'.str_repeat('a', 1100).'.jpg',
        ];
        foreach ($rejected as $path) {
            $this->assertFalse(CatalogImagePath::isAllowed($path), json_encode($path));
        }
    }

    public function test_resolve_returns_the_real_path_inside_the_disk_or_null_and_rejects_escapes(): void
    {
        $path = $this->file('product_images');
        $this->assertSame(realpath(Storage::disk('public')->path($path)), CatalogImagePath::resolve($path));
        $this->assertNull(CatalogImagePath::resolve('product_images/missing.jpg'));
        File::ensureDirectoryExists(Storage::disk('public')->path('product_images/sub'));
        $this->assertNull(CatalogImagePath::resolve('product_images/sub'), 'a directory is not an image');

        foreach (['../x.jpg', 'product_images/../../x.jpg', '/etc/passwd', 'product_images'] as $unsafe) {
            try {
                CatalogImagePath::resolve($unsafe);
                $this->fail("{$unsafe} must be rejected");
            } catch (UnsafeImagePathException $e) {
                $this->assertSame($unsafe, $e->path);
            }
        }
    }

    public function test_a_link_out_of_the_disk_is_rejected_by_resolve_the_loader_and_the_preparer(): void
    {
        file_put_contents($this->outside.'/secret.jpg', $this->jpeg());
        $this->directoryLink($this->outside, 'product_images/escape');
        $this->assertFileExists(Storage::disk('public')->path('product_images/escape/secret.jpg'), 'the link works');

        try {
            CatalogImagePath::resolve('product_images/escape/secret.jpg');
            $this->fail('a link out of the disk must be rejected');
        } catch (UnsafeImagePathException) {
        }

        $preparer = new CatalogImagePreparer(new CatalogImageCache);
        try {
            $preparer->prepare(new ImageRef('product_images/escape/secret.jpg', true, filesize($this->outside.'/secret.jpg'), filemtime($this->outside.'/secret.jpg')), ImageRole::GridCard);
            $this->fail('expected invalid_path');
        } catch (ImagePreparationException $e) {
            $this->assertSame(ImagePreparationException::INVALID_PATH, $e->reason);
        }

        $supplier = Supplier::factory()->create(['logo' => 'product_images/escape/secret.jpg', 'catalog_cover' => $this->file('suppliers/catalog_covers')]);
        $parent = Category::factory()->create(['image' => $this->file('categories'), 'catalog_cover' => $this->file('categories/catalog_covers')]);
        foreach (range(1, 8) as $i) {
            $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id]);
            ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => true]);
        }
        $result = app(CatalogReadiness::class)->evaluate($supplier->id, CarbonImmutable::parse('2026-10-19 12:00:00'));
        $this->assertSame([CatalogReadinessResult::INVALID_IMAGE_PATHS], $result->reasons);
        $this->assertSame([['context' => 'supplier.logo', 'path' => 'product_images/escape/secret.jpg']], $result->invalidPaths);
    }

    public function test_a_link_staying_inside_the_disk_is_allowed(): void
    {
        $target = $this->file('categories');
        $this->directoryLink(Storage::disk('public')->path('categories'), 'product_images/alias');

        $this->assertSame(realpath(Storage::disk('public')->path($target)), CatalogImagePath::resolve('product_images/alias/'.basename($target)));
    }

    public function test_readiness_reports_invalid_paths_separately_and_accepts_legacy_nested_paths(): void
    {
        $supplier = Supplier::factory()->create([
            'logo' => 'https://via.placeholder.com/640x480.png',
            'catalog_cover' => $this->file('suppliers/catalog_covers'),
        ]);
        $parent = Category::factory()->create(['image' => $this->file('categories'), 'catalog_cover' => $this->file('categories/catalog_covers')]);
        $products = [];
        foreach (range(1, 8) as $i) {
            $products[] = $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id]);
            $path = $i === 1 ? "products/{$product->id}/".Str::random(40).'.jpg' : $this->file('product_images');
            if ($i === 1) {
                Storage::disk('public')->put($path, $this->jpeg());
            }
            ProductImage::create(['product_id' => $product->id, 'path' => match ($i) {
                2 => 'product_images/../../../.env',
                3 => 'img1.jpg', // legacy root-level path (safe characters, outside the upload directories)
                default => $path,
            }, 'is_primary' => true]);
        }
        Storage::disk('public')->put('img1.jpg', $this->jpeg()); // rejected even though the file exists

        $result = app(CatalogReadiness::class)->evaluate($supplier->id, CarbonImmutable::parse('2026-10-19 12:00:00'));

        $this->assertSame([CatalogReadinessResult::INVALID_IMAGE_PATHS], $result->reasons);
        $this->assertEqualsCanonicalizing([
            ['context' => 'supplier.logo', 'path' => 'https://via.placeholder.com/640x480.png'],
            ['context' => "product.{$products[1]->id}.image.1", 'path' => 'product_images/../../../.env'],
            ['context' => "product.{$products[2]->id}.image.1", 'path' => 'img1.jpg'],
        ], $result->invalidPaths);
        $this->assertSame([], $result->missingFiles, 'invalid paths are not reported as missing files');

        $legacy = $result->snapshot->images()["product.{$products[0]->id}.image.1"];
        $this->assertTrue($legacy->exists && $legacy->pathIsValid, 'legacy products/{id}/ path is accepted');
        $this->assertNotNull($legacy->ctime);
        $this->assertNotNull($legacy->inode);
    }

    public function test_a_real_image_in_a_valid_but_unapproved_directory_is_rejected_everywhere(): void
    {
        foreach (['uploads/photo.jpg', 'photo.jpg', 'product_images_old/photo.jpg'] as $path) {
            Storage::disk('public')->put($path, $this->jpeg());
            $absolute = Storage::disk('public')->path($path);
            $this->assertTrue(CatalogImagePath::isSafe($path), "{$path} is syntactically valid");
            $this->assertFalse(CatalogImagePath::isAllowed($path), "{$path} is outside the upload directories");

            try {
                CatalogImagePath::resolve($path);
                $this->fail("{$path}: resolve() must reject it");
            } catch (UnsafeImagePathException $e) {
                $this->assertSame($path, $e->path);
            }

            // A hand-built reference (pathIsValid defaults to true) is still refused by the preparer.
            try {
                (new CatalogImagePreparer(new CatalogImageCache))->prepare(new ImageRef($path, true, filesize($absolute), filemtime($absolute)), ImageRole::GridCard);
                $this->fail("{$path}: the preparer must reject it");
            } catch (ImagePreparationException $e) {
                $this->assertSame(ImagePreparationException::INVALID_PATH, $e->reason, $path);
            }
        }
        $this->assertSame([], glob(Storage::disk('local')->path('catalog-cache/images').'/*/*'), 'nothing was decoded or cached');
    }

    public function test_the_preparer_never_reads_an_invalid_or_escaping_path(): void
    {
        $preparer = new CatalogImagePreparer(new CatalogImageCache);
        $reason = function (ImageRef $ref) use ($preparer): string {
            try {
                $preparer->prepare($ref, ImageRole::GridCard);
                $this->fail('expected a failure');
            } catch (ImagePreparationException $e) {
                return $e->reason;
            }
        };

        $this->assertSame(ImagePreparationException::INVALID_PATH, $reason(new ImageRef('../../.env', true, 10, 10)));
        $this->assertSame(ImagePreparationException::INVALID_PATH, $reason(new ImageRef('product_images/x.jpg', false, null, null, pathIsValid: false)));
        $this->assertSame(ImagePreparationException::MISSING, $reason(new ImageRef('product_images/none.jpg', true, 10, 10)));
    }
}
