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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Product Update reconciles dependency visibility provenance against the FINAL state,
 * and every writable is_visible (Product/Category/Supplier Store+Update) honours multipart "0"/"1".
 */
class ProductUpdateVisibilityTest extends TestCase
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
     * Multipart-style update (POST + _method=PUT, all values as strings).
     */
    private function multipartUpdate(string $uri, array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->post($uri, array_merge(['_method' => 'PUT'], $data));
    }

    private function updateProduct(Product $product, array $data): TestResponse
    {
        return $this->multipartUpdate("/api/v1/admin/products/{$product->id}", $data);
    }

    /**
     * @return array<int, string> sorted "source_type:source_id" causes on the model
     */
    private function sources(Model $model): array
    {
        return VisibilityBlock::where('blockable_type', $model->getMorphClass())
            ->where('blockable_id', $model->id)
            ->get()
            ->map(fn ($block) => "{$block->source_type}:{$block->source_id}")
            ->sort()
            ->values()
            ->all();
    }

    private function publicProductIds(): array
    {
        return collect($this->getJson('/api/v1/public/products')->json('data'))->pluck('id')->all();
    }

    private function hiddenSupplier(): Supplier
    {
        $supplier = Supplier::factory()->create();
        app(SupplierService::class)->hideSupplier($supplier);

        return $supplier;
    }

    private function hiddenCategory(array $attributes = []): Category
    {
        $category = Category::factory()->create($attributes);
        app(CategoryService::class)->hideCategory($category);

        return $category;
    }

    // ------------------------------------------------------------------ Supplier moves

    public function test_move_from_visible_to_hidden_supplier_inherits_new_supplier_cause(): void
    {
        $product = Product::factory()->create();
        $hiddenSupplier = $this->hiddenSupplier();

        $response = $this->updateProduct($product, ['supplier_id' => (string) $hiddenSupplier->id])->assertOk();

        $this->assertSame(["supplier:{$hiddenSupplier->id}"], $this->sources($product));
        $this->assertFalse($product->fresh()->is_visible);
        $response->assertJsonPath('data.is_visible', false)
            ->assertJsonPath('data.supplier.id', $hiddenSupplier->id)
            ->assertJsonPath('data.supplier.products_count', 1);

        $this->assertNotContains($product->id, $this->publicProductIds());
        $admin = collect($this->withHeaders($this->headers)->getJson('/api/v1/admin/products')->json('data'))->firstWhere('id', $product->id);
        $this->assertFalse($admin['is_visible']);
    }

    public function test_move_from_hidden_to_visible_supplier_removes_stale_cause(): void
    {
        $hiddenSupplier = $this->hiddenSupplier();
        $product = Product::factory()->create(['supplier_id' => $hiddenSupplier->id]);
        app(SupplierService::class)->hideSupplier($hiddenSupplier); // re-apply cause to the Product
        $visibleSupplier = Supplier::factory()->create();

        $this->updateProduct($product, ['supplier_id' => (string) $visibleSupplier->id])->assertOk();

        $this->assertSame([], $this->sources($product));
        $this->assertTrue($product->fresh()->is_visible);
        $this->assertContains($product->id, $this->publicProductIds());

        // Public Supplier count reflects the final state.
        $row = collect($this->getJson('/api/v1/public/suppliers')->json('data'))->firstWhere('id', $visibleSupplier->id);
        $this->assertSame(1, $row['products_count']);
    }

    public function test_move_between_hidden_suppliers_swaps_causes(): void
    {
        $oldSupplier = $this->hiddenSupplier();
        $product = Product::factory()->create(['supplier_id' => $oldSupplier->id]);
        app(SupplierService::class)->hideSupplier($oldSupplier);
        $newSupplier = $this->hiddenSupplier();

        $this->updateProduct($product, ['supplier_id' => (string) $newSupplier->id])->assertOk();

        $this->assertSame(["supplier:{$newSupplier->id}"], $this->sources($product));
        $this->assertFalse($product->fresh()->is_visible);
    }

    // ------------------------------------------------------------------ Category moves

    public function test_category_moves_between_visible_and_hidden_categories(): void
    {
        $visible = Category::factory()->create();
        $hidden = $this->hiddenCategory();
        $product = Product::factory()->create(['category_id' => $visible->id]);

        $this->updateProduct($product, ['category_id' => (string) $hidden->id])->assertOk();
        $this->assertSame(["category:{$hidden->id}"], $this->sources($product));
        $this->assertFalse($product->fresh()->is_visible);

        $this->updateProduct($product, ['category_id' => (string) $visible->id])->assertOk();
        $this->assertSame([], $this->sources($product));
        $this->assertTrue($product->fresh()->is_visible);
    }

    public function test_move_to_and_from_child_of_hidden_parent(): void
    {
        $visibleParent = Category::factory()->create();
        $hiddenParent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $hiddenParent->id]);
        app(CategoryService::class)->hideCategory($hiddenParent);

        $product = Product::factory()->create(['category_id' => $visibleParent->id]);

        $response = $this->updateProduct($product, ['category_id' => (string) $child->id])->assertOk();
        $this->assertSame(["category:{$hiddenParent->id}"], $this->sources($product));
        $response->assertJsonPath('data.category.id', $child->id)
            ->assertJsonPath('data.category.parent.id', $hiddenParent->id);

        $this->updateProduct($product, ['category_id' => (string) $visibleParent->id])->assertOk();
        $this->assertSame([], $this->sources($product));
        $this->assertTrue($product->fresh()->is_visible);
    }

    public function test_move_between_children_sharing_a_hidden_parent_keeps_the_shared_cause_once(): void
    {
        $parent = Category::factory()->create();
        $childOne = Category::factory()->create(['parent_id' => $parent->id]);
        $childTwo = Category::factory()->create(['parent_id' => $parent->id]);

        $product = Product::factory()->create(['category_id' => $childOne->id]);
        app(CategoryService::class)->hideCategory($parent);   // category:{parent} via cascade
        app(CategoryService::class)->hideCategory($childOne); // category:{childOne}
        $sharedBlockId = VisibilityBlock::where('blockable_type', 'product')->where('blockable_id', $product->id)
            ->where('source_type', 'category')->where('source_id', $parent->id)->value('id');

        $this->updateProduct($product, ['category_id' => (string) $childTwo->id])->assertOk();

        $this->assertSame(["category:{$parent->id}"], $this->sources($product));
        $this->assertFalse($product->fresh()->is_visible);

        // The still-applicable shared cause was never removed and re-added.
        $this->assertSame($sharedBlockId, VisibilityBlock::where('blockable_type', 'product')->where('blockable_id', $product->id)->value('id'));
    }

    // ------------------------------------------------------------------ Combined / self

    public function test_supplier_and_category_change_in_one_update(): void
    {
        $oldSupplier = $this->hiddenSupplier();
        $product = Product::factory()->create(['supplier_id' => $oldSupplier->id]);
        app(SupplierService::class)->hideSupplier($oldSupplier);

        $newSupplier = Supplier::factory()->create();
        $hiddenCategory = $this->hiddenCategory();

        $this->updateProduct($product, [
            'supplier_id' => (string) $newSupplier->id,
            'category_id' => (string) $hiddenCategory->id,
        ])->assertOk();

        $this->assertSame(["category:{$hiddenCategory->id}"], $this->sources($product));
        $this->assertFalse($product->fresh()->is_visible);
    }

    public function test_supplier_category_and_visibility_change_in_one_update_uses_final_state(): void
    {
        $oldSupplier = $this->hiddenSupplier();
        $product = Product::factory()->create(['supplier_id' => $oldSupplier->id]);
        app(SupplierService::class)->hideSupplier($oldSupplier);
        app(ProductService::class)->hideProduct($product);
        $this->assertSame(["product:{$product->id}", "supplier:{$oldSupplier->id}"], $this->sources($product));

        $newSupplier = Supplier::factory()->create();
        $hiddenCategory = $this->hiddenCategory();

        $this->updateProduct($product, [
            'supplier_id' => (string) $newSupplier->id,
            'category_id' => (string) $hiddenCategory->id,
            'is_visible' => '1',
        ])->assertOk()->assertJsonPath('data.is_visible', false);

        $this->assertSame(["category:{$hiddenCategory->id}"], $this->sources($product));
    }

    public function test_self_cause_survives_dependency_move_and_is_toggled_independently(): void
    {
        $product = Product::factory()->create();
        app(ProductService::class)->hideProduct($product);
        $hiddenSupplier = $this->hiddenSupplier();

        // is_visible omitted: self intent preserved while the Supplier cause is inherited.
        $this->updateProduct($product, ['supplier_id' => (string) $hiddenSupplier->id])->assertOk();
        $this->assertSame(["product:{$product->id}", "supplier:{$hiddenSupplier->id}"], $this->sources($product));

        // is_visible=1 removes only the self cause.
        $this->updateProduct($product, ['is_visible' => '1'])->assertOk()->assertJsonPath('data.is_visible', false);
        $this->assertSame(["supplier:{$hiddenSupplier->id}"], $this->sources($product));

        // is_visible=0 adds the self cause back, external cause preserved.
        $this->updateProduct($product, ['is_visible' => '0'])->assertOk();
        $this->assertSame(["product:{$product->id}", "supplier:{$hiddenSupplier->id}"], $this->sources($product));

        // Empty (null) is_visible is treated as omitted.
        $this->updateProduct($product, ['is_visible' => '', 'name' => 'Renamed'])->assertOk();
        $this->assertSame(["product:{$product->id}", "supplier:{$hiddenSupplier->id}"], $this->sources($product));
    }

    public function test_noop_dependency_values_do_not_churn_provenance(): void
    {
        $supplier = $this->hiddenSupplier();
        $product = Product::factory()->create(['supplier_id' => $supplier->id]);
        app(SupplierService::class)->hideSupplier($supplier);
        app(ProductService::class)->hideProduct($product);

        $before = VisibilityBlock::where('blockable_type', 'product')->where('blockable_id', $product->id)->orderBy('id')->pluck('id')->all();

        $this->updateProduct($product, [
            'supplier_id' => (string) $supplier->id,
            'category_id' => (string) $product->category_id,
            'is_visible' => '0',
        ])->assertOk();

        $after = VisibilityBlock::where('blockable_type', 'product')->where('blockable_id', $product->id)->orderBy('id')->pluck('id')->all();
        $this->assertSame($before, $after);
        $this->assertCount(2, $after);
    }

    public function test_update_rejects_soft_deleted_dependencies(): void
    {
        $product = Product::factory()->create();

        $deletedSupplier = Supplier::factory()->create();
        app(SupplierService::class)->softDeleteSupplier($deletedSupplier);
        $this->updateProduct($product, ['supplier_id' => (string) $deletedSupplier->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['supplier_id']);

        $deletedCategory = Category::factory()->create();
        app(CategoryService::class)->softDeleteCategory($deletedCategory);
        $this->updateProduct($product, ['category_id' => (string) $deletedCategory->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id']);

        $deletedParent = Category::factory()->create(['deleted_at' => now()]);
        $activeChild = Category::factory()->create(['parent_id' => $deletedParent->id]);
        $this->updateProduct($product, ['category_id' => (string) $activeChild->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id']);

        $this->assertSame($product->category_id, $product->fresh()->category_id);
        $this->assertSame($product->supplier_id, $product->fresh()->supplier_id);
    }

    // ------------------------------------------------------------------ Multipart booleans: Category & Supplier

    public function test_category_store_and_update_honour_multipart_is_visible(): void
    {
        $stored = $this->withHeaders($this->headers)->post('/api/v1/admin/categories', [
            'name' => 'Hidden On Create',
            'image' => UploadedFile::fake()->image('c.jpg'),
            'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
            'is_visible' => '0',
        ])->assertCreated();
        $created = Category::findOrFail($stored->json('data.id'));
        $this->assertSame(["category:{$created->id}"], $this->sources($created));

        $category = Category::factory()->create(['image' => 'categories/x.jpg']);

        $this->multipartUpdate("/api/v1/admin/categories/{$category->id}", ['is_visible' => '0'])
            ->assertOk()->assertJsonPath('data.is_visible', false);
        $this->assertSame(["category:{$category->id}"], $this->sources($category));

        // Omitted preserves the self intent.
        $this->multipartUpdate("/api/v1/admin/categories/{$category->id}", ['name' => 'Renamed'])->assertOk();
        $this->assertSame(["category:{$category->id}"], $this->sources($category));

        $this->multipartUpdate("/api/v1/admin/categories/{$category->id}", ['is_visible' => '1'])
            ->assertOk()->assertJsonPath('data.is_visible', true);
        $this->assertSame([], $this->sources($category));
    }

    public function test_supplier_store_and_update_honour_multipart_is_visible(): void
    {
        $stored = $this->withHeaders($this->headers)->post('/api/v1/admin/suppliers', [
            'manager' => 'M',
            'name' => 'Hidden Supplier',
            'description' => 'Hidden supplier description',
            'phone' => '0100',
            'whatsapp' => '0111',
            'logo' => UploadedFile::fake()->image('l.jpg'),
            'cover' => UploadedFile::fake()->image('c.jpg'),
            'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
            'is_visible' => '0',
        ])->assertCreated();
        $created = Supplier::findOrFail($stored->json('data.id'));
        $this->assertSame(["supplier:{$created->id}"], $this->sources($created));

        $supplier = Supplier::factory()->create();

        $this->multipartUpdate("/api/v1/admin/suppliers/{$supplier->id}", ['is_visible' => '0'])
            ->assertOk()->assertJsonPath('data.is_visible', false);
        $this->assertSame(["supplier:{$supplier->id}"], $this->sources($supplier));

        $this->multipartUpdate("/api/v1/admin/suppliers/{$supplier->id}", ['name' => 'Renamed'])->assertOk();
        $this->assertSame(["supplier:{$supplier->id}"], $this->sources($supplier));

        $this->multipartUpdate("/api/v1/admin/suppliers/{$supplier->id}", ['is_visible' => '1'])
            ->assertOk()->assertJsonPath('data.is_visible', true);
        $this->assertSame([], $this->sources($supplier));
    }

    // ------------------------------------------------------------------ Performance

    public function test_reconciliation_queries_do_not_scale_with_related_products(): void
    {
        $queryCount = function (int $others): int {
            $product = Product::factory()->create();
            $target = $this->hiddenSupplier();
            Product::factory()->count($others)->create(['supplier_id' => $target->id]);
            app(SupplierService::class)->hideSupplier($target);

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->updateProduct($product, ['supplier_id' => (string) $target->id])->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        // Warm up token authentication, which is resolved once per test process.
        $queryCount(1);

        $this->assertSame($queryCount(2), $queryCount(8));
    }
}
