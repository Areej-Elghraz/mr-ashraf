<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VisibilityBlock;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Product creation must establish visibility provenance (never just the physical flag)
 * and must not fail when inherited/self causes apply.
 */
class ProductCreateVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    /**
     * Multipart Product Store (as sent by the Admin frontend).
     */
    private function storeProduct(Supplier $supplier, Category $category, array $overrides = []): TestResponse
    {
        return $this->withHeaders($this->headers)->post('/api/v1/admin/products', array_merge([
            'name' => 'Created Product',
            'price' => 150,
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'images' => [['file' => UploadedFile::fake()->image('main.jpg'), 'is_primary' => true]],
        ], $overrides));
    }

    private function createdProduct(TestResponse $response): Product
    {
        $response->assertCreated();

        return Product::findOrFail($response->json('data.id'));
    }

    /**
     * @return array<int, string> "source_type:source_id" for every visibility cause on the Product
     */
    private function sources(Product $product): array
    {
        return VisibilityBlock::where('blockable_type', 'product')
            ->where('blockable_id', $product->id)
            ->orderBy('source_type')
            ->orderBy('source_id')
            ->get()
            ->map(fn ($block) => "{$block->source_type}:{$block->source_id}")
            ->all();
    }

    private function assertNotPublic(Product $product, Supplier $supplier, Category $category): void
    {
        $this->assertNotContains($product->id, collect($this->getJson('/api/v1/public/products')->json('data'))->pluck('id'));
        $this->getJson("/api/v1/public/products/{$product->id}")->assertNotFound();
        $this->assertNotContains($product->id, collect($this->getJson("/api/v1/public/products?category_ids[]={$category->id}")->assertOk()->json('data'))->pluck('id'));
        $this->assertNotContains($product->id, collect($this->getJson("/api/v1/public/suppliers/{$supplier->id}/products")->json('data'))->pluck('id'));
    }

    public function test_create_with_all_dependencies_visible_is_visible_without_causes(): void
    {
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'is_visible' => false]);

        $response = $this->storeProduct($supplier, $category);
        $product = $this->createdProduct($response);

        $this->assertTrue($product->is_visible);
        $this->assertSame([], $this->sources($product));

        // Store response keeps prepared Admin counts (hidden existing Product included).
        $response->assertJsonPath('data.supplier.products_count', 2)
            ->assertJsonPath('data.supplier.parent_categories_count', 1)
            ->assertJsonPath('data.category.products_count', 2);

        $this->assertContains($product->id, collect($this->getJson('/api/v1/public/products')->json('data'))->pluck('id'));
    }

    public function test_create_with_is_visible_false_records_product_self_cause(): void
    {
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();

        // Multipart sends booleans as strings.
        $response = $this->storeProduct($supplier, $category, ['is_visible' => '0']);
        $product = $this->createdProduct($response);

        // The Store response reflects the final (derived) visibility.
        $response->assertJsonPath('data.is_visible', false);
        $this->assertFalse($product->is_visible);
        $this->assertSame(["product:{$product->id}"], $this->sources($product));

        $this->assertNotPublic($product, $supplier, $category);

        // Public counts exclude it; Admin counts and lists include it.
        $publicSupplier = collect($this->getJson('/api/v1/public/suppliers')->json('data'))->firstWhere('id', $supplier->id);
        $this->assertSame(0, $publicSupplier['products_count']);
        // Its only Product is hidden, so the Category is publicly empty: not available.
        $this->getJson("/api/v1/public/categories/{$category->id}")->assertNotFound();

        $admin = collect($this->withHeaders($this->headers)->getJson('/api/v1/admin/products')->json('data'))->firstWhere('id', $product->id);
        $this->assertFalse($admin['is_visible']);
        $this->withHeaders($this->headers)->getJson("/api/v1/admin/suppliers/{$supplier->id}")->assertJsonPath('data.products_count', 1);

        // Product Show removes only its own cause.
        $this->withHeaders($this->headers)->postJson("/api/v1/admin/products/{$product->id}/show")->assertOk();
        $this->assertTrue($product->fresh()->is_visible);
        $this->assertSame([], $this->sources($product));
    }

    public function test_create_under_hidden_supplier_inherits_supplier_cause(): void
    {
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();
        app(SupplierService::class)->hideSupplier($supplier);

        // Surface the real exception instead of the generic 500 envelope.
        $this->withoutExceptionHandling();
        $product = $this->createdProduct($this->storeProduct($supplier, $category));
        $this->withExceptionHandling();

        $this->assertFalse($product->is_visible);
        $this->assertSame(["supplier:{$supplier->id}"], $this->sources($product));
        $this->assertNotPublic($product, $supplier, $category);

        app(SupplierService::class)->showSupplier($supplier);

        $this->assertTrue($product->fresh()->is_visible);
        $this->assertSame([], $this->sources($product));
    }

    public function test_create_under_hidden_category_inherits_category_cause(): void
    {
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();
        app(CategoryService::class)->hideCategory($category);

        $product = $this->createdProduct($this->storeProduct($supplier, $category));

        $this->assertFalse($product->is_visible);
        $this->assertSame(["category:{$category->id}"], $this->sources($product));
        $this->assertNotPublic($product, $supplier, $category);

        app(CategoryService::class)->showCategory($category);

        $this->assertTrue($product->fresh()->is_visible);
        $this->assertSame([], $this->sources($product));
    }

    public function test_create_under_child_of_hidden_parent_inherits_parent_cause_once(): void
    {
        $supplier = Supplier::factory()->create();
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        app(CategoryService::class)->hideCategory($parent);

        $product = $this->createdProduct($this->storeProduct($supplier, $child));

        // Source is the Parent (the actual blocker), recorded exactly once; no Child-source cause.
        $this->assertFalse($product->is_visible);
        $this->assertSame(["category:{$parent->id}"], $this->sources($product));
        $this->assertNotPublic($product, $supplier, $parent);

        app(CategoryService::class)->showCategory($parent);

        $this->assertTrue($product->fresh()->is_visible);
        $this->assertSame([], $this->sources($product));
    }

    public function test_overlapping_create_causes_coexist_and_clear_in_any_order(): void
    {
        foreach (['supplier-parent-self', 'self-parent-supplier'] as $order) {
            $supplier = Supplier::factory()->create();
            $parent = Category::factory()->create();
            $child = Category::factory()->create(['parent_id' => $parent->id]);

            app(SupplierService::class)->hideSupplier($supplier);
            app(CategoryService::class)->hideCategory($parent);

            $product = $this->createdProduct($this->storeProduct($supplier, $child, ['is_visible' => '0']));

            $this->assertSame(
                ["category:{$parent->id}", "product:{$product->id}", "supplier:{$supplier->id}"],
                $this->sources($product),
                $order
            );

            $steps = [
                'supplier' => fn () => app(SupplierService::class)->showSupplier($supplier),
                'parent' => fn () => app(CategoryService::class)->showCategory($parent),
                'self' => fn () => app(ProductService::class)->showProduct($product),
            ];

            $sequence = explode('-', $order);
            foreach ($sequence as $index => $step) {
                $steps[$step]();

                $isLast = $index === count($sequence) - 1;
                $this->assertSame($isLast, $product->fresh()->is_visible, "{$order}: after {$step}");
            }

            $this->assertSame([], $this->sources($product));
            $this->assertContains($product->id, collect($this->getJson('/api/v1/public/products')->json('data'))->pluck('id'));
        }
    }

    public function test_create_rejects_soft_deleted_dependencies(): void
    {
        $category = Category::factory()->create();

        $deletedSupplier = Supplier::factory()->create();
        app(SupplierService::class)->softDeleteSupplier($deletedSupplier);
        $this->storeProduct($deletedSupplier, $category)->assertUnprocessable()->assertJsonValidationErrors(['supplier_id']);

        $supplier = Supplier::factory()->create();

        $deletedCategory = Category::factory()->create();
        app(CategoryService::class)->softDeleteCategory($deletedCategory);
        $this->storeProduct($supplier, $deletedCategory)->assertUnprocessable()->assertJsonValidationErrors(['category_id']);

        // Child still active while its Parent is soft-deleted (state created directly).
        $deletedParent = Category::factory()->create(['deleted_at' => now()]);
        $activeChild = Category::factory()->create(['parent_id' => $deletedParent->id]);
        $this->storeProduct($supplier, $activeChild)->assertUnprocessable()->assertJsonValidationErrors(['category_id']);

        $this->assertSame(0, Product::withTrashed()->count());
    }

    public function test_create_queries_do_not_scale_with_existing_supplier_products(): void
    {
        $queryCount = function (int $existing): int {
            $supplier = Supplier::factory()->create();
            $category = Category::factory()->create();
            Product::factory()->count($existing)->create(['supplier_id' => $supplier->id, 'category_id' => $category->id]);
            app(SupplierService::class)->hideSupplier($supplier);

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->storeProduct($supplier, $category, ['is_visible' => '0'])->assertCreated();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        // Warm up token authentication, which is resolved once per test process.
        $queryCount(1);

        $this->assertSame($queryCount(2), $queryCount(8));
    }
}
