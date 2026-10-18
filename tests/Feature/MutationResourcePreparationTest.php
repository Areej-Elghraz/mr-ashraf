<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Category/Supplier mutation and action responses must serialize counts prepared in the
 * ADMIN context (never Resource fallback zeros).
 */
class MutationResourcePreparationTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}"];
    }

    /**
     * Parent P (with image) and two direct Children (C2 hidden).
     * Products: 2 direct on P (one hidden), 1 on C1, 1 on C2, plus 1 soft-deleted on P (never counted).
     *
     * Admin: P children_count = 2, products_count = 4; C1 products_count = 1.
     */
    private function createCategoryFixture(): array
    {
        $parent = Category::factory()->create(['image' => 'categories/parent.jpg']);
        $childOne = Category::factory()->create(['parent_id' => $parent->id]);
        $childTwo = Category::factory()->create(['parent_id' => $parent->id, 'is_visible' => false]);

        Product::factory()->create(['category_id' => $parent->id]);
        Product::factory()->create(['category_id' => $parent->id, 'is_visible' => false]);
        Product::factory()->create(['category_id' => $childOne->id]);
        Product::factory()->create(['category_id' => $childTwo->id]);

        // Self soft-deleted through the lifecycle: keeps its own cause across Category restore.
        app(ProductService::class)->softDeleteProduct(Product::factory()->create(['category_id' => $parent->id]));

        return [$parent, $childOne, $childTwo];
    }

    // ------------------------------------------------------------------ Category

    public function test_category_store_child_returns_prepared_child_and_parent(): void
    {
        [$parent] = $this->createCategoryFixture();

        $this->withHeaders($this->headers)
            ->postJson('/api/v1/admin/categories', ['name' => 'New Child', 'parent_id' => $parent->id])
            ->assertCreated()
            ->assertJsonPath('data.children_count', 0)
            ->assertJsonPath('data.products_count', 0)
            ->assertJsonPath('data.parent.id', $parent->id)
            ->assertJsonPath('data.parent.children_count', 3)
            ->assertJsonPath('data.parent.products_count', 4);
    }

    public function test_category_store_parent_does_not_add_a_parent_key(): void
    {
        Storage::fake('public');

        $response = $this->withHeaders($this->headers)
            ->post('/api/v1/admin/categories', [
                'name' => 'New Parent',
                'image' => UploadedFile::fake()->image('parent.jpg'),
                'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertArrayNotHasKey('parent', $response->json('data'));
    }

    public function test_category_update_of_parent_and_child_returns_final_prepared_counts(): void
    {
        [$parent, $childOne] = $this->createCategoryFixture();

        $this->withHeaders($this->headers)
            ->putJson("/api/v1/admin/categories/{$parent->id}", ['name' => 'Renamed Parent'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Parent')
            ->assertJsonPath('data.children_count', 2)
            ->assertJsonPath('data.products_count', 4);

        $this->withHeaders($this->headers)
            ->putJson("/api/v1/admin/categories/{$childOne->id}", ['name' => 'Renamed Child'])
            ->assertOk()
            ->assertJsonPath('data.children_count', 0)
            ->assertJsonPath('data.products_count', 1)
            ->assertJsonPath('data.parent.id', $parent->id)
            ->assertJsonPath('data.parent.products_count', 4);
    }

    public function test_category_reparent_returns_final_child_and_new_parent_counts(): void
    {
        [$oldParent, $childOne] = $this->createCategoryFixture();
        Product::factory()->count(2)->create(['category_id' => $childOne->id]);

        $newParent = Category::factory()->create(['image' => 'categories/new.jpg']);
        Product::factory()->count(2)->create(['category_id' => $newParent->id]);

        $this->withHeaders($this->headers)
            ->putJson("/api/v1/admin/categories/{$childOne->id}", ['parent_id' => $newParent->id])
            ->assertOk()
            ->assertJsonPath('data.products_count', 3)
            ->assertJsonPath('data.parent.id', $newParent->id)
            ->assertJsonPath('data.parent.children_count', 1)
            ->assertJsonPath('data.parent.products_count', 5);

        // The old Parent reflects the move in its own Admin responses.
        $this->withHeaders($this->headers)
            ->getJson("/api/v1/admin/categories/{$oldParent->id}")
            ->assertJsonPath('data.children_count', 1)
            ->assertJsonPath('data.products_count', 3);
    }

    public function test_category_child_to_parent_conversion_returns_final_parent_counts(): void
    {
        [, $childOne] = $this->createCategoryFixture();
        $childOne->update(['image' => 'categories/child.jpg', 'catalog_cover' => 'categories/catalog_covers/child.jpg']);
        Product::factory()->count(2)->create(['category_id' => $childOne->id]);

        $response = $this->withHeaders($this->headers)
            ->putJson("/api/v1/admin/categories/{$childOne->id}", ['parent_id' => null])
            ->assertOk()
            ->assertJsonPath('data.children_count', 0)
            ->assertJsonPath('data.products_count', 3);

        $this->assertArrayNotHasKey('parent', $response->json('data'));
    }

    public function test_category_hide_show_and_restore_return_admin_counts(): void
    {
        [$parent] = $this->createCategoryFixture();

        $this->withHeaders($this->headers)
            ->postJson("/api/v1/admin/categories/{$parent->id}/hide")
            ->assertOk()
            ->assertJsonPath('data.is_visible', false)
            ->assertJsonPath('data.children_count', 2)
            ->assertJsonPath('data.products_count', 4);

        $this->withHeaders($this->headers)
            ->postJson("/api/v1/admin/categories/{$parent->id}/show")
            ->assertOk()
            ->assertJsonPath('data.is_visible', true)
            ->assertJsonPath('data.children_count', 2)
            ->assertJsonPath('data.products_count', 4);

        $this->withHeaders($this->headers)
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", ['confirm' => true])
            ->assertOk();

        $this->withHeaders($this->headers)
            ->postJson("/api/v1/admin/categories/{$parent->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.deleted_at', null)
            ->assertJsonPath('data.children_count', 2)
            ->assertJsonPath('data.products_count', 4);
    }

    // ------------------------------------------------------------------ Supplier

    /**
     * Supplier S: p1 on Parent A, p2 hidden on Child A1, p3 on Parent B,
     * p4 self soft-deleted on Parent C (never counted in Admin active).
     *
     * Admin: products_count = 3, parent_categories_count = 2 (A, B).
     */
    private function createSupplierFixture(): Supplier
    {
        $supplier = Supplier::factory()->create();
        $supplier->contacts()->create(['type' => 'phone', 'value' => '0100']);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => '0111']);

        $parentA = Category::factory()->create();
        $childA1 = Category::factory()->create(['parent_id' => $parentA->id]);
        $parentB = Category::factory()->create();
        $parentC = Category::factory()->create();

        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentA->id]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childA1->id, 'is_visible' => false]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentB->id]);

        $deleted = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentC->id]);
        app(ProductService::class)->softDeleteProduct($deleted);

        return $supplier;
    }

    private function assertSupplierAdminCounts($response): void
    {
        $response->assertOk()
            ->assertJsonPath('data.products_count', 3)
            ->assertJsonPath('data.parent_categories_count', 2)
            ->assertJsonPath('data.phone', '0100')
            ->assertJsonPath('data.whatsapp', '0111');
    }

    public function test_supplier_store_returns_prepared_resource_with_contacts(): void
    {
        Storage::fake('public');

        $this->withHeaders($this->headers)
            ->post('/api/v1/admin/suppliers', [
                'manager' => 'Manager',
                'name' => 'Showroom',
                'description' => 'Showroom description',
                'phone' => '0100',
                'whatsapp' => '0111',
                'logo' => UploadedFile::fake()->image('logo.jpg'),
                'cover' => UploadedFile::fake()->image('cover.jpg'),
                'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.phone', '0100')
            ->assertJsonPath('data.whatsapp', '0111')
            ->assertJsonPath('data.products_count', 0)
            ->assertJsonPath('data.parent_categories_count', 0);
    }

    public function test_supplier_update_returns_admin_counts(): void
    {
        $supplier = $this->createSupplierFixture();

        $this->assertSupplierAdminCounts(
            $this->withHeaders($this->headers)->putJson("/api/v1/admin/suppliers/{$supplier->id}", ['name' => 'Renamed'])
        );

        // Contact update is reflected in the final state.
        $this->withHeaders($this->headers)
            ->putJson("/api/v1/admin/suppliers/{$supplier->id}", ['phone' => '0122'])
            ->assertOk()
            ->assertJsonPath('data.phone', '0122')
            ->assertJsonPath('data.products_count', 3);
    }

    public function test_supplier_hide_show_verify_and_unverify_return_admin_counts(): void
    {
        $supplier = $this->createSupplierFixture();

        foreach (['hide', 'show', 'verify', 'unverify'] as $action) {
            $this->assertSupplierAdminCounts(
                $this->withHeaders($this->headers)->postJson("/api/v1/admin/suppliers/{$supplier->id}/{$action}")
            );
        }
    }

    public function test_supplier_restore_returns_admin_counts_after_lifecycle_restoration(): void
    {
        $supplier = $this->createSupplierFixture();

        $this->withHeaders($this->headers)
            ->deleteJson("/api/v1/admin/suppliers/{$supplier->id}", ['confirm' => true])
            ->assertOk();

        // The self-deleted Product keeps its own deletion cause and stays deleted.
        $response = $this->withHeaders($this->headers)->postJson("/api/v1/admin/suppliers/{$supplier->id}/restore");

        $this->assertSupplierAdminCounts($response);
        $response->assertJsonPath('data.deleted_at', null);
    }

    // ------------------------------------------------------------------ Performance

    public function test_prepared_action_responses_do_not_scale_queries_with_related_records(): void
    {
        $queryCount = function (int $products): int {
            $supplier = Supplier::factory()->create();
            $category = Category::factory()->create(['image' => 'categories/p.jpg']);
            Product::factory()->count($products)->create(['supplier_id' => $supplier->id, 'category_id' => $category->id]);

            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->withHeaders($this->headers)->postJson("/api/v1/admin/suppliers/{$supplier->id}/verify")
                ->assertJsonPath('data.products_count', $products);
            $this->withHeaders($this->headers)->putJson("/api/v1/admin/categories/{$category->id}", ['name' => 'X'])
                ->assertJsonPath('data.products_count', $products);

            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        // Warm up token authentication, which is resolved once per test process.
        $queryCount(1);

        $this->assertSame($queryCount(2), $queryCount(8));
    }
}
