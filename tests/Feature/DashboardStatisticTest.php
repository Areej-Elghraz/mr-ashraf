<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardStatisticTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_statistics()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        Supplier::query()->forceDelete();
        Product::query()->forceDelete();
        Category::query()->forceDelete();

        Supplier::factory()->count(2)->create(['is_verified' => false, 'is_visible' => false]);
        Supplier::factory()->count(3)->create(['is_verified' => true, 'is_visible' => true]);
        // Soft deleted supplier shouldn't count
        Supplier::factory()->create(['deleted_at' => now()]);

        // Parent A has 2 direct products (1 hidden), 1 child with 1 product
        $parentA = Category::factory()->create(['is_visible' => false]); // Hidden parent
        $childA = Category::factory()->create(['parent_id' => $parentA->id, 'is_visible' => true]);

        // Parent B has 1 direct product
        $parentB = Category::factory()->create(['is_visible' => true]);
        // Soft deleted category shouldn't count
        Category::factory()->create(['deleted_at' => now()]);

        // Parent C has no products, but updated_at is newer
        $parentC = Category::factory()->create(['updated_at' => now()->addDay()]);

        $supplier = Supplier::first();
        Product::factory()->count(1)->create(['category_id' => $parentA->id, 'supplier_id' => $supplier->id, 'is_visible' => true]);
        Product::factory()->count(1)->create(['category_id' => $parentA->id, 'supplier_id' => $supplier->id, 'is_visible' => false]); // Hidden product
        Product::factory()->count(1)->create(['category_id' => $childA->id, 'supplier_id' => $supplier->id, 'is_visible' => true]);
        Product::factory()->count(1)->create(['category_id' => $parentB->id, 'supplier_id' => $supplier->id, 'is_visible' => true]);

        // Soft deleted product shouldn't count
        Product::factory()->create(['category_id' => $parentB->id, 'supplier_id' => $supplier->id, 'deleted_at' => now()]);

        // Product Stats specific test
        // 1. Current Featured
        Product::factory()->create(['category_id' => $parentB->id, 'supplier_id' => $supplier->id, 'featured_from' => now()->subDay(), 'featured_until' => now()->addDays(5)]);
        // 2. Scheduled Future
        Product::factory()->create(['category_id' => $parentB->id, 'supplier_id' => $supplier->id, 'featured_from' => now()->addDays(2), 'featured_until' => now()->addDays(5)]);
        // 3. Expired
        Product::factory()->create(['category_id' => $parentB->id, 'supplier_id' => $supplier->id, 'featured_from' => now()->subDays(5), 'featured_until' => now()->subDays(1)]);
        // 4. Manually Cancelled
        Product::factory()->create(['category_id' => $parentB->id, 'supplier_id' => $supplier->id, 'featured_from' => now()->subDay(), 'featured_until' => now()->addDays(5), 'featured_cancelled_at' => now()->subHour()]);

        // 5. Old Product (not new)
        Product::factory()->create(['category_id' => $parentB->id, 'supplier_id' => $supplier->id, 'created_at' => now()->subDays(5)]);
        // 6. New Product (within 72 hours)
        Product::factory()->create(['category_id' => $parentB->id, 'supplier_id' => $supplier->id, 'created_at' => now()->subHours(70)]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson('/api/v1/admin/dashboard/statistics');

        $expectedSuppliers = 5; // 2 hidden + 3 visible (soft deleted excluded)
        $expectedVerified = 3;
        $expectedParents = 3; // parentA (hidden), parentB, parentC (soft deleted excluded)
        $expectedChildren = 1; // childA
        $expectedCategories = 4;

        $expectedTotalProducts = 10; // 4 initially created (1 hidden) + 6 created here. (Soft deleted is 1 excluded).
        $expectedFeatured = 1; // Only the first one is current featured
        // created_at defaults to now() for all factories except the explicitly old one.
        // So 4 initially created + 1 current featured + 1 scheduled + 1 expired + 1 cancelled + 1 explicitly new (70h) = 9
        $expectedNewProducts = 9;

        $response->assertStatus(200)
            ->assertJsonPath('data.total_suppliers', $expectedSuppliers)
            ->assertJsonPath('data.verified_suppliers', $expectedVerified)
            ->assertJsonPath('data.total_parent_categories', $expectedParents)
            ->assertJsonPath('data.total_child_categories', $expectedChildren)
            ->assertJsonPath('data.total_categories', $expectedCategories)
            ->assertJsonPath('data.top_growing_categories.id', $parentB->id)
            ->assertJsonPath('data.top_growing_categories.effective_products_count', 7)
            ->assertJsonPath('data.total_products', $expectedTotalProducts)
            ->assertJsonPath('data.featured_products', $expectedFeatured)
            ->assertJsonPath('data.new_products', $expectedNewProducts);
    }
}
