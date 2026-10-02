<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeletionBlock;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Supplier/Category relationships serialized inside ProductResource must be prepared
 * for the same context as the Product response (never falling back to zero counts).
 */
class ProductRelationContextTest extends TestCase
{
    use RefreshDatabase;

    private function adminHeaders(): array
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    /**
     * Unverified Supplier S with:
     * - p1 eligible on Parent A
     * - p2 eligible on Child A1 (maps to Parent A)
     * - p3 eligible on Parent B
     * - p4 hidden, on Parent A
     * - p5 soft-deleted, on Parent B
     * - p6 on a hidden Parent-level Category
     * - p7 on a visible Child whose Parent is hidden (direct DB state)
     *
     * Public: products_count = 3, parent_categories_count = 2 (A, B)
     * Admin:  products_count = 6, parent_categories_count = 4 (A, B, Hidden, HiddenParent)
     */
    private function createSupplierFixture(): array
    {
        $supplier = Supplier::factory()->create(['is_visible' => true, 'is_verified' => false]);

        $parentA = Category::factory()->create(['is_visible' => true]);
        $childA1 = Category::factory()->create(['is_visible' => true, 'parent_id' => $parentA->id]);
        $parentB = Category::factory()->create(['is_visible' => true]);
        $hiddenCategory = Category::factory()->create(['is_visible' => false]);
        $hiddenParent = Category::factory()->create(['is_visible' => false]);
        $childOfHidden = Category::factory()->create(['is_visible' => true, 'parent_id' => $hiddenParent->id]);

        $make = fn (Category $category, array $attributes = []) => Product::factory()->create(array_merge([
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'is_visible' => true,
        ], $attributes));

        $p1 = $make($parentA);
        $make($childA1);
        $make($parentB);
        $make($parentA, ['is_visible' => false]);
        $make($parentB, ['deleted_at' => now()]);
        $make($hiddenCategory);
        $make($childOfHidden);

        // Another hidden Supplier's Product must never appear publicly.
        $hiddenSupplierProduct = Product::factory()->create([
            'supplier_id' => Supplier::factory()->create(['is_visible' => false])->id,
            'category_id' => $parentA->id,
            'is_visible' => true,
        ]);

        return compact('supplier', 'parentA', 'childA1', 'parentB', 'p1', 'hiddenSupplierProduct');
    }

    private function assertSupplierCounts(array $productRow, int $productsCount, int $parentCategoriesCount): void
    {
        $this->assertSame($productsCount, $productRow['supplier']['products_count']);
        $this->assertSame($parentCategoriesCount, $productRow['supplier']['parent_categories_count']);
    }

    public function test_public_product_index_nested_supplier_uses_public_counts(): void
    {
        ['hiddenSupplierProduct' => $hidden] = $this->createSupplierFixture();

        $rows = $this->getJson('/api/v1/public/products?includes[]=supplier')->assertOk()->json('data');

        $this->assertCount(3, $rows);
        $this->assertNotContains($hidden->id, collect($rows)->pluck('id'));

        foreach ($rows as $row) {
            $this->assertSupplierCounts($row, 3, 2);
        }
    }

    public function test_public_product_show_nested_supplier_uses_public_counts(): void
    {
        ['p1' => $p1] = $this->createSupplierFixture();

        $row = $this->getJson("/api/v1/public/products/{$p1->id}?includes[]=supplier")->assertOk()->json('data');

        $this->assertSupplierCounts($row, 3, 2);
    }

    public function test_public_category_products_collection_uses_public_supplier_counts(): void
    {
        $this->skipDisabledEndpoint();

        ['parentA' => $parentA] = $this->createSupplierFixture();

        $byCategory = $this->getJson("/api/v1/public/categories/{$parentA->id}/products?includes[]=supplier")
            ->assertOk()->json('data');
        $this->assertCount(2, $byCategory);
        foreach ($byCategory as $row) {
            $this->assertSupplierCounts($row, 3, 2);
        }
    }

    public function test_public_nested_product_collections_use_public_supplier_counts(): void
    {
        ['p1' => $p1] = $this->createSupplierFixture();

        $supplierOther = $this->getJson("/api/v1/public/products/{$p1->id}/supplier-other-products?includes[]=supplier")
            ->assertOk()->json('data');
        $this->assertNotEmpty($supplierOther);
        foreach ($supplierOther as $row) {
            $this->assertSupplierCounts($row, 3, 2);
        }
    }

    public function test_admin_product_index_and_show_nested_supplier_use_admin_counts(): void
    {
        ['supplier' => $supplier, 'p1' => $p1] = $this->createSupplierFixture();
        $headers = $this->adminHeaders();

        $rows = collect($this->withHeaders($headers)
            ->getJson('/api/v1/admin/products?includes[]=supplier&limit=16')
            ->assertOk()->json('data'))
            ->where('supplier.id', $supplier->id);

        $this->assertCount(6, $rows);
        foreach ($rows as $row) {
            $this->assertSupplierCounts($row, 6, 4);
        }

        $show = $this->withHeaders($headers)
            ->getJson("/api/v1/admin/products/{$p1->id}?includes[]=supplier")
            ->assertOk()->json('data');
        $this->assertSupplierCounts($show, 6, 4);
    }

