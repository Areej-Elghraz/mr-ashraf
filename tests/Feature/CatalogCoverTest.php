<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\LifecycleService;
use App\Services\SupplierService;
use App\Support\Catalog\Html\CatalogAssets;
use App\Support\ImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\RunsOrphanCleanup;
use Tests\TestCase;

/**
 * Supplier catalog cover (`catalog_cover`): optional on Create and Update (none => the default
 * cover asset), replaceable, removable with remove_catalog_cover=1, Admin/Trashed responses
 * only, standard image lifecycle. Categories have no catalog cover: the Parent's `image` is its
 * catalog cover page; a `catalog_cover` sent to the Category endpoints is ignored.
 */
class CatalogCoverTest extends TestCase
{
    use RefreshDatabase;
    use RunsOrphanCleanup;

    private array $headers;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function send(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->withHeaders($this->headers)->{strtolower($method)}($uri, $data);
    }

    private function image(string $name = 'c.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name);
    }

    /**
     * Real UploadedFile (not the Testing\File fake) so content-based detection runs.
     */
    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function svg(): UploadedFile
    {
        return $this->realFile('cover.svg', self::SVG);
    }

    private function supplierPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'معرض', 'manager' => 'أحمد', 'description' => 'وصف',
            'phone' => '0100', 'whatsapp' => '0111',
            'logo' => $this->image('logo.jpg'),
            'cover' => $this->image('cover.jpg'),
            'catalog_cover' => $this->image('catalog.jpg'),
        ], $overrides);
    }

    private function storedFile(string $directory): string
    {
        return $this->image()->store($directory, 'public');
    }

    private function supplier(array $attributes = []): Supplier
    {
        return Supplier::factory()->create(array_merge([
            'logo' => $this->storedFile('suppliers/logos'),
            'cover' => $this->storedFile('suppliers/covers'),
            'catalog_cover' => null,
        ], $attributes));
    }

    private function supplierWithCover(array $attributes = []): Supplier
    {
        return $this->supplier(array_merge(['catalog_cover' => $this->storedFile('suppliers/catalog_covers')], $attributes));
    }

    private function parentCategory(array $attributes = []): Category
    {
        return Category::factory()->create(array_merge([
            'is_visible' => true,
            'image' => $this->storedFile('categories'),
        ], $attributes));
    }

    /**
     * An UploadedFile whose store() fails (ImageStorage then throws).
     */
    private function unwritable(): UploadedFile
    {
        return new class($this->image()->getPathname(), 'f.jpg', 'image/jpeg', null, true) extends UploadedFile
        {
            public function store($path = '', $options = [])
            {
                return false;
            }
        };
    }

    // ---------------------------------------------------------------- Supplier Create

    public function test_supplier_create_without_a_catalog_cover_uses_the_default(): void
    {
        $payload = $this->supplierPayload();
        unset($payload['catalog_cover']);

        $response = $this->send('POST', '/api/v1/admin/suppliers', $payload)
            ->assertCreated()
            ->assertJsonPath('data.catalog_cover', null);

        $this->assertNull(Supplier::findOrFail($response->json('data.id'))->catalog_cover);
        $this->assertSame([], Storage::disk('public')->allFiles('suppliers/catalog_covers'));
    }

    public function test_supplier_create_with_a_catalog_cover_stores_it_and_returns_its_url(): void
    {
        $response = $this->send('POST', '/api/v1/admin/suppliers', $this->supplierPayload())->assertCreated();

        $supplier = Supplier::findOrFail($response->json('data.id'));
        $this->assertStringStartsWith('suppliers/catalog_covers/', $supplier->catalog_cover);
        Storage::disk('public')->assertExists($supplier->catalog_cover);
        $response->assertJsonPath('data.catalog_cover', asset('storage/'.$supplier->catalog_cover));
        // Existing fields keep their meaning.
        $this->assertStringStartsWith('suppliers/covers/', $supplier->cover);
        $response->assertJsonPath('data.cover', asset('storage/'.$supplier->cover));
    }

    public function test_supplier_catalog_cover_uses_the_image_policy(): void
    {
        foreach ([
            'svg' => $this->svg(),
            'over 2 MB' => $this->image('big.jpg')->size(2049),
            'text renamed to jpg' => $this->realFile('a.jpg', 'just some text'),
        ] as $label => $file) {
            $this->assertSame(422, $this->send('POST', '/api/v1/admin/suppliers', $this->supplierPayload(['catalog_cover' => $file]))->status(), $label);
        }

        $this->send('POST', '/api/v1/admin/suppliers', $this->supplierPayload(['catalog_cover' => $this->image('max.webp')->size(2048)]))
            ->assertCreated();

        $supplier = $this->supplier();
        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'catalog_cover' => $this->svg()])
            ->assertUnprocessable()->assertJsonValidationErrors(['catalog_cover']);
        $this->assertNull($supplier->fresh()->catalog_cover);
    }

    public function test_supplier_create_file_write_failure_removes_the_files_already_stored(): void
    {
        try {
            app(SupplierService::class)->createSupplier(
                ['name' => 'S', 'manager' => 'M', 'description' => 'D'],
                $this->image('l.jpg'),
                $this->image('c.jpg'),
                $this->unwritable()
            );
            $this->fail('Expected failure');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Supplier::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_supplier_create_db_failure_removes_the_new_catalog_cover(): void
    {
        Supplier::creating(fn () => throw new RuntimeException('db failure'));

        try {
            app(SupplierService::class)->createSupplier(['name' => 'S', 'manager' => 'M', 'description' => 'D'], $this->image(), $this->image(), $this->image());
            $this->fail('Expected failure');
        } catch (RuntimeException) {
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    // ---------------------------------------------------------------- Supplier Update

    public function test_supplier_update_without_a_new_cover_preserves_it(): void
    {
        $supplier = $this->supplierWithCover();
        $path = $supplier->catalog_cover;

        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'name' => 'اسم جديد'])
            ->assertOk()
            ->assertJsonPath('data.catalog_cover', asset('storage/'.$path));
        // Explicit null / empty values and remove_catalog_cover=0 do not remove it.
        $this->send('PATCH', "/api/v1/admin/suppliers/{$supplier->id}", ['catalog_cover' => null])->assertOk();
        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'catalog_cover' => ''])->assertOk();
        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'remove_catalog_cover' => '0'])->assertOk();

        $this->assertSame($path, $supplier->fresh()->catalog_cover);
        Storage::disk('public')->assertExists($path);
    }

    public function test_supplier_without_a_cover_can_update_other_fields(): void
    {
        $supplier = $this->supplier();

        $this->send('PATCH', "/api/v1/admin/suppliers/{$supplier->id}", ['name' => 'محدث', 'is_verified' => true])
            ->assertOk()
            ->assertJsonPath('data.name', 'محدث')
            ->assertJsonPath('data.catalog_cover', null);

        $this->assertNull($supplier->fresh()->catalog_cover);
    }

    public function test_supplier_multipart_patch_replaces_the_cover_after_commit(): void
    {
        $supplier = $this->supplierWithCover();
        $old = $supplier->catalog_cover;
        $logo = $supplier->logo;
        $cover = $supplier->cover;

        $response = $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'catalog_cover' => $this->image('new.png')])
            ->assertOk();

        $new = $supplier->fresh()->catalog_cover;
        $this->assertNotSame($old, $new);
        $this->assertStringStartsWith('suppliers/catalog_covers/', $new);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($new);
        $response->assertJsonPath('data.catalog_cover', asset('storage/'.$new));
        // Other files untouched.
        $this->assertSame([$logo, $cover], [$supplier->fresh()->logo, $supplier->fresh()->cover]);
        Storage::disk('public')->assertExists([$logo, $cover]);
    }

    public function test_supplier_without_a_cover_can_receive_one(): void
    {
        $supplier = $this->supplier();

        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'catalog_cover' => $this->image()])->assertOk();

        $this->assertStringStartsWith('suppliers/catalog_covers/', $supplier->fresh()->catalog_cover);
    }

    public function test_supplier_update_db_failure_keeps_the_old_cover_and_removes_the_new_one(): void
    {
        $supplier = $this->supplierWithCover();
        $old = $supplier->catalog_cover;

        Supplier::updating(fn () => throw new RuntimeException('db failure'));

        try {
            app(SupplierService::class)->updateSupplier($supplier, ['name' => 'X'], null, null, $this->image('new.jpg'));
            $this->fail('Expected failure');
        } catch (RuntimeException) {
        }

        $this->assertSame($old, Supplier::query()->find($supplier->id)->catalog_cover);
        $this->assertSame([$old], Storage::disk('public')->allFiles('suppliers/catalog_covers'));
    }

    // ---------------------------------------------------------------- Supplier cover removal

    public function test_remove_catalog_cover_returns_to_the_default_and_deletes_the_file_after_commit(): void
    {
        $supplier = $this->supplierWithCover();
        $old = $supplier->catalog_cover;
        $logo = $supplier->logo;

        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'remove_catalog_cover' => '1', 'name' => 'بدون غلاف'])
            ->assertOk()
            ->assertJsonPath('data.catalog_cover', null)
            ->assertJsonPath('data.name', 'بدون غلاف');

        $this->assertNull($supplier->fresh()->catalog_cover);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($logo);
        // The default cover asset is a design file: never touched.
        $this->assertFileExists(app(CatalogAssets::class)->root().'/'.CatalogAssets::DEFAULT_SUPPLIER_COVER);

        // Removing again (no custom cover) is a no-op.
        $this->send('PATCH', "/api/v1/admin/suppliers/{$supplier->id}", ['remove_catalog_cover' => true])->assertOk()->assertJsonPath('data.catalog_cover', null);
    }

    public function test_remove_and_upload_in_the_same_request_is_rejected(): void
    {
        $supplier = $this->supplierWithCover();
        $old = $supplier->catalog_cover;

        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'remove_catalog_cover' => '1', 'catalog_cover' => $this->image('new.jpg')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['catalog_cover'])
            ->assertJsonPath('errors.catalog_cover.0', 'لا يمكن رفع غلاف كتالوج جديد وحذفه في نفس الطلب.');
        $this->send('PATCH', "/api/v1/admin/suppliers/{$supplier->id}", ['remove_catalog_cover' => 'maybe'])
            ->assertUnprocessable()->assertJsonValidationErrors(['remove_catalog_cover']);

        $this->assertSame($old, $supplier->fresh()->catalog_cover);
        $this->assertSame([$old], Storage::disk('public')->allFiles('suppliers/catalog_covers'));
    }

    public function test_remove_db_failure_keeps_the_cover_and_its_file(): void
    {
        $supplier = $this->supplierWithCover();
        $old = $supplier->catalog_cover;

        Supplier::updating(fn () => throw new RuntimeException('db failure'));

        try {
            app(SupplierService::class)->updateSupplier($supplier, ['remove_catalog_cover' => true]);
            $this->fail('Expected failure');
        } catch (RuntimeException) {
        }

        $this->assertSame($old, Supplier::query()->find($supplier->id)->catalog_cover);
        Storage::disk('public')->assertExists($old);
    }

    // ---------------------------------------------------------------- Category: no catalog cover

    public function test_parent_create_needs_only_its_image_and_an_extra_catalog_cover_is_ignored(): void
    {
        $this->assertFalse(Schema::hasColumn('categories', 'catalog_cover'));

        // The Parent image (also its catalog cover page) is still required.
        $this->send('POST', '/api/v1/admin/categories', ['name' => 'رئيسي'])
            ->assertUnprocessable()->assertJsonValidationErrors(['image'])->assertJsonMissingValidationErrors(['catalog_cover']);

        // A client still sending catalog_cover is not rejected; the field is ignored (no file stored).
        $response = $this->send('POST', '/api/v1/admin/categories', ['name' => 'رئيسي', 'image' => $this->image(), 'catalog_cover' => $this->image('cc.webp')])
            ->assertCreated()
            ->assertJsonMissingPath('data.catalog_cover_url');

        $category = Category::findOrFail($response->json('data.id'));
        $this->assertStringStartsWith('categories/', $category->image);
        $response->assertJsonPath('data.image_url', url('storage/'.$category->image));
        $this->assertSame([$category->image], Storage::disk('public')->allFiles('categories'));
    }

    public function test_child_create_and_update_ignore_catalog_cover(): void
    {
        $parent = $this->parentCategory();

        $this->send('POST', '/api/v1/admin/categories', ['name' => 'فرعي', 'parent_id' => $parent->id, 'catalog_cover' => $this->image()])
            ->assertCreated()->assertJsonMissingPath('data.catalog_cover_url');
        $child = Category::where('name', 'فرعي')->firstOrFail();

        $this->send('POST', "/api/v1/admin/categories/{$child->id}", ['_method' => 'PATCH', 'name' => 'فرعي ٢', 'catalog_cover' => $this->image()])->assertOk();

        $this->assertSame([$parent->image], Storage::disk('public')->allFiles('categories'));
    }

    public function test_child_to_parent_conversion_needs_only_an_image(): void
    {
        $parent = $this->parentCategory();
        $withImage = Category::factory()->create(['parent_id' => $parent->id, 'image' => $this->storedFile('categories')]);
        $bare = Category::factory()->create(['parent_id' => $parent->id, 'image' => null]);

        $this->send('PATCH', "/api/v1/admin/categories/{$withImage->id}", ['parent_id' => null])->assertOk();
        $this->assertNull($withImage->fresh()->parent_id);

        $this->send('POST', "/api/v1/admin/categories/{$bare->id}", ['_method' => 'PATCH', 'parent_id' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['image'])->assertJsonMissingValidationErrors(['catalog_cover']);
    }

    public function test_category_image_replacement_still_deletes_the_old_file_after_commit(): void
    {
        $parent = $this->parentCategory();
        $old = $parent->image;

        $this->send('POST', "/api/v1/admin/categories/{$parent->id}", ['_method' => 'PATCH', 'image' => $this->image('n.gif')])->assertOk();

        $new = $parent->fresh()->image;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($new);
    }

    public function test_category_create_db_failure_removes_the_new_image(): void
    {
        Category::creating(fn () => throw new RuntimeException('db failure'));

        try {
            app(CategoryService::class)->createCategory(['name' => 'P'], $this->image());
            $this->fail('Expected failure');
        } catch (RuntimeException) {
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    // ---------------------------------------------------------------- Lifecycle

    public function test_soft_delete_and_restore_keep_the_supplier_cover(): void
    {
        $supplier = $this->supplierWithCover();

        app(SupplierService::class)->softDeleteSupplier($supplier);

        Storage::disk('public')->assertExists($supplier->catalog_cover);
        $this->send('GET', '/api/v1/admin/suppliers/trashed')
            ->assertOk()->assertJsonPath('data.0.catalog_cover', asset('storage/'.$supplier->catalog_cover));

        app(SupplierService::class)->restoreSupplier(Supplier::withTrashed()->findOrFail($supplier->id));

        $this->assertSame($supplier->catalog_cover, $supplier->fresh()->catalog_cover);
        Storage::disk('public')->assertExists($supplier->catalog_cover);
    }

    public function test_force_delete_removes_the_supplier_cover_and_category_images_after_commit(): void
    {
        $supplier = $this->supplierWithCover();
        $parent = $this->parentCategory();
        $child = Category::factory()->create(['parent_id' => $parent->id, 'image' => $this->storedFile('categories')]);
        $other = $this->parentCategory();

        app(SupplierService::class)->forceDeleteSupplier($supplier);
        app(CategoryService::class)->forceDeleteCategory($parent);

        Storage::disk('public')->assertMissing([$supplier->catalog_cover, $parent->image, $child->image]);
        $this->assertSame([], Storage::disk('public')->allFiles('suppliers'));
        $this->assertSame([$other->image], Storage::disk('public')->allFiles('categories'));
        $this->assertFileExists(app(CatalogAssets::class)->root().'/'.CatalogAssets::DEFAULT_SUPPLIER_COVER);
    }

    public function test_failed_force_delete_keeps_the_files(): void
    {
        $supplier = $this->supplierWithCover();
        $parent = $this->parentCategory();
        $files = Storage::disk('public')->allFiles();

        // The last DB step of each force delete fails (after Products/rows were deleted).
        $this->app->instance(LifecycleService::class, new class extends LifecycleService
        {
            public function __construct() {}

            public function cleanProvenanceForForceDeletedRecords(string $type, array $ids): void
            {
                throw new RuntimeException('Simulated failure.');
            }
        });

        foreach ([fn () => app(SupplierService::class)->forceDeleteSupplier($supplier), fn () => app(CategoryService::class)->forceDeleteCategory($parent)] as $forceDelete) {
            try {
                $forceDelete();
                $this->fail('The force delete should have failed.');
            } catch (RuntimeException) {
            }
        }

        $this->assertSame($files, Storage::disk('public')->allFiles());
        $this->assertNotNull(Supplier::withTrashed()->find($supplier->id));
        $this->assertNotNull(Category::withTrashed()->find($parent->id));
    }

    public function test_orphan_cleanup_keeps_referenced_supplier_covers_including_trashed_and_removes_orphans(): void
    {
        $disk = Storage::disk('public');

        $this->supplier(['catalog_cover' => 'suppliers/catalog_covers/s.jpg']);
        $trashedSupplier = $this->supplier(['catalog_cover' => 'suppliers/catalog_covers/t.jpg']);
        $trashedSupplier->delete();

        $referenced = ['suppliers/catalog_covers/s.jpg', 'suppliers/catalog_covers/t.jpg'];
        $orphans = ['suppliers/catalog_covers/o.jpg'];

        foreach (array_merge($referenced, $orphans) as $path) {
            $disk->put($path, 'x');
        }

        $this->assertSame('ok', $this->runApprovedOrphanCleanup()['status']);

        $disk->assertExists($referenced);
        $disk->assertMissing($orphans);
    }

    public function test_reference_columns_and_directories(): void
    {
        $directories = ImageStorage::directories();
        $columns = ImageStorage::referenceColumns();

        $this->assertContains(ImageStorage::SUPPLIER_CATALOG_COVERS, $directories);
        $this->assertContains(['suppliers', 'catalog_cover'], $columns);
        // The Category catalog cover was removed: never a reference column.
        $this->assertNotContains(['categories', 'catalog_cover'], $columns);

        foreach ($directories as $a) {
            foreach ($directories as $b) {
                $this->assertFalse($a !== $b && str_starts_with($b, $a.'/'), "{$b} is nested in {$a}");
            }
        }
    }

    public function test_the_default_cover_asset_is_a_required_and_fingerprinted_design_file(): void
    {
        $assets = app(CatalogAssets::class);
        $path = $assets->root().'/'.CatalogAssets::DEFAULT_SUPPLIER_COVER;

        $this->assertFileExists($path);
        $this->assertSame(IMAGETYPE_WEBP, getimagesize($path)[2]);
        // Required (missing => fail closed) and part of the asset fingerprint (replaced => new content key).
        $this->assertContains($path, $assets->requiredFiles());
        $this->assertContains($path, $assets->fileList());
        $this->assertStringStartsWith('data:image/webp;base64,', $assets->defaultSupplierCoverDataUri());
    }

    // ---------------------------------------------------------------- Responses

    public function test_public_responses_never_include_catalog_cover_fields(): void
    {
        $supplier = $this->supplierWithCover(['is_visible' => true]);
        $parent = $this->parentCategory();
        $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id, 'is_visible' => true]);

        $this->getJson('/api/v1/public/suppliers')->assertOk()
            ->assertJsonPath('data.0.id', $supplier->id)
            ->assertJsonMissingPath('data.0.catalog_cover');
        $this->getJson("/api/v1/public/suppliers/{$supplier->id}?includes[]=categories")->assertOk()
            ->assertJsonMissingPath('data.catalog_cover')
            ->assertJsonPath('data.categories.0.id', $parent->id)
            ->assertJsonMissingPath('data.categories.0.catalog_cover_url');
        $this->getJson("/api/v1/public/categories/{$parent->id}")->assertOk()
            ->assertJsonMissingPath('data.catalog_cover_url');
        $this->getJson("/api/v1/public/products/{$product->id}")->assertOk()
            ->assertJsonMissingPath('data.supplier.catalog_cover')
            ->assertJsonMissingPath('data.category.catalog_cover_url');
    }

    public function test_admin_responses(): void
    {
        $supplier = $this->supplierWithCover();
        $defaultSupplier = $this->supplier();
        $parent = $this->parentCategory();

        $this->send('GET', "/api/v1/admin/suppliers/{$supplier->id}")->assertOk()
            ->assertJsonPath('data.catalog_cover', asset('storage/'.$supplier->catalog_cover));
        // null = the Supplier uses the default cover.
        $this->send('GET', "/api/v1/admin/suppliers/{$defaultSupplier->id}")->assertOk()
            ->assertJsonPath('data.catalog_cover', null);
        $this->send('GET', "/api/v1/admin/categories/{$parent->id}")->assertOk()
            ->assertJsonPath('data.image_url', url('storage/'.$parent->image))
            ->assertJsonMissingPath('data.catalog_cover_url');
    }
}
