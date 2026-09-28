<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression tests for the canonical Product::publiclyEligible() scope.
 *
 * Invalid Parent/Child states are created directly (not through lifecycle cascades)
 * so the scope itself must check the actual Parent row.
 */
class PublicEligibilityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $parent
     * @param  array<string, mixed>  $child
     * @param  array<string, mixed>  $supplier
     * @param  array<string, mixed>  $product
     * @return array{parent: Category, child: Category, supplier: Supplier, product: Product}
     */
    private function createChildProduct(array $parent = [], array $child = [], array $supplier = [], array $product = []): array
    {
        $parentCategory = Category::factory()->create(array_merge(['is_visible' => true], $parent));
        $childCategory = Category::factory()->create(array_merge(['is_visible' => true, 'parent_id' => $parentCategory->id], $child));
        $productSupplier = Supplier::factory()->create(array_merge(['is_visible' => true], $supplier));

        $childProduct = Product::factory()->create(array_merge([
            'supplier_id' => $productSupplier->id,
            'category_id' => $childCategory->id,
            'is_visible' => true,
        ], $product));

        return [
            'parent' => $parentCategory,
            'child' => $childCategory,
            'supplier' => $productSupplier,
            'product' => $childProduct,
        ];
    }

    private function isPubliclyEligible(Product $product): bool
    {
        return Product::query()->publiclyEligible()->whereKey($product->id)->exists();
    }

    public function test_product_under_visible_parent_and_child_is_eligible(): void
    {
        ['product' => $product] = $this->createChildProduct();

        $this->assertTrue($this->isPubliclyEligible($product));
    }

    public function test_product_under_hidden_parent_with_visible_child_is_not_eligible(): void
    {
        ['child' => $child, 'product' => $product] = $this->createChildProduct(parent: ['is_visible' => false]);

        $this->assertTrue($child->fresh()->is_visible);
        $this->assertFalse($this->isPubliclyEligible($product));
    }

    public function test_product_under_soft_deleted_parent_with_active_child_is_not_eligible(): void
    {
        ['child' => $child, 'product' => $product] = $this->createChildProduct(parent: ['deleted_at' => now()]);

        $this->assertFalse($child->fresh()->trashed());
        $this->assertFalse($this->isPubliclyEligible($product));
    }

    public function test_product_under_hidden_child_is_not_eligible(): void
    {
        ['product' => $product] = $this->createChildProduct(child: ['is_visible' => false]);

        $this->assertFalse($this->isPubliclyEligible($product));
    }

    public function test_product_of_hidden_supplier_is_not_eligible(): void
    {
        ['product' => $product] = $this->createChildProduct(supplier: ['is_visible' => false]);

        $this->assertFalse($this->isPubliclyEligible($product));
    }

    public function test_hidden_product_is_not_eligible(): void
    {
        ['product' => $product] = $this->createChildProduct(product: ['is_visible' => false]);

        $this->assertFalse($this->isPubliclyEligible($product));
    }

    public function test_unverified_supplier_does_not_affect_eligibility(): void
    {
        ['product' => $product] = $this->createChildProduct(supplier: ['is_verified' => false]);

        $this->assertTrue($this->isPubliclyEligible($product));
    }

    public function test_product_on_visible_parent_category_is_eligible(): void
    {
        $parent = Category::factory()->create(['is_visible' => true]);
        $product = Product::factory()->create(['category_id' => $parent->id, 'is_visible' => true]);

        $this->assertTrue($this->isPubliclyEligible($product));
    }

    public function test_public_product_endpoints_exclude_products_under_ineligible_parent(): void
    {
        [
            'supplier' => $supplier,
            'product' => $blocked,
        ] = $this->createChildProduct(parent: ['is_visible' => false]);

        $eligible = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => Category::factory()->create(['is_visible' => true])->id,
            'is_visible' => true,
        ]);

        $index = $this->getJson('/api/v1/public/products')->assertOk();
        $this->assertSame([$eligible->id], collect($index->json('data'))->pluck('id')->all());
        $index->assertJsonPath('meta.total_count', 1);

        $this->getJson("/api/v1/public/products/{$blocked->id}")->assertNotFound();

        $nested = $this->getJson("/api/v1/public/suppliers/{$supplier->id}/products")->assertOk();
        $this->assertSame([$eligible->id], collect($nested->json('data'))->pluck('id')->all());
    }

    public function test_public_supplier_counts_ignore_products_under_ineligible_parent(): void
    {
        ['supplier' => $supplier, 'parent' => $hiddenParent] = $this->createChildProduct(parent: ['is_visible' => false]);

        // Soft-deleted Parent with an active Child, same Supplier.
        $this->createChildProductForSupplier($supplier, ['deleted_at' => now()]);

        $row = collect($this->getJson('/api/v1/public/suppliers')->assertOk()->json('data'))
            ->firstWhere('id', $supplier->id);

        $this->assertSame(0, $row['products_count']);
        $this->assertSame(0, $row['parent_categories_count']);

        $this->getJson("/api/v1/public/suppliers?category_ids[]={$hiddenParent->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_child_under_ineligible_parent_is_not_exposed_by_public_category_endpoints(): void
    {
        ['child' => $child] = $this->createChildProduct(parent: ['is_visible' => false]);

        // The Child itself is not publicly eligible (Category eligibility), so it is never exposed.
        $this->getJson("/api/v1/public/categories/{$child->id}")->assertNotFound();

        $this->assertNotContains(
            $child->id,
            collect($this->getJson('/api/v1/public/categories')->assertOk()->json('data'))->pluck('id')
        );
    }

    private function createChildProductForSupplier(Supplier $supplier, array $parent): void
    {
        $parentCategory = Category::factory()->create(array_merge(['is_visible' => true], $parent));
        $childCategory = Category::factory()->create(['is_visible' => true, 'parent_id' => $parentCategory->id]);

        Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => $childCategory->id,
            'is_visible' => true,
        ]);
    }
}