    public function test_admin_trashed_products_nested_supplier_uses_provenance_aware_trashed_counts(): void
    {
        $supplier = Supplier::factory()->create();
        $parentA = Category::factory()->create();
        $parentB = Category::factory()->create();
        $childB1 = Category::factory()->create(['parent_id' => $parentB->id]);
        $parentC = Category::factory()->create();

        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentA->id]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childB1->id]);

        // Independently self-deleted before the Supplier cascade: it also receives Supplier provenance.
        $selfDeleted = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentA->id]);
        app(ProductService::class)->softDeleteProduct($selfDeleted);

        app(SupplierService::class)->softDeleteSupplier($supplier);

        // Soft-deleted Product of the same Supplier WITHOUT Supplier provenance (Category cause only).
        $foreign = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => $parentC->id,
            'deleted_at' => now(),
        ]);
        DeletionBlock::create([
            'blockable_type' => 'product',
            'blockable_id' => $foreign->id,
            'source_type' => 'category',
            'source_id' => $parentC->id,
        ]);

        $this->assertSame(2, DeletionBlock::where('blockable_type', 'product')->where('blockable_id', $selfDeleted->id)->count());

        $rows = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/v1/admin/products/trashed?includes[]=supplier')
            ->assertOk()->json('data');

        $this->assertCount(4, $rows);
        foreach ($rows as $row) {
            // Generic withTrashed counting would give 4 Products / 3 Parents.
            $this->assertSupplierCounts($row, 3, 2);
            $this->assertNotNull($row['supplier']['deleted_at']);
        }
    }

    public function test_admin_product_store_response_prepares_supplier_and_category(): void
    {
        Storage::fake('public');

        $supplier = Supplier::factory()->create();
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);

        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id, 'is_visible' => false]);
        Product::factory()->create(['category_id' => $child->id]);

        $response = $this->withHeaders($this->adminHeaders())->postJson('/api/v1/admin/products', [
            'name' => 'New Product',
            'price' => 100,
            'supplier_id' => $supplier->id,
            'category_id' => $parent->id,
            'images' => [['file' => UploadedFile::fake()->image('main.jpg'), 'is_primary' => true]],
        ])->assertCreated();

        // Supplier: hidden existing + new Product, one Parent group.
        $response->assertJsonPath('data.supplier.products_count', 2)
            ->assertJsonPath('data.supplier.parent_categories_count', 1)
            // Category (Admin): 2 direct + 1 on its Child, 1 Child.
            ->assertJsonPath('data.category.id', $parent->id)
            ->assertJsonPath('data.category.products_count', 3)
            ->assertJsonPath('data.category.children_count', 1);
    }

    public function test_admin_product_update_response_reflects_final_supplier_and_category(): void
    {
        $oldSupplier = Supplier::factory()->create();
        $newSupplier = Supplier::factory()->create();
        $oldCategory = Category::factory()->create();
        $newParent = Category::factory()->create();
        $newChild = Category::factory()->create(['parent_id' => $newParent->id]);

        $product = Product::factory()->create(['supplier_id' => $oldSupplier->id, 'category_id' => $oldCategory->id]);

        Product::factory()->create(['supplier_id' => $newSupplier->id, 'category_id' => $newParent->id, 'is_visible' => false]);
        Product::factory()->create(['supplier_id' => $newSupplier->id, 'category_id' => $newParent->id]);

        $response = $this->withHeaders($this->adminHeaders())->putJson("/api/v1/admin/products/{$product->id}", [
            'supplier_id' => $newSupplier->id,
            'category_id' => $newChild->id,
        ])->assertOk();

        // Final Supplier: 2 existing + moved Product; Parent groups: New Parent (direct + via Child) = 1.
        $response->assertJsonPath('data.supplier.id', $newSupplier->id)
            ->assertJsonPath('data.supplier.products_count', 3)
            ->assertJsonPath('data.supplier.parent_categories_count', 1)
            // Final Category is the Child: its own direct Products only, no children.
            ->assertJsonPath('data.category.id', $newChild->id)
            ->assertJsonPath('data.category.products_count', 1)
            ->assertJsonPath('data.category.children_count', 0)
            ->assertJsonPath('data.category.parent.id', $newParent->id)
            // Parent counts (Admin): 2 direct + 1 on Child.
            ->assertJsonPath('data.category.parent.products_count', 3)
            ->assertJsonPath('data.category.parent.children_count', 1);
    }

    public function test_nested_supplier_and_category_counts_do_not_add_per_product_queries(): void
    {
        $headers = $this->adminHeaders();

        $queryCountFor = function (int $products) use ($headers): int {
            Product::query()->forceDelete();

            Product::factory()->count($products)->create();

            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->withHeaders($headers)
                ->getJson('/api/v1/public/products?includes[]=supplier&includes[]=category&limit=16')
                ->assertOk()
                ->assertJsonCount($products, 'data');

            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $this->assertSame($queryCountFor(2), $queryCountFor(6));
    }
}
