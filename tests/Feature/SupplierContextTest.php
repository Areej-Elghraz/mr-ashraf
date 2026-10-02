<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeletionBlock;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Tests\TestCase;

class SupplierContextTest extends TestCase
{
    use RefreshDatabase;

    private function adminHeaders(): array
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    /**
     * Supplier S with:
     * - eligible Product on Parent A
     * - hidden Product on Parent A
     * - Product on Child C1 whose Parent C is hidden through the lifecycle (cascade)
     * - soft-deleted Product on Parent D
     * Another Supplier owns two eligible Products on Parent A (global count check).
     */
    private function createMixedEligibilityFixture(): array
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $otherSupplier = Supplier::factory()->create(['is_visible' => true]);

        $parentA = Category::factory()->create(['is_visible' => true]);
        $parentC = Category::factory()->create(['is_visible' => true]);
        $childC1 = Category::factory()->create(['is_visible' => true, 'parent_id' => $parentC->id]);
        $parentD = Category::factory()->create(['is_visible' => true]);

        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentA->id, 'is_visible' => true]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentA->id, 'is_visible' => false]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childC1->id, 'is_visible' => true]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentD->id, 'is_visible' => true, 'deleted_at' => now()]);

        Product::factory()->count(2)->create(['supplier_id' => $otherSupplier->id, 'category_id' => $parentA->id, 'is_visible' => true]);

        app(CategoryService::class)->hideCategory($parentC);

        return compact('supplier', 'otherSupplier', 'parentA', 'parentC', 'childC1', 'parentD');
    }

    public function test_public_supplier_counts_and_categories_use_publicly_eligible_products(): void
    {
        ['supplier' => $supplier, 'parentA' => $parentA] = $this->createMixedEligibilityFixture();

        $index = $this->getJson('/api/v1/public/suppliers?includes[]=categories')->assertOk();
        $row = collect($index->json('data'))->firstWhere('id', $supplier->id);

        $this->assertSame(1, $row['products_count']);
        $this->assertSame(1, $row['parent_categories_count']);
        $this->assertSame([$parentA->id], collect($row['categories'])->pluck('id')->all());

        // Category counts inside Supplier categories are GLOBAL public counts (1 + 2), not Supplier-specific.
        $this->assertSame(3, $row['categories'][0]['products_count']);

        $show = $this->getJson("/api/v1/public/suppliers/{$supplier->id}?includes[]=categories")->assertOk();
        $show->assertJsonPath('data.products_count', 1)
            ->assertJsonPath('data.parent_categories_count', 1)
            ->assertJsonPath('data.categories.0.id', $parentA->id)
            ->assertJsonPath('data.categories.0.products_count', 3);
    }

    public function test_public_category_suppliers_counts_use_publicly_eligible_products(): void
    {
        $this->skipDisabledEndpoint();

        ['supplier' => $supplier, 'parentA' => $parentA] = $this->createMixedEligibilityFixture();

        $nested = $this->getJson("/api/v1/public/categories/{$parentA->id}/suppliers")->assertOk();
        $nestedRow = collect($nested->json('data'))->firstWhere('id', $supplier->id);
        $this->assertSame(1, $nestedRow['products_count']);
        $this->assertSame(1, $nestedRow['parent_categories_count']);
    }

    public function test_public_supplier_filters_ignore_products_that_are_not_publicly_eligible(): void
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $category = Category::factory()->create(['is_visible' => true, 'name' => 'Hidden Only Category']);

        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'is_visible' => false]);

        $this->getJson("/api/v1/public/suppliers?category_ids[]={$category->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total_count', 0);

        $this->getJson('/api/v1/public/suppliers?search=Hidden+Only')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Admin semantics still qualify the Supplier through the hidden, non-deleted Product.
        $this->withHeaders($this->adminHeaders())
            ->getJson("/api/v1/admin/suppliers?category_ids[]={$category->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_admin_supplier_counts_and_categories_include_hidden_non_deleted_products(): void
    {
        [
            'supplier' => $supplier,
            'parentA' => $parentA,
            'parentC' => $parentC,
        ] = $this->createMixedEligibilityFixture();

        $headers = $this->adminHeaders();

        $index = $this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?includes[]=categories')->assertOk();
        $row = collect($index->json('data'))->firstWhere('id', $supplier->id);

        $this->assertSame(3, $row['products_count']);
        $this->assertSame(2, $row['parent_categories_count']);
        $this->assertEqualsCanonicalizing([$parentA->id, $parentC->id], collect($row['categories'])->pluck('id')->all());

        // Global Admin count for Parent A: 2 from this Supplier + 2 from the other Supplier.
        $this->assertSame(4, collect($row['categories'])->firstWhere('id', $parentA->id)['products_count']);

        $this->withHeaders($headers)
            ->getJson("/api/v1/admin/suppliers/{$supplier->id}")
            ->assertOk()
            ->assertJsonPath('data.products_count', 3)
            ->assertJsonPath('data.parent_categories_count', 2);
    }

    public function test_supplier_derived_categories_are_distinct_parent_categories(): void
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $parent = Category::factory()->create(['is_visible' => true]);
        $childOne = Category::factory()->create(['is_visible' => true, 'parent_id' => $parent->id]);
        $childTwo = Category::factory()->create(['is_visible' => true, 'parent_id' => $parent->id]);

        foreach ([$parent, $childOne, $childTwo, $childTwo] as $category) {
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'is_visible' => true]);
        }

        $this->getJson("/api/v1/public/suppliers/{$supplier->id}?includes[]=categories")
            ->assertOk()
            ->assertJsonPath('data.parent_categories_count', 1)
            ->assertJsonCount(1, 'data.categories')
            ->assertJsonPath('data.categories.0.id', $parent->id);
    }

    /**
     * Soft-deleted Supplier whose Products were deleted through Supplier provenance.
     */
    private function createTrashedSupplierFixture(): array
    {
        $supplier = Supplier::factory()->create(['name' => 'Trash Target']);

        $parentA = Category::factory()->create(['name' => 'Alpha Parent']);
        $parentB = Category::factory()->create(['name' => 'Beta Parent']);
        $childB1 = Category::factory()->create(['name' => 'Beta Child', 'parent_id' => $parentB->id]);

        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentA->id]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentA->id]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childB1->id]);

        app(SupplierService::class)->softDeleteSupplier($supplier);

        return compact('supplier', 'parentA', 'parentB', 'childB1');
    }

    public function test_trashed_supplier_counts_use_supplier_deletion_provenance(): void
    {
        ['supplier' => $supplier] = $this->createTrashedSupplierFixture();

        $this->assertSame(3, DeletionBlock::where('blockable_type', 'product')
            ->where('source_type', 'supplier')
            ->where('source_id', $supplier->id)
            ->count());

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/v1/admin/suppliers/trashed')
            ->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $supplier->id);

        $this->assertSame(3, $row['products_count']);
        $this->assertSame(2, $row['parent_categories_count']);
        $response->assertJsonPath('meta.total_trashed', 1);
    }

    public function test_trashed_supplier_provenance_matches_blockable_and_source_by_type_and_id(): void
    {
        ['supplier' => $supplier, 'parentA' => $parentA] = $this->createTrashedSupplierFixture();

        // Soft-deleted Product of this Supplier whose only deletion cause is a Category
        // that happens to share the Supplier's numeric id. It must NOT count as Supplier provenance.
        $foreignCause = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => $parentA->id,
            'deleted_at' => now(),
        ]);
        DeletionBlock::create([
            'blockable_type' => 'product',
            'blockable_id' => $foreignCause->id,
            'source_type' => 'category',
            'source_id' => $supplier->id,
        ]);

        // Supplier-sourced block whose blockable is a Category row sharing the Product id must not match either.
        DeletionBlock::create([
            'blockable_type' => 'category',
            'blockable_id' => $foreignCause->id,
            'source_type' => 'supplier',
            'source_id' => $supplier->id,
        ]);

        $row = collect($this->withHeaders($this->adminHeaders())
            ->getJson('/api/v1/admin/suppliers/trashed')
            ->assertOk()
            ->json('data'))->firstWhere('id', $supplier->id);

        $this->assertSame(3, $row['products_count']);
    }

    public function test_trashed_supplier_filters_and_search_use_trashed_context(): void
    {
        ['supplier' => $supplier, 'parentB' => $parentB] = $this->createTrashedSupplierFixture();
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson("/api/v1/admin/suppliers/trashed?category_ids[]={$parentB->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $supplier->id);

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/suppliers/trashed?search=Beta+Child')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $supplier->id);
    }

    public function test_trashed_supplier_derived_categories_keep_soft_deleted_categories(): void
    {
        [
            'supplier' => $supplier,
            'parentA' => $parentA,
            'parentB' => $parentB,
        ] = $this->createTrashedSupplierFixture();

        // Overlapping cause: Parent B is deleted too, adding Category provenance to its Products.
        app(CategoryService::class)->softDeleteCategory($parentB);
        $this->assertSoftDeleted('categories', ['id' => $parentB->id]);

        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)
            ->getJson('/api/v1/admin/suppliers/trashed?includes[]=categories')
            ->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $supplier->id);

        $this->assertSame(3, $row['products_count']);
        $this->assertSame(2, $row['parent_categories_count']);
        $this->assertEqualsCanonicalizing([$parentA->id, $parentB->id], collect($row['categories'])->pluck('id')->all());

        $this->withHeaders($headers)
            ->getJson("/api/v1/admin/suppliers/trashed?category_ids[]={$parentB->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_supplier_scopes_reject_ambiguous_context_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Supplier::query()->applyIndexFilters(new Request, true);
    }
}
