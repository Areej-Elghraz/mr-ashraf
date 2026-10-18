<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\LifecycleService;
use App\Services\SupplierService;
use App\Support\ImageStorage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * Catalog cover uploads (`catalog_cover`): required on Supplier and Parent Category Create,
 * optional on Update (legacy records without one stay editable), never uploaded for a Child,
 * Admin/Trashed responses only, standard image lifecycle.
 */
class CatalogCoverTest extends TestCase
{
    use RefreshDatabase;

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

    private function legacySupplier(array $attributes = []): Supplier
    {
        return Supplier::factory()->create(array_merge([
            'logo' => $this->storedFile('suppliers/logos'),
            'cover' => $this->storedFile('suppliers/covers'),
            'catalog_cover' => null,
        ], $attributes));
    }

    private function parentCategory(array $attributes = []): Category
    {
        return Category::factory()->create(array_merge([
            'is_visible' => true,
            'image' => $this->storedFile('categories'),
            'catalog_cover' => $this->storedFile('categories/catalog_covers'),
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

    public function test_supplier_create_requires_a_catalog_cover(): void
    {
        $payload = $this->supplierPayload();
        unset($payload['catalog_cover']);

        $this->send('POST', '/api/v1/admin/suppliers', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['catalog_cover'])
            ->assertJsonPath('errors.catalog_cover.0', 'حقل غلاف الكتالوج مطلوب.');

        $this->assertSame(0, Supplier::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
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

        $supplier = $this->legacySupplier();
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
        $supplier = $this->legacySupplier(['catalog_cover' => $this->storedFile('suppliers/catalog_covers')]);
        $path = $supplier->catalog_cover;

        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'name' => 'اسم جديد'])
            ->assertOk()
            ->assertJsonPath('data.catalog_cover', asset('storage/'.$path));
        // Explicit null / empty values do not remove it either.
        $this->send('PATCH', "/api/v1/admin/suppliers/{$supplier->id}", ['catalog_cover' => null])->assertOk();
        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'catalog_cover' => ''])->assertOk();

        $this->assertSame($path, $supplier->fresh()->catalog_cover);
        Storage::disk('public')->assertExists($path);
    }

    public function test_legacy_supplier_without_a_cover_can_update_other_fields(): void
    {
        $supplier = $this->legacySupplier();

        $this->send('PATCH', "/api/v1/admin/suppliers/{$supplier->id}", ['name' => 'محدث', 'is_verified' => true])
            ->assertOk()
            ->assertJsonPath('data.name', 'محدث')
            ->assertJsonPath('data.catalog_cover', null);

        $this->assertNull($supplier->fresh()->catalog_cover);
    }

    public function test_supplier_multipart_patch_replaces_the_cover_after_commit(): void
    {
        $supplier = $this->legacySupplier(['catalog_cover' => $this->storedFile('suppliers/catalog_covers')]);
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

    public function test_legacy_supplier_can_receive_its_first_cover(): void
    {
        $supplier = $this->legacySupplier();

        $this->send('POST', "/api/v1/admin/suppliers/{$supplier->id}", ['_method' => 'PATCH', 'catalog_cover' => $this->image()])->assertOk();

        $this->assertStringStartsWith('suppliers/catalog_covers/', $supplier->fresh()->catalog_cover);
    }

    public function test_supplier_update_db_failure_keeps_the_old_cover_and_removes_the_new_one(): void
    {
        $supplier = $this->legacySupplier(['catalog_cover' => $this->storedFile('suppliers/catalog_covers')]);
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

    // ---------------------------------------------------------------- Parent / Child Create

    public function test_parent_create_requires_a_catalog_cover(): void
    {
        $this->send('POST', '/api/v1/admin/categories', ['name' => 'رئيسي', 'image' => $this->image()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['catalog_cover'])
            ->assertJsonPath('errors.catalog_cover.0', 'غلاف الكتالوج مطلوب للقسم الرئيسي.');

        $this->assertSame(0, Category::count());
    }

    public function test_parent_create_with_a_cover_succeeds_and_keeps_the_image_rule(): void
    {
        // Parent image is still required.
        $this->send('POST', '/api/v1/admin/categories', ['name' => 'رئيسي', 'catalog_cover' => $this->image()])
            ->assertUnprocessable()->assertJsonValidationErrors(['image'])->assertJsonMissingValidationErrors(['catalog_cover']);

        $response = $this->send('POST', '/api/v1/admin/categories', ['name' => 'رئيسي', 'image' => $this->image(), 'catalog_cover' => $this->image('cc.webp')])
            ->assertCreated();

        $category = Category::findOrFail($response->json('data.id'));
        $this->assertStringStartsWith('categories/catalog_covers/', $category->catalog_cover);
        $this->assertStringStartsWith('categories/', $category->image);
        $this->assertStringStartsNotWith('categories/catalog_covers/', $category->image);
        Storage::disk('public')->assertExists($category->catalog_cover);
        $response->assertJsonPath('data.catalog_cover_url', url('storage/'.$category->catalog_cover))
            ->assertJsonPath('data.image_url', url('storage/'.$category->image));
    }

    public function test_parent_catalog_cover_uses_the_image_policy(): void
    {
        foreach (['svg' => $this->svg(), 'over 2 MB' => $this->image('big.jpg')->size(2049)] as $label => $file) {
            $this->send('POST', '/api/v1/admin/categories', ['name' => 'رئيسي', 'image' => $this->image(), 'catalog_cover' => $file])
                ->assertUnprocessable()->assertJsonValidationErrors(['catalog_cover']);
        }

        $this->assertSame(0, Category::count());
    }

    public function test_child_create_rejects_a_catalog_cover_and_does_not_need_one(): void
    {
        $parent = $this->parentCategory();

        $this->send('POST', '/api/v1/admin/categories', ['name' => 'فرعي', 'parent_id' => $parent->id, 'catalog_cover' => $this->image()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['catalog_cover'])
            ->assertJsonPath('errors.catalog_cover.0', 'غلاف الكتالوج متاح للأقسام الرئيسية فقط.');

        $this->send('POST', '/api/v1/admin/categories', ['name' => 'فرعي', 'parent_id' => $parent->id])
            ->assertCreated()
            ->assertJsonPath('data.catalog_cover_url', null);

        $this->assertNull(Category::where('name', 'فرعي')->firstOrFail()->catalog_cover);
        $this->assertCount(1, Storage::disk('public')->allFiles('categories/catalog_covers'));
    }

    public function test_category_create_db_failure_removes_the_new_files(): void
    {
        Category::creating(fn () => throw new RuntimeException('db failure'));

        try {
            app(CategoryService::class)->createCategory(['name' => 'P'], $this->image(), $this->image());
            $this->fail('Expected failure');
        } catch (RuntimeException) {
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_category_create_cover_write_failure_removes_the_stored_image(): void
    {
        try {
            app(CategoryService::class)->createCategory(['name' => 'P'], $this->image(), $this->unwritable());
            $this->fail('Expected failure');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Category::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    // ---------------------------------------------------------------- Parent / Child Update

    public function test_parent_update_without_a_new_cover_preserves_it(): void
    {
        $parent = $this->parentCategory();
        $path = $parent->catalog_cover;

        $this->send('POST', "/api/v1/admin/categories/{$parent->id}", ['_method' => 'PATCH', 'name' => 'جديد'])
            ->assertOk()
            ->assertJsonPath('data.catalog_cover_url', url('storage/'.$path));
        $this->send('PATCH', "/api/v1/admin/categories/{$parent->id}", ['catalog_cover' => null])->assertOk();
        // A full PUT payload (parent_id null) keeps it too.
        $this->send('PUT', "/api/v1/admin/categories/{$parent->id}", ['name' => 'جديد', 'parent_id' => null, 'is_visible' => true])->assertOk();

        $this->assertSame($path, $parent->fresh()->catalog_cover);
        Storage::disk('public')->assertExists($path);
    }

    public function test_legacy_parent_without_a_cover_can_update_other_fields(): void
    {
        $parent = $this->parentCategory(['catalog_cover' => null]);

        $this->send('PATCH', "/api/v1/admin/categories/{$parent->id}", ['name' => 'محدث'])
            ->assertOk()
            ->assertJsonPath('data.name', 'محدث')
            ->assertJsonPath('data.catalog_cover_url', null);
        $this->send('PUT', "/api/v1/admin/categories/{$parent->id}", ['name' => 'محدث', 'parent_id' => null])->assertOk();

        $this->assertNull($parent->fresh()->catalog_cover);
    }

    public function test_parent_cover_replacement_deletes_the_old_file_after_commit(): void
    {
        $parent = $this->parentCategory();
        $old = $parent->catalog_cover;
        $image = $parent->image;

        $this->send('POST', "/api/v1/admin/categories/{$parent->id}", ['_method' => 'PATCH', 'catalog_cover' => $this->image('n.gif')])
            ->assertOk();

        $new = $parent->fresh()->catalog_cover;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists([$new, $image]);
        $this->assertSame($image, $parent->fresh()->image);
    }

    public function test_category_update_db_failure_keeps_the_old_cover_and_removes_the_new_one(): void
    {
        $parent = $this->parentCategory();
        $old = $parent->catalog_cover;

        Category::updating(fn () => throw new RuntimeException('db failure'));

        try {
            app(CategoryService::class)->updateCategory($parent, ['name' => 'X'], $this->image(), $this->image());
            $this->fail('Expected failure');
        } catch (RuntimeException) {
        }

        $this->assertSame($old, Category::query()->find($parent->id)->catalog_cover);
        $this->assertSame([$old], Storage::disk('public')->allFiles('categories/catalog_covers'));
        $this->assertCount(2, Storage::disk('public')->allFiles('categories'));
    }

    public function test_child_update_rejects_a_catalog_cover(): void
    {
        $parent = $this->parentCategory();
        $child = Category::factory()->create(['parent_id' => $parent->id, 'is_visible' => true]);

        $this->send('POST', "/api/v1/admin/categories/{$child->id}", ['_method' => 'PATCH', 'name' => 'فرعي', 'catalog_cover' => $this->image()])
            ->assertUnprocessable()->assertJsonValidationErrors(['catalog_cover']);
        // A Parent being converted into a Child cannot receive one either.
        $other = $this->parentCategory(['catalog_cover' => null]);
        $this->send('POST', "/api/v1/admin/categories/{$other->id}", ['_method' => 'PATCH', 'parent_id' => $parent->id, 'catalog_cover' => $this->image()])
            ->assertUnprocessable()->assertJsonValidationErrors(['catalog_cover']);

        $this->assertNull($child->fresh()->catalog_cover);
        $this->assertNull($other->fresh()->parent_id);
        $this->send('PATCH', "/api/v1/admin/categories/{$child->id}", ['name' => 'فرعي'])->assertOk();
    }

    public function test_child_to_parent_conversion_requires_a_stored_or_new_cover(): void
    {
        $parent = $this->parentCategory();
        $child = Category::factory()->create(['parent_id' => $parent->id, 'image' => $this->storedFile('categories')]);

        $this->send('POST', "/api/v1/admin/categories/{$child->id}", ['_method' => 'PATCH', 'parent_id' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['catalog_cover'])
            ->assertJsonMissingValidationErrors(['image']);
        $this->assertSame($parent->id, $child->fresh()->parent_id);

        $this->send('POST', "/api/v1/admin/categories/{$child->id}", ['_method' => 'PATCH', 'parent_id' => '', 'catalog_cover' => $this->image()])
            ->assertOk();

        $child->refresh();
        $this->assertNull($child->parent_id);
        $this->assertStringStartsWith('categories/catalog_covers/', $child->catalog_cover);
        // Still needs the Parent image when it has none (existing rule).
        $bare = Category::factory()->create(['parent_id' => $parent->id, 'image' => null]);
        $this->send('POST', "/api/v1/admin/categories/{$bare->id}", ['_method' => 'PATCH', 'parent_id' => '', 'catalog_cover' => $this->image()])
            ->assertUnprocessable()->assertJsonValidationErrors(['image'])->assertJsonMissingValidationErrors(['catalog_cover']);
    }

    public function test_parent_to_child_keeps_the_cover_stored_unexposed_and_reuses_it_back_as_parent(): void
    {
        $target = $this->parentCategory();
        $parent = $this->parentCategory();
        $path = $parent->catalog_cover;

        $this->send('PATCH', "/api/v1/admin/categories/{$parent->id}", ['parent_id' => $target->id])
            ->assertOk()
            ->assertJsonPath('data.catalog_cover_url', null);
        $this->assertSame($path, $parent->fresh()->catalog_cover);
        Storage::disk('public')->assertExists($path);

        // Not exposed as a Child cover anywhere in Admin.
        $this->send('GET', "/api/v1/admin/categories/{$target->id}?includes[]=children")
            ->assertOk()
            ->assertJsonPath('data.children.0.id', $parent->id)
            ->assertJsonPath('data.children.0.catalog_cover_url', null);

        // Back to Parent without a new upload reuses the retained cover.
        $this->send('PATCH', "/api/v1/admin/categories/{$parent->id}", ['parent_id' => null])
            ->assertOk()
            ->assertJsonPath('data.catalog_cover_url', url('storage/'.$path));
        $this->assertSame($path, $parent->fresh()->catalog_cover);
    }

    // ---------------------------------------------------------------- Lifecycle

    public function test_soft_delete_and_restore_keep_the_covers(): void
    {
        $supplier = $this->legacySupplier(['catalog_cover' => $this->storedFile('suppliers/catalog_covers')]);
        $parent = $this->parentCategory();

        app(SupplierService::class)->softDeleteSupplier($supplier);
        app(CategoryService::class)->softDeleteCategory($parent);

        Storage::disk('public')->assertExists([$supplier->catalog_cover, $parent->catalog_cover]);
        $this->send('GET', '/api/v1/admin/suppliers/trashed')
            ->assertOk()->assertJsonPath('data.0.catalog_cover', asset('storage/'.$supplier->catalog_cover));
        $this->send('GET', '/api/v1/admin/categories/trashed')
            ->assertOk()->assertJsonPath('data.0.catalog_cover_url', url('storage/'.$parent->catalog_cover));

        app(SupplierService::class)->restoreSupplier(Supplier::withTrashed()->findOrFail($supplier->id));
        app(CategoryService::class)->restoreCategory(Category::withTrashed()->findOrFail($parent->id));

        $this->assertSame($supplier->catalog_cover, $supplier->fresh()->catalog_cover);
        $this->assertSame($parent->catalog_cover, $parent->fresh()->catalog_cover);
        Storage::disk('public')->assertExists([$supplier->catalog_cover, $parent->catalog_cover]);
    }

    public function test_force_delete_removes_supplier_and_category_covers_after_commit(): void
    {
        $supplier = $this->legacySupplier(['catalog_cover' => $this->storedFile('suppliers/catalog_covers')]);
        $parent = $this->parentCategory();
        // A Child that kept a cover from an earlier Parent state.
        $child = Category::factory()->create(['parent_id' => $parent->id, 'catalog_cover' => $this->storedFile('categories/catalog_covers')]);
        $other = $this->parentCategory();

        app(SupplierService::class)->forceDeleteSupplier($supplier);
        app(CategoryService::class)->forceDeleteCategory($parent);

        Storage::disk('public')->assertMissing([$supplier->catalog_cover, $parent->catalog_cover, $child->catalog_cover, $parent->image]);
        $this->assertSame([], Storage::disk('public')->allFiles('suppliers'));
        $this->assertSame([$other->catalog_cover], Storage::disk('public')->allFiles('categories/catalog_covers'));
    }

    public function test_failed_force_delete_keeps_the_covers(): void
    {
        $supplier = $this->legacySupplier(['catalog_cover' => $this->storedFile('suppliers/catalog_covers')]);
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

    public function test_orphan_cleanup_keeps_referenced_covers_including_trashed_and_removes_orphans(): void
    {
        $disk = Storage::disk('public');
        $old = Carbon::now()->subHours(25)->timestamp;

        $this->legacySupplier(['catalog_cover' => 'suppliers/catalog_covers/s.jpg']);
        $trashedSupplier = $this->legacySupplier(['catalog_cover' => 'suppliers/catalog_covers/t.jpg']);
        $trashedSupplier->delete();
        $this->parentCategory(['catalog_cover' => 'categories/catalog_covers/p.jpg']);
        $trashedParent = $this->parentCategory(['catalog_cover' => 'categories/catalog_covers/tp.jpg']);
        $trashedParent->delete();

        $referenced = ['suppliers/catalog_covers/s.jpg', 'suppliers/catalog_covers/t.jpg', 'categories/catalog_covers/p.jpg', 'categories/catalog_covers/tp.jpg'];
        $orphans = ['suppliers/catalog_covers/o.jpg', 'categories/catalog_covers/o.jpg'];

        foreach (array_merge($referenced, $orphans) as $path) {
            $disk->put($path, 'x');
            touch($disk->path($path), $old);
        }

        Artisan::call('files:clean-orphans');

        $disk->assertExists($referenced);
        $disk->assertMissing($orphans);
    }

    public function test_orphan_cleanup_directories_do_not_overlap(): void
    {
        $directories = ImageStorage::directories();

        $this->assertContains(ImageStorage::SUPPLIER_CATALOG_COVERS, $directories);
        // categories/catalog_covers is reached by the recursive `categories` scan, so it is not listed again.
        $this->assertNotContains(ImageStorage::CATEGORY_CATALOG_COVERS, $directories);
        $this->assertStringStartsWith(ImageStorage::CATEGORIES.'/', ImageStorage::CATEGORY_CATALOG_COVERS);

        foreach ($directories as $a) {
            foreach ($directories as $b) {
                $this->assertFalse($a !== $b && str_starts_with($b, $a.'/'), "{$b} is nested in {$a}");
            }
        }
    }

    // ---------------------------------------------------------------- Public responses

    public function test_public_responses_never_include_catalog_cover_fields(): void
    {
        $supplier = $this->legacySupplier(['is_visible' => true, 'catalog_cover' => $this->storedFile('suppliers/catalog_covers')]);
        $parent = $this->parentCategory();
        $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id, 'is_visible' => true]);

        $this->getJson('/api/v1/public/suppliers')->assertOk()
            ->assertJsonPath('data.0.id', $supplier->id)
            ->assertJsonMissingPath('data.0.catalog_cover');
        $this->getJson("/api/v1/public/suppliers/{$supplier->id}?includes[]=categories")->assertOk()
            ->assertJsonMissingPath('data.catalog_cover')
            ->assertJsonPath('data.categories.0.id', $parent->id)
            ->assertJsonMissingPath('data.categories.0.catalog_cover_url');
        $this->getJson('/api/v1/public/categories')->assertOk()
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonMissingPath('data.0.catalog_cover_url');
        $this->getJson("/api/v1/public/categories/{$parent->id}")->assertOk()
            ->assertJsonMissingPath('data.catalog_cover_url');
        $this->getJson("/api/v1/public/products/{$product->id}")->assertOk()
            ->assertJsonMissingPath('data.supplier.catalog_cover')
            ->assertJsonMissingPath('data.category.catalog_cover_url');
    }

    public function test_admin_show_and_index_include_the_fields(): void
    {
        $supplier = $this->legacySupplier(['catalog_cover' => $this->storedFile('suppliers/catalog_covers')]);
        $parent = $this->parentCategory();
        $legacyParent = $this->parentCategory(['catalog_cover' => null]);

        $this->send('GET', "/api/v1/admin/suppliers/{$supplier->id}")->assertOk()
            ->assertJsonPath('data.catalog_cover', asset('storage/'.$supplier->catalog_cover));
        $this->send('GET', '/api/v1/admin/suppliers')->assertOk()
            ->assertJsonPath('data.0.catalog_cover', asset('storage/'.$supplier->catalog_cover));
        $this->send('GET', "/api/v1/admin/categories/{$parent->id}")->assertOk()
            ->assertJsonPath('data.catalog_cover_url', url('storage/'.$parent->catalog_cover));
        $this->send('GET', "/api/v1/admin/categories/{$legacyParent->id}")->assertOk()
            ->assertJsonPath('data.catalog_cover_url', null);
    }
}
