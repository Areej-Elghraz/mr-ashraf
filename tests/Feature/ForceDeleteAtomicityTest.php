<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeletionBlock;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\LifecycleService;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * C1: a Category / Supplier force delete is ONE atomic unit (Products, images, delivery areas,
 * children, provenance). A failure anywhere rolls everything back and deletes no file; on
 * success every file is deleted, and only after commit.
 */
class ForceDeleteAtomicityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        DB::table('governorates')->insert(['id' => 1, 'name' => 'القاهرة']);
    }

    private function product(Supplier $supplier, Category $category): Product
    {
        $product = app(ProductService::class)->createProduct([
            'name' => 'P', 'price' => 10,
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'images' => [
                ['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => true],
                ['file' => UploadedFile::fake()->image('b.jpg'), 'is_primary' => false],
            ],
        ]);
        $product->deliveryAreas()->sync([1]);

        return $product;
    }

    private function categoryWithImage(?int $parentId = null): Category
    {
        $path = UploadedFile::fake()->image('c.jpg')->store('categories', 'public');

        return Category::factory()->create(['parent_id' => $parentId, 'image' => $path]);
    }

    /**
     * Make the LAST database step of the given force delete fail (after the Products were
     * already deleted inside the same transaction).
     */
    private function failProvenanceCleanupFor(string $type): void
    {
        $this->app->instance(LifecycleService::class, new class($type) extends LifecycleService
        {
            public function __construct(private string $failingType) {}

            public function cleanProvenanceForForceDeletedRecords(string $type, array $ids): void
            {
                if ($type === $this->failingType) {
                    throw new RuntimeException('Simulated failure after the Products were deleted.');
                }

                parent::cleanProvenanceForForceDeletedRecords($type, $ids);
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function allFiles(): array
    {
        return Storage::disk('public')->allFiles();
    }

    public function test_category_force_delete_failure_rolls_back_everything_and_keeps_every_file(): void
    {
        $supplier = Supplier::factory()->create();
        $parent = $this->categoryWithImage();
        $child = $this->categoryWithImage($parent->id);
        $onParent = $this->product($supplier, $parent);
        $onChild = $this->product($supplier, $child);
        app(CategoryService::class)->softDeleteCategory($parent);

        $files = $this->allFiles();
        $this->assertCount(6, $files);
        $blocks = DeletionBlock::count();

        $this->failProvenanceCleanupFor('category');

        try {
            app(CategoryService::class)->forceDeleteCategory($parent);
            $this->fail('The force delete should have failed.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Simulated failure', $e->getMessage());
        }

        $this->assertSame(2, Category::withTrashed()->whereIn('id', [$parent->id, $child->id])->count());
        $this->assertSame(2, Product::withTrashed()->whereIn('id', [$onParent->id, $onChild->id])->count());
        $this->assertSame(4, ProductImage::whereIn('product_id', [$onParent->id, $onChild->id])->count());
        $this->assertSame(2, DB::table('product_delivery_areas')->count());
        $this->assertSame($blocks, DeletionBlock::count());
        $this->assertSame($files, $this->allFiles());
    }

    public function test_supplier_force_delete_failure_rolls_back_everything_and_keeps_every_file(): void
    {
        $supplier = Supplier::factory()->create([
            'logo' => UploadedFile::fake()->image('l.jpg')->store('suppliers/logos', 'public'),
            'cover' => UploadedFile::fake()->image('c.jpg')->store('suppliers/covers', 'public'),
        ]);
        $category = $this->categoryWithImage();
        $product = $this->product($supplier, $category);

        $files = $this->allFiles();
        $this->failProvenanceCleanupFor('supplier');

        try {
            app(SupplierService::class)->forceDeleteSupplier($supplier);
            $this->fail('The force delete should have failed.');
        } catch (RuntimeException) {
        }

        $this->assertNotNull(Supplier::withTrashed()->find($supplier->id));
        $this->assertNotNull(Product::withTrashed()->find($product->id));
        $this->assertSame(2, ProductImage::where('product_id', $product->id)->count());
        $this->assertSame(1, DB::table('product_delivery_areas')->count());
        $this->assertSame($files, $this->allFiles());
    }

    public function test_successful_category_force_delete_removes_rows_and_all_files(): void
    {
        $supplier = Supplier::factory()->create();
        $parent = $this->categoryWithImage();
        $child = $this->categoryWithImage($parent->id);
        $other = $this->categoryWithImage();
        $this->product($supplier, $parent);
        $this->product($supplier, $child);
        $kept = $this->product($supplier, $other);

        app(CategoryService::class)->forceDeleteCategory($parent);

        $this->assertSame(0, Category::withTrashed()->whereIn('id', [$parent->id, $child->id])->count());
        $this->assertSame([$kept->id], Product::withTrashed()->pluck('id')->all());
        $this->assertSame([$other->image], Storage::disk('public')->allFiles('categories'));
        $this->assertCount(2, Storage::disk('public')->allFiles('product_images'));
        $this->assertSame(1, DB::table('product_delivery_areas')->count());
    }

    public function test_successful_supplier_force_delete_removes_rows_and_all_files(): void
    {
        $supplier = Supplier::factory()->create([
            'logo' => UploadedFile::fake()->image('l.jpg')->store('suppliers/logos', 'public'),
            'cover' => UploadedFile::fake()->image('c.jpg')->store('suppliers/covers', 'public'),
        ]);
        $category = $this->categoryWithImage();
        $this->product($supplier, $category);

        app(SupplierService::class)->forceDeleteSupplier($supplier);

        $this->assertNull(Supplier::withTrashed()->find($supplier->id));
        $this->assertSame(0, Product::withTrashed()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('suppliers'));
        $this->assertSame([], Storage::disk('public')->allFiles('product_images'));
        $this->assertSame(1, Category::count());
    }

    public function test_force_delete_endpoint_failure_is_a_clean_500_with_nothing_deleted(): void
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $category = $this->categoryWithImage();
        $product = $this->product(Supplier::factory()->create(), $category);
        $files = $this->allFiles();

        $this->failProvenanceCleanupFor('category');

        $this->withToken($token)->deleteJson("/api/v1/admin/categories/{$category->id}/force", ['confirm' => true])
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertNotNull(Product::withTrashed()->find($product->id));
        $this->assertSame($files, $this->allFiles());
    }

    public function test_inside_a_caller_owned_transaction_files_are_deleted_only_after_it_commits(): void
    {
        $supplier = Supplier::factory()->create([
            'logo' => UploadedFile::fake()->image('l.jpg')->store('suppliers/logos', 'public'),
            'cover' => UploadedFile::fake()->image('c.jpg')->store('suppliers/covers', 'public'),
        ]);
        $category = $this->categoryWithImage();
        $standalone = $this->product(Supplier::factory()->create(), $this->categoryWithImage());
        $this->product($supplier, $category);
        $filesBefore = $this->allFiles();

        DB::transaction(function () use ($category, $supplier, $standalone, $filesBefore) {
            app(CategoryService::class)->forceDeleteCategory($category);
            app(SupplierService::class)->forceDeleteSupplier($supplier);
            app(ProductService::class)->forceDeleteProducts([$standalone->id]);

            // Rows are gone inside the transaction, but no file is deleted before it commits.
            $this->assertNull(Category::withTrashed()->find($category->id));
            $this->assertSame($filesBefore, $this->allFiles());
        });

        $this->assertSame([], Storage::disk('public')->allFiles('product_images'));
        $this->assertSame([], Storage::disk('public')->allFiles('suppliers'));
        Storage::disk('public')->assertMissing($category->image);
    }

    public function test_a_rolled_back_caller_transaction_deletes_no_file_and_no_row(): void
    {
        $supplier = Supplier::factory()->create();
        $category = $this->categoryWithImage();
        $product = $this->product($supplier, $category);
        $files = $this->allFiles();

        DB::beginTransaction();
        app(CategoryService::class)->forceDeleteCategory($category);
        app(SupplierService::class)->forceDeleteSupplier($supplier);
        DB::rollBack();

        $this->assertNotNull(Category::withTrashed()->find($category->id));
        $this->assertNotNull(Supplier::withTrashed()->find($supplier->id));
        $this->assertNotNull(Product::withTrashed()->find($product->id));
        $this->assertSame($files, $this->allFiles());

        // A later, committed force delete still cleans everything exactly once.
        app(CategoryService::class)->forceDeleteCategory($category);
        $this->assertSame([], Storage::disk('public')->allFiles('categories'));
        $this->assertSame([], Storage::disk('public')->allFiles('product_images'));
    }

    public function test_standalone_product_force_delete_is_unchanged(): void
    {
        $product = $this->product(Supplier::factory()->create(), $this->categoryWithImage());

        app(ProductService::class)->forceDeleteProducts([$product->id]);

        $this->assertNull(Product::withTrashed()->find($product->id));
        $this->assertSame([], Storage::disk('public')->allFiles('product_images'));
        $this->assertSame(0, DB::table('product_delivery_areas')->count());
    }
}
