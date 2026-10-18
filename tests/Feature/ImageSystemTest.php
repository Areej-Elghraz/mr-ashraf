<?php

namespace Tests\Feature;

use App\Models\About;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use App\Services\SupplierService;
use App\Support\ImagePolicy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class ImageSystemTest extends TestCase
{
    use RefreshDatabase;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>';

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function send(string $method, string $uri, array $data = []): TestResponse
    {
        // Multipart form request (Laravel extracts UploadedFile values into real files).
        return $this->withHeaders($this->headers)->{strtolower($method)}($uri, $data);
    }

    private function productPayload(array $images): array
    {
        return [
            'name' => 'Sofa',
            'price' => 100,
            'supplier_id' => Supplier::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'images' => $images,
        ];
    }

    /**
     * A REAL uploaded file with SVG content (not the Testing\File fake, whose MIME comes from
     * the NAME): the content-based detection used in production decides.
     */
    private function svg(string $name = 'a.svg', string $content = self::SVG): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function png(string $name = 'a.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name);
    }

    private function productWithImages(int $count): Product
    {
        $images = [];
        for ($i = 0; $i < $count; $i++) {
            $images[] = ['file' => UploadedFile::fake()->image("p{$i}.jpg"), 'is_primary' => $i === 0];
        }

        return app(ProductService::class)->createProduct([
            'name' => 'P', 'price' => 10,
            'supplier_id' => Supplier::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'images' => $images,
        ]);
    }

    // ------------------------------------------------------------------ Canonical policy

    public function test_canonical_policy_is_configured(): void
    {
        $this->assertSame(['jpeg', 'jpg', 'png', 'gif', 'webp'], ImagePolicy::formats());
        $this->assertSame(2048, ImagePolicy::maxKilobytes());
        $this->assertSame(7, ImagePolicy::maxProductImages());
    }

    public function test_every_allowed_format_is_accepted_and_bytes_are_preserved(): void
    {
        $files = [
            UploadedFile::fake()->image('a.jpeg'),
            UploadedFile::fake()->image('b.jpg'),
            UploadedFile::fake()->image('c.png'),
            UploadedFile::fake()->image('d.gif'),
        ];

        $originals = array_map(fn (UploadedFile $f) => file_get_contents($f->getPathname()), $files);

        $response = $this->send('POST', '/api/v1/admin/products', $this->productPayload(array_map(
            fn (UploadedFile $f, int $i) => ['file' => $f, 'is_primary' => $i === 0 ? '1' : '0'],
            $files,
            array_keys($files)
        )))->assertCreated();

        $paths = ProductImage::query()->orderBy('id')->pluck('path')->all();
        $this->assertCount(4, $paths);

        foreach ($paths as $i => $path) {
            $this->assertStringStartsWith('product_images/', $path);
            // Original bytes: no compression / resizing / re-encoding / conversion.
            $this->assertSame($originals[$i], Storage::disk('public')->get($path));
        }

        foreach ($response->json('data.images') as $image) {
            $this->assertStringContainsString('/storage/product_images/', $image['url']);
        }
    }

    public function test_webp_and_png_are_stored_as_is(): void
    {
        $webp = UploadedFile::fake()->image('w.webp');
        $png = $this->png();
        $bytes = [file_get_contents($png->getPathname()), file_get_contents($webp->getPathname())];

        $this->send('POST', '/api/v1/admin/products', $this->productPayload([
            ['file' => $png, 'is_primary' => 1],
            ['file' => $webp, 'is_primary' => 0],
        ]))->assertCreated();

        [$pngPath, $webpPath] = ProductImage::query()->orderBy('id')->pluck('path')->all();

        $this->assertStringEndsWith('.png', $pngPath);
        $this->assertStringEndsWith('.webp', $webpPath);
        $this->assertSame($bytes, [Storage::disk('public')->get($pngPath), Storage::disk('public')->get($webpPath)]);
    }

    public function test_real_content_detection_accepts_gif_and_webp(): void
    {
        $product = $this->productWithImages(1);

        $real = function (string $name, callable $write): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'img');
            $write($path);

            return new UploadedFile($path, $name, null, null, true);
        };

        $files = [
            $real('anim.gif', fn ($p) => imagegif(imagecreatetruecolor(4, 4), $p)),
            $real('photo.webp', fn ($p) => imagewebp(imagecreatetruecolor(4, 4), $p)),
        ];

        foreach ($files as $file) {
            $this->send('POST', "/api/v1/admin/products/{$product->id}/images", ['image' => $file])->assertCreated();
        }

        $extensions = $product->images()->where('is_primary', false)->orderBy('id')->pluck('path')
            ->map(fn ($path) => pathinfo($path, PATHINFO_EXTENSION))->all();
        $this->assertSame(['gif', 'webp'], $extensions);
    }

    public function test_invalid_files_are_rejected(): void
    {
        $product = $this->productWithImages(1);

        $bmp = tempnam(sys_get_temp_dir(), 'bmp');
        imagebmp(imagecreatetruecolor(4, 4), $bmp);

        // Real UploadedFile (not the Testing\File fake, whose MIME comes from the NAME) so the
        // content-based finfo detection used in production is exercised.
        $real = function (string $name, string $content): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'img');
            file_put_contents($path, $content);

            return new UploadedFile($path, $name, null, null, true);
        };

        $invalid = [
            'real bmp' => new UploadedFile($bmp, 'a.bmp', null, null, true),
            'bmp renamed to png' => new UploadedFile($bmp, 'a.png', null, null, true),
            'text renamed to jpg' => $real('a.jpg', 'just some text'),
            'php renamed to gif' => $real('a.gif', '<?php echo 1;'),
            'php' => $real('a.php', '<?php echo 1;'),
            'html renamed to svg' => $real('a.svg', '<html><script>alert(1)</script></html>'),
        ];

        foreach ($invalid as $label => $file) {
            $response = $this->send('POST', "/api/v1/admin/products/{$product->id}/images", ['image' => $file]);
            $this->assertSame(422, $response->status(), "{$label} was not rejected");
            $response->assertJsonValidationErrors(['image']);
        }

        $this->assertSame(1, $product->images()->count());
    }

    public function test_two_megabyte_boundary(): void
    {
        $product = $this->productWithImages(1);

        $this->send('POST', "/api/v1/admin/products/{$product->id}/images", [
            'image' => UploadedFile::fake()->image('within.jpg')->size(1500),
        ])->assertCreated();

        $this->send('POST', "/api/v1/admin/products/{$product->id}/images", [
            'image' => UploadedFile::fake()->image('max.jpg')->size(2048),
        ])->assertCreated();

        $over = $this->send('POST', "/api/v1/admin/products/{$product->id}/images", [
            'image' => UploadedFile::fake()->image('over.jpg')->size(2049),
        ])->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
            ->assertJsonValidationErrors(['image']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $over->json('errors.image.0'));
        $this->assertStringContainsString('2048', $over->json('errors.image.0'));

        $this->assertSame(3, $product->images()->count());
    }

    public function test_two_megabyte_limit_applies_to_product_store_and_other_image_inputs(): void
    {
        $this->send('POST', '/api/v1/admin/products', $this->productPayload([
            ['file' => UploadedFile::fake()->image('ok.jpg')->size(2048), 'is_primary' => '1'],
            ['file' => UploadedFile::fake()->image('big.jpg')->size(2049), 'is_primary' => '0'],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['images.1.file']);

        $this->send('POST', '/api/v1/admin/categories', [
            'name' => 'Big image',
            'image' => UploadedFile::fake()->image('big.jpg')->size(2049),
        ])->assertUnprocessable()->assertJsonValidationErrors(['image']);

        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    // ------------------------------------------------------------------ Product Store contract

    public function test_store_marks_the_flagged_image_as_primary(): void
    {
        $this->send('POST', '/api/v1/admin/products', $this->productPayload([
            ['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => '0'],
            ['file' => UploadedFile::fake()->image('b.jpg'), 'is_primary' => '1'],
            ['file' => UploadedFile::fake()->image('c.jpg'), 'is_primary' => '0'],
        ]))->assertCreated();

        $this->assertSame([false, true, false], ProductImage::query()->orderBy('id')->pluck('is_primary')->map(fn ($v) => (bool) $v)->all());
    }

    public function test_store_rejects_invalid_primary_contracts(): void
    {
        $cases = [
            'no primary' => [
                ['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => 0],
                ['file' => UploadedFile::fake()->image('b.jpg'), 'is_primary' => 0],
            ],
            'two primaries' => [
                ['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => 1],
                ['file' => UploadedFile::fake()->image('b.jpg'), 'is_primary' => 1],
            ],
            'missing is_primary' => [
                ['file' => UploadedFile::fake()->image('a.jpg')],
            ],
            'unknown key' => [
                ['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => 1, 'order' => 1],
            ],
            'missing file' => [
                ['is_primary' => 1],
            ],
        ];

        foreach ($cases as $label => $images) {
            $response = $this->send('POST', '/api/v1/admin/products', $this->productPayload($images));
            $response->assertUnprocessable();
            $this->assertNotEmpty($response->json('errors'), $label);
        }

        // Empty and more than 7.
        $this->send('POST', '/api/v1/admin/products', $this->productPayload([]))->assertUnprocessable()->assertJsonValidationErrors(['images']);

        $eight = array_map(fn ($i) => ['file' => UploadedFile::fake()->image("{$i}.jpg"), 'is_primary' => $i === 0 ? 1 : 0], range(0, 7));
        $this->send('POST', '/api/v1/admin/products', $this->productPayload($eight))
            ->assertUnprocessable()
            ->assertJsonPath('errors.images.0', 'لا يمكن رفع أكثر من 7 صور للمنتج.');

        $this->assertSame(0, Product::withTrashed()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_service_rejects_invalid_primary_defensively(): void
    {
        $this->expectException(ValidationException::class);

        app(ProductService::class)->createProduct([
            'name' => 'P', 'price' => 1,
            'supplier_id' => Supplier::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'images' => [
                ['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => true],
                ['file' => UploadedFile::fake()->image('b.jpg'), 'is_primary' => true],
            ],
        ]);
    }

    // ------------------------------------------------------------------ Product image mutations

    public function test_add_is_capped_at_seven_and_never_changes_the_primary(): void
    {
        $product = $this->productWithImages(6);
        $primaryId = $product->images()->where('is_primary', true)->value('id');

        // Image #7 succeeds.
        $this->send('POST', "/api/v1/admin/products/{$product->id}/images", ['image' => $this->png()])
            ->assertCreated()
            ->assertJsonCount(7, 'data.images');

        // Image #8 is rejected with the Arabic domain message; no file is kept.
        $this->send('POST', "/api/v1/admin/products/{$product->id}/images", ['image' => UploadedFile::fake()->image('x.jpg')])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
            ->assertJsonPath('errors.image.0', 'المنتج يحتوي بالفعل على الحد الأقصى من الصور وهو 7.');

        $this->assertSame(7, $product->images()->count());
        $this->assertSame([$primaryId], $product->images()->where('is_primary', true)->pluck('id')->all());
        $this->assertCount(7, Storage::disk('public')->allFiles('product_images'));
    }

    public function test_delete_guards_last_and_primary_image_and_removes_file_after_commit(): void
    {
        $single = $this->productWithImages(1);
        $only = $single->images()->first();

        $this->send('DELETE', "/api/v1/admin/products/{$single->id}/images/{$only->id}")
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        Storage::disk('public')->assertExists($only->path);

        $product = $this->productWithImages(2);
        $primary = $product->images()->where('is_primary', true)->first();
        $secondary = $product->images()->where('is_primary', false)->first();

        $this->send('DELETE', "/api/v1/admin/products/{$product->id}/images/{$primary->id}")
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);

        $this->send('DELETE', "/api/v1/admin/products/{$product->id}/images/{$secondary->id}")
            ->assertOk()->assertJsonCount(1, 'data.images');

        Storage::disk('public')->assertMissing($secondary->path);
        Storage::disk('public')->assertExists($primary->path);
    }

    public function test_set_primary_keeps_exactly_one_primary(): void
    {
        $product = $this->productWithImages(3);
        $target = $product->images()->where('is_primary', false)->first();

        $this->send('PATCH', "/api/v1/admin/products/{$product->id}/images/{$target->id}/set-primary")->assertOk();

        $this->assertSame([$target->id], $product->images()->where('is_primary', true)->pluck('id')->all());

        $this->send('PATCH', "/api/v1/admin/products/{$product->id}/images/{$target->id}/set-primary")
            ->assertOk()->assertJsonPath('message', 'الصورة هي الصورة الرئيسية بالفعل.');
    }

    public function test_replace_primary_uses_canonical_directory_and_deletes_old_file(): void
    {
        $product = $this->productWithImages(2);
        $primary = $product->images()->where('is_primary', true)->first();
        $oldPath = $primary->path;

        $response = $this->send('POST', "/api/v1/admin/products/{$product->id}/images/change-primary", ['image' => $this->png()])
            ->assertOk();

        $primary->refresh();
        $this->assertTrue($primary->is_primary);
        $this->assertStringStartsWith('product_images/', $primary->path);
        $this->assertStringEndsWith('.png', $primary->path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($primary->path);
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());
        $this->assertContains(url('storage/'.$primary->path), collect($response->json('data.images'))->pluck('url')->all());
    }

    public function test_replace_primary_db_failure_keeps_old_file_and_cleans_new_file(): void
    {
        $product = $this->productWithImages(1);
        $primary = $product->images()->first();
        $oldPath = $primary->path;

        ProductImage::updating(fn () => throw new RuntimeException('db failure'));

        try {
            app(ProductService::class)->replacePrimaryImage($product, $primary, UploadedFile::fake()->image('new.jpg'));
            $this->fail('Expected failure');
        } catch (RuntimeException) {
        }

        $this->assertSame($oldPath, $primary->fresh()->path);
        $this->assertSame([$oldPath], Storage::disk('public')->allFiles('product_images'));
    }

    public function test_failed_file_write_creates_no_row(): void
    {
        $product = $this->productWithImages(1);

        $failing = new class(UploadedFile::fake()->image('f.jpg')->getPathname(), 'f.jpg', 'image/jpeg', null, true) extends UploadedFile
        {
            public function store($path = '', $options = [])
            {
                return false;
            }
        };

        try {
            app(ProductService::class)->addImage($product, $failing);
            $this->fail('Expected failure');
        } catch (RuntimeException $e) {
            $this->assertSame('تعذر حفظ ملف الصورة.', $e->getMessage());
        }

        $this->assertSame(1, $product->images()->count());
    }

    // ------------------------------------------------------------------ Category

    public function test_category_parent_requires_image_child_does_not(): void
    {
        $this->send('POST', '/api/v1/admin/categories', ['name' => 'Parent'])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);

        $parentId = $this->send('POST', '/api/v1/admin/categories', ['name' => 'Parent', 'image' => $this->png(), 'catalog_cover' => $this->png('catalog.png')])
            ->assertCreated()
            ->json('data.id');

        $this->send('POST', '/api/v1/admin/categories', ['name' => 'Child', 'parent_id' => $parentId])
            ->assertCreated()
            ->assertJsonPath('data.image_url', null);
    }

    public function test_child_to_parent_conversion_requires_an_image(): void
    {
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $child = Category::factory()->create(['parent_id' => $parent->id, 'image' => null]);

        $this->send('PATCH', "/api/v1/admin/categories/{$child->id}", ['parent_id' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->assertSame($parent->id, $child->fresh()->parent_id);

        $this->send('PATCH', "/api/v1/admin/categories/{$child->id}", ['parent_id' => '', 'image' => UploadedFile::fake()->image('c.png'), 'catalog_cover' => UploadedFile::fake()->image('cc.png')])
            ->assertOk();

        $child->refresh();
        $this->assertNull($child->parent_id);
        $this->assertStringStartsWith('categories/', $child->image);

        // Child that already has an image converts without a new one.
        $withImage = Category::factory()->create(['parent_id' => $parent->id, 'image' => 'categories/c2.jpg', 'catalog_cover' => 'categories/catalog_covers/c2.jpg']);
        $this->send('PATCH', "/api/v1/admin/categories/{$withImage->id}", ['parent_id' => ''])->assertOk();
        $this->assertSame('categories/c2.jpg', $withImage->fresh()->image);
    }

    public function test_category_update_preserves_or_safely_replaces_image(): void
    {
        Storage::disk('public')->put('categories/old.jpg', 'old');
        $category = Category::factory()->create(['image' => 'categories/old.jpg']);

        $this->send('PATCH', "/api/v1/admin/categories/{$category->id}", ['name' => 'Renamed'])->assertOk();
        $this->assertSame('categories/old.jpg', $category->fresh()->image);
        Storage::disk('public')->assertExists('categories/old.jpg');

        $this->send('PATCH', "/api/v1/admin/categories/{$category->id}", ['image' => UploadedFile::fake()->image('n.gif')])
            ->assertOk()
            ->assertJsonPath('data.image_url', url('storage/'.$category->fresh()->image));

        Storage::disk('public')->assertMissing('categories/old.jpg');
        Storage::disk('public')->assertExists($category->fresh()->image);
    }

    // ------------------------------------------------------------------ Supplier

    public function test_supplier_requires_logo_and_cover_on_create(): void
    {
        $this->send('POST', '/api/v1/admin/suppliers', [
            'name' => 'S', 'manager' => 'M', 'phone' => '1', 'whatsapp' => '2',
        ])->assertUnprocessable()->assertJsonValidationErrors(['logo', 'cover']);

        $response = $this->send('POST', '/api/v1/admin/suppliers', [
            'name' => 'S', 'manager' => 'M', 'description' => 'D', 'phone' => '1', 'whatsapp' => '2',
            'logo' => $this->png('logo.png'), 'cover' => UploadedFile::fake()->image('cover.webp'),
            'catalog_cover' => UploadedFile::fake()->image('catalog.webp'),
        ])->assertCreated();

        $supplier = Supplier::query()->findOrFail($response->json('data.id'));
        $this->assertStringStartsWith('suppliers/logos/', $supplier->logo);
        $this->assertStringStartsWith('suppliers/covers/', $supplier->cover);
        $response->assertJsonPath('data.logo', asset('storage/'.$supplier->logo));
    }

    public function test_supplier_update_replaces_only_supplied_files(): void
    {
        Storage::disk('public')->put('suppliers/logos/old.jpg', 'l');
        Storage::disk('public')->put('suppliers/covers/old.jpg', 'c');
        $supplier = Supplier::factory()->create(['logo' => 'suppliers/logos/old.jpg', 'cover' => 'suppliers/covers/old.jpg']);

        $this->send('PATCH', "/api/v1/admin/suppliers/{$supplier->id}", ['logo' => UploadedFile::fake()->image('n.png')])->assertOk();

        $supplier->refresh();
        $this->assertStringStartsWith('suppliers/logos/', $supplier->logo);
        $this->assertNotSame('suppliers/logos/old.jpg', $supplier->logo);
        Storage::disk('public')->assertMissing('suppliers/logos/old.jpg');
        $this->assertSame('suppliers/covers/old.jpg', $supplier->cover);
        Storage::disk('public')->assertExists('suppliers/covers/old.jpg');
    }

    public function test_supplier_soft_delete_keeps_files_and_force_delete_removes_them(): void
    {
        Storage::disk('public')->put('suppliers/logos/k.jpg', 'l');
        Storage::disk('public')->put('suppliers/covers/k.jpg', 'c');
        $supplier = Supplier::factory()->create(['logo' => 'suppliers/logos/k.jpg', 'cover' => 'suppliers/covers/k.jpg']);
        $service = app(SupplierService::class);

        $service->softDeleteSupplier($supplier);
        Storage::disk('public')->assertExists(['suppliers/logos/k.jpg', 'suppliers/covers/k.jpg']);

        $service->forceDeleteSupplier(Supplier::withTrashed()->findOrFail($supplier->id));
        Storage::disk('public')->assertMissing(['suppliers/logos/k.jpg', 'suppliers/covers/k.jpg']);
    }

    // ------------------------------------------------------------------ About

    public function test_about_requires_an_image_when_none_exists(): void
    {
        $this->send('PATCH', '/api/v1/admin/platform/about', ['name' => 'Ashraf'])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);

        $this->send('PATCH', '/api/v1/admin/platform/about', ['name' => 'Ashraf', 'image' => $this->png()])
            ->assertOk();

        $image = About::query()->value('image');
        $this->assertStringStartsWith('about/', $image);

        // Omitted image preserves the current one.
        $this->send('PATCH', '/api/v1/admin/platform/about', ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.image', url('storage/'.$image));
        $this->assertSame($image, About::query()->value('image'));
        Storage::disk('public')->assertExists($image);
    }

    public function test_about_replacement_deletes_old_file_only_after_success(): void
    {
        Storage::disk('public')->put('about/old.jpg', 'old');
        About::create(['image' => 'about/old.jpg']);

        $this->send('PATCH', '/api/v1/admin/platform/about', ['image' => UploadedFile::fake()->image('new.png')])->assertOk();

        $new = About::query()->value('image');
        $this->assertNotSame('about/old.jpg', $new);
        Storage::disk('public')->assertMissing('about/old.jpg');
        Storage::disk('public')->assertExists($new);
    }

    public function test_about_db_failure_keeps_old_value_and_file(): void
    {
        Storage::disk('public')->put('about/old.jpg', 'old');
        About::create(['image' => 'about/old.jpg']);

        About::updating(fn () => throw new RuntimeException('db failure'));

        $this->send('PATCH', '/api/v1/admin/platform/about', ['image' => UploadedFile::fake()->image('new.png')])
            ->assertStatus(500);

        $this->assertSame('about/old.jpg', About::query()->value('image'));
        $this->assertSame(['about/old.jpg'], Storage::disk('public')->allFiles('about'));
    }

    public function test_admin_about_get_performs_no_database_write_when_unconfigured(): void
    {
        $writes = [];
        \DB::listen(function ($query) use (&$writes) {
            if (! str_starts_with(strtolower(ltrim($query->sql)), 'select')) {
                $writes[] = $query->sql;
            }
        });

        $this->withHeaders($this->headers)->getJson('/api/v1/admin/platform/about')
            ->assertOk()
            ->assertJsonPath('data', ['name' => null, 'bio' => null, 'image' => null, 'experience_start_year' => null]);

        $this->getJson('/api/v1/public/platform/about')->assertOk()->assertJsonPath('data.image', null);

        $this->assertSame(0, About::query()->count());
        $this->assertSame([], array_values(array_filter($writes, fn ($sql) => ! str_contains($sql, 'personal_access_tokens'))));

        // The first successful PATCH must leave About with an image.
        $this->send('PATCH', '/api/v1/admin/platform/about', ['name' => 'Ashraf'])->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->assertSame(0, About::query()->whereNotNull('image')->count());
    }

    // ------------------------------------------------------------------ Real client contract: POST + _method=PATCH multipart

    /**
     * What React/Flutter send: a POST multipart/form-data body with _method=PATCH
     * (PHP does not parse multipart bodies for real PATCH/PUT requests).
     */
    private function multipartPatch(string $uri, array $fields, array $files): TestResponse
    {
        return $this->call(
            'POST',
            $uri,
            ['_method' => 'PATCH'] + $fields,
            [],
            $files,
            $this->transformHeadersToServerVars($this->headers + ['Content-Type' => 'multipart/form-data; boundary=----mr'])
        );
    }

    /** A real uploaded file (content-sniffed like production), not the name-based Testing\File fake. */
    private function realUpload(string $name, callable $write): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        $write($path);

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_multipart_method_override_replaces_category_image(): void
    {
        Storage::disk('public')->put('categories/old.jpg', 'old');
        $category = Category::factory()->create(['image' => 'categories/old.jpg']);

        // Without the override there is no POST update route: _method=PATCH is what routes it.
        $this->withHeaders($this->headers)->post("/api/v1/admin/categories/{$category->id}", ['name' => 'X'])->assertStatus(405);

        $this->multipartPatch("/api/v1/admin/categories/{$category->id}", ['name' => 'Living'], [
            'image' => $this->realUpload('new.png', fn ($p) => imagepng(imagecreatetruecolor(4, 4), $p)),
        ])->assertOk()->assertJsonPath('data.name', 'Living');

        $category->refresh();
        $this->assertStringStartsWith('categories/', $category->image);
        $this->assertStringEndsWith('.png', $category->image);
        Storage::disk('public')->assertExists($category->image);
        Storage::disk('public')->assertMissing('categories/old.jpg');
    }

    public function test_multipart_method_override_replaces_supplier_logo_and_cover(): void
    {
        Storage::disk('public')->put('suppliers/logos/old.jpg', 'l');
        Storage::disk('public')->put('suppliers/covers/old.jpg', 'c');
        $supplier = Supplier::factory()->create(['logo' => 'suppliers/logos/old.jpg', 'cover' => 'suppliers/covers/old.jpg']);

        $this->multipartPatch("/api/v1/admin/suppliers/{$supplier->id}", ['name' => 'Showroom'], [
            'logo' => $this->realUpload('logo.png', fn ($p) => imagepng(imagecreatetruecolor(4, 4), $p)),
            'cover' => $this->realUpload('cover.webp', fn ($p) => imagewebp(imagecreatetruecolor(4, 4), $p)),
        ])->assertOk()->assertJsonPath('data.name', 'Showroom');

        $supplier->refresh();
        $this->assertStringStartsWith('suppliers/logos/', $supplier->logo);
        $this->assertStringEndsWith('.png', $supplier->logo);
        $this->assertStringStartsWith('suppliers/covers/', $supplier->cover);
        $this->assertStringEndsWith('.webp', $supplier->cover);
        Storage::disk('public')->assertExists([$supplier->logo, $supplier->cover]);
        Storage::disk('public')->assertMissing(['suppliers/logos/old.jpg', 'suppliers/covers/old.jpg']);
    }

    public function test_multipart_method_override_replaces_about_image(): void
    {
        Storage::disk('public')->put('about/old.jpg', 'old');
        About::create(['image' => 'about/old.jpg']);

        $this->multipartPatch('/api/v1/admin/platform/about', ['name' => 'Ashraf'], [
            'image' => $this->realUpload('me.gif', fn ($p) => imagegif(imagecreatetruecolor(4, 4), $p)),
        ])->assertOk()->assertJsonPath('data.name', 'Ashraf');

        $image = About::query()->value('image');
        $this->assertStringStartsWith('about/', $image);
        $this->assertStringEndsWith('.gif', $image);
        Storage::disk('public')->assertExists($image);
        Storage::disk('public')->assertMissing('about/old.jpg');
    }

    // ------------------------------------------------------------------ Orphan cleanup

    public function test_orphan_cleanup_covers_all_image_directories_recursively(): void
    {
        $disk = Storage::disk('public');
        $old = Carbon::now()->subHours(25)->timestamp;

        $orphans = ['product_images/o.jpg', 'about/o.jpg', 'suppliers/logos/o.jpg', 'products/5/o.jpg'];
        $referenced = ['product_images/r.jpg', 'about/r.jpg'];

        foreach (array_merge($orphans, $referenced) as $path) {
            $disk->put($path, 'x');
            touch($disk->path($path), $old);
        }

        $product = Product::factory()->create();
        ProductImage::query()->create(['product_id' => $product->id, 'path' => 'product_images/r.jpg', 'is_primary' => true]);
        About::create(['image' => 'about/r.jpg']);

        Artisan::call('files:clean-orphans');

        $disk->assertMissing($orphans);
        $disk->assertExists($referenced);
    }

    // ------------------------------------------------------------------ SVG (not accepted)

    private const SVG_BODY = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>';

    /**
     * Every standard image input rejects an SVG with the standard 422 and changes nothing
     * (no row, no stored file).
     */
    public function test_svg_is_rejected_on_every_image_endpoint(): void
    {
        $product = $this->productWithImages(1);
        $category = Category::factory()->create(['image' => 'categories/existing.jpg']);
        $supplier = Supplier::factory()->create(['logo' => 'suppliers/logos/l.jpg', 'cover' => 'suppliers/covers/c.jpg']);
        // Built first: productPayload() creates its Supplier and Category through factories.
        $productStore = $this->productPayload([['file' => $this->svg(), 'is_primary' => 1]]);
        $filesBefore = Storage::disk('public')->allFiles();
        $counts = fn () => [Product::count(), ProductImage::count(), Category::count(), Supplier::count()];
        $countsBefore = $counts();

        $requests = [
            'product store' => ['POST', '/api/v1/admin/products', fn () => $productStore, 'images.0.file'],
            'product add image' => ['POST', "/api/v1/admin/products/{$product->id}/images", fn () => ['image' => $this->svg()], 'image'],
            'product change primary' => ['POST', "/api/v1/admin/products/{$product->id}/images/change-primary", fn () => ['image' => $this->svg()], 'image'],
            'category store' => ['POST', '/api/v1/admin/categories', fn () => ['name' => 'Parent', 'image' => $this->svg()], 'image'],
            'category update' => ['POST', "/api/v1/admin/categories/{$category->id}", fn () => ['_method' => 'PATCH', 'image' => $this->svg()], 'image'],
            'supplier store logo' => ['POST', '/api/v1/admin/suppliers', fn () => ['name' => 'S', 'manager' => 'M', 'description' => 'D', 'phone' => '1', 'whatsapp' => '2', 'logo' => $this->svg(), 'cover' => $this->png('c.png')], 'logo'],
            'supplier store cover' => ['POST', '/api/v1/admin/suppliers', fn () => ['name' => 'S', 'manager' => 'M', 'description' => 'D', 'phone' => '1', 'whatsapp' => '2', 'logo' => $this->png('l.png'), 'cover' => $this->svg()], 'cover'],
            'supplier update logo' => ['POST', "/api/v1/admin/suppliers/{$supplier->id}", fn () => ['_method' => 'PATCH', 'logo' => $this->svg()], 'logo'],
            'supplier update cover' => ['POST', "/api/v1/admin/suppliers/{$supplier->id}", fn () => ['_method' => 'PATCH', 'cover' => $this->svg()], 'cover'],
            'about' => ['POST', '/api/v1/admin/platform/about', fn () => ['_method' => 'PATCH', 'name' => 'Ashraf', 'image' => $this->svg()], 'image'],
            'hero' => ['POST', '/api/v1/admin/platform/hero', fn () => ['_method' => 'PATCH', 'title' => 'T', 'description' => 'D', 'image' => $this->svg()], 'image'],
        ];

        foreach ($requests as $label => [$method, $uri, $data, $field]) {
            $response = $this->send($method, $uri, $data());
            $this->assertSame(422, $response->status(), "{$label}: SVG was not rejected");
            $response->assertJsonPath('success', false)->assertJsonValidationErrors([$field]);
            $messages = (array) ($response->json('errors')[$field] ?? []);
            $this->assertNotEmpty(array_filter($messages, fn ($m) => str_contains($m, 'ملفًا من نوع: jpeg, jpg, png, gif, webp.')), $label.': '.json_encode($messages, JSON_UNESCAPED_UNICODE));
        }

        $this->assertSame($countsBefore, $counts());
        $this->assertSame($filesBefore, Storage::disk('public')->allFiles());
        $this->assertSame('categories/existing.jpg', $category->fresh()->image);
        $this->assertSame(['suppliers/logos/l.jpg', 'suppliers/covers/c.jpg'], [$supplier->fresh()->logo, $supplier->fresh()->cover]);
    }

    /**
     * SVG content is rejected whatever the file name or the MIME type the client claims; the
     * real content decides (as in production).
     */
    public function test_svg_with_a_misleading_name_or_mime_type_is_rejected(): void
    {
        $product = $this->productWithImages(1);
        $real = function (string $name, string $content, ?string $clientMime = null): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'svg');
            file_put_contents($path, $content);

            return new UploadedFile($path, $name, $clientMime, null, true);
        };

        $cases = [
            'svg named .png' => $real('logo.png', self::SVG_BODY),
            'svg named .jpg' => $real('logo.jpg', self::SVG_BODY),
            'svg named .jpeg' => $real('logo.jpeg', self::SVG_BODY),
            'svg named .gif' => $real('logo.gif', self::SVG_BODY),
            'svg named .webp' => $real('logo.webp', self::SVG_BODY),
            'svg claiming image/png' => $real('logo.png', self::SVG_BODY, 'image/png'),
            'svg claiming image/jpeg' => $real('logo.jpg', self::SVG_BODY, 'image/jpeg'),
            'xml declaration' => $real('a.png', '<?xml version="1.0" encoding="UTF-8"?>'."\n".self::SVG_BODY),
            'leading whitespace' => $real('a.png', "\n\n   ".self::SVG_BODY),
            'comment before root' => $real('a.png', "<!-- Generator: Sketch -->\n".self::SVG_BODY),
            'utf-8 bom' => $real('a.png', "\xEF\xBB\xBF".self::SVG_BODY),
            'svg doctype' => $real('a.png', '<?xml version="1.0"?>'."\n".'<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">'."\n".self::SVG_BODY),
            'script-carrying svg' => $real('a.jpg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script></svg>'),
            'gzip-compressed svgz' => $real('a.svgz', gzencode(self::SVG_BODY)),
            'svgz named .png' => $real('a.png', gzencode(self::SVG_BODY)),
            'svg with .svg name' => $real('a.svg', self::SVG_BODY),
            'svg uppercase .SVG' => $real('A.SVG', self::SVG_BODY),
        ];

        foreach ($cases as $label => $file) {
            $response = $this->send('POST', "/api/v1/admin/products/{$product->id}/images", ['image' => $file]);
            $this->assertSame(422, $response->status(), "{$label} was not rejected");
            $response->assertJsonValidationErrors(['image']);
        }

        $this->assertSame(1, $product->images()->count());
        $this->assertSame([], array_values(array_filter(Storage::disk('public')->allFiles(), fn ($p) => str_ends_with(strtolower($p), '.svg'))));
    }

    /**
     * A file NAMED .svg is judged by its content: non-images are rejected; a genuine raster
     * image is accepted and stored with the extension of its real type (never .svg).
     */
    public function test_files_named_svg_are_judged_by_their_content(): void
    {
        $product = $this->productWithImages(1);
        $real = function (string $name, callable $write): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'img');
            $write($path);

            return new UploadedFile($path, $name, 'image/svg+xml', null, true);
        };

        foreach ([
            'text' => $real('a.svg', fn ($p) => file_put_contents($p, 'just some text')),
            'html' => $real('a.svg', fn ($p) => file_put_contents($p, '<html><script>alert(1)</script></html>')),
            'php' => $real('a.svg', fn ($p) => file_put_contents($p, '<?php echo 1;')),
            'xml (non-svg root)' => $real('a.svg', fn ($p) => file_put_contents($p, '<?xml version="1.0"?><note>x</note>')),
        ] as $label => $file) {
            $this->assertSame(422, $this->send('POST', "/api/v1/admin/products/{$product->id}/images", ['image' => $file])->status(), $label);
        }

        $png = $real('photo.svg', fn ($p) => imagepng(imagecreatetruecolor(4, 4), $p));
        $bytes = file_get_contents($png->getPathname());
        $this->send('POST', "/api/v1/admin/products/{$product->id}/images", ['image' => $png])->assertCreated();

        $stored = $product->images()->where('is_primary', false)->sole()->path;
        $this->assertStringEndsWith('.png', $stored);
        $this->assertSame($bytes, Storage::disk('public')->get($stored));
    }

    /**
     * Records that still reference an SVG stored before the change keep working: they are
     * served unchanged, untouched by edits that omit the image, replaceable by a raster
     * image (old file removed after commit) and removable by force delete.
     */
    public function test_existing_svg_references_keep_working_and_can_be_replaced(): void
    {
        $disk = Storage::disk('public');
        $disk->put('categories/legacy.svg', self::SVG_BODY);
        $category = Category::factory()->create(['image' => 'categories/legacy.svg']);

        $this->send('PATCH', "/api/v1/admin/categories/{$category->id}", ['name' => 'Renamed'])->assertOk()
            ->assertJsonPath('data.image_url', url('storage/categories/legacy.svg'));
        $this->assertSame('categories/legacy.svg', $category->fresh()->image);
        $disk->assertExists('categories/legacy.svg');

        $this->send('POST', "/api/v1/admin/categories/{$category->id}", ['_method' => 'PATCH', 'image' => $this->png()])->assertOk();
        $this->assertStringEndsWith('.png', $category->fresh()->image);
        $disk->assertMissing('categories/legacy.svg');

        $disk->put('suppliers/logos/legacy.svg', self::SVG_BODY);
        $supplier = Supplier::factory()->create(['logo' => 'suppliers/logos/legacy.svg', 'cover' => 'suppliers/covers/c.jpg']);
        $disk->put('suppliers/covers/c.jpg', 'c');
        $this->send('DELETE', "/api/v1/admin/suppliers/{$supplier->id}/force", ['confirm' => true])->assertOk();
        $disk->assertMissing(['suppliers/logos/legacy.svg', 'suppliers/covers/c.jpg']);
    }

    /** Kept: protects SVG files stored before SVG uploads were removed. */
    public function test_svg_security_headers_are_configured_in_public_htaccess(): void
    {
        $htaccess = file_get_contents(public_path('.htaccess'));

        $this->assertStringContainsString('<FilesMatch "\.svg$">', $htaccess);
        $this->assertStringContainsString("Header always set Content-Security-Policy \"default-src 'none'; style-src 'unsafe-inline'\"", $htaccess);
        $this->assertStringContainsString('Header always set X-Content-Type-Options "nosniff"', $htaccess);
        $this->assertStringContainsString('AddType image/svg+xml .svg', $htaccess);
    }

    // ------------------------------------------------------------------ 413

    public function test_post_too_large_returns_arabic_413(): void
    {
        $this->call('POST', '/api/v1/admin/products', [], [], [], array_merge(
            $this->transformHeadersToServerVars($this->headers),
            ['CONTENT_LENGTH' => 1024 * 1024 * 1024]
        ))
            ->assertStatus(413)
            ->assertExactJson([
                'success' => false,
                'message' => 'حجم البيانات المرفوعة يتجاوز الحد المسموح به.',
                'errors' => [],
            ]);
    }
}
