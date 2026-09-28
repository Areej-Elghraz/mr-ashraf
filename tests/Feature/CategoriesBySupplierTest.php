<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoriesBySupplierTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_by_supplier_returns_unique_parents(): void
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);

        $parentA = Category::factory()->create(['name' => 'Parent A', 'is_visible' => true, 'parent_id' => null]);
        $childA1 = Category::factory()->create(['name' => 'Child A1', 'is_visible' => true, 'parent_id' => $parentA->id]);
        $childA2 = Category::factory()->create(['name' => 'Child A2', 'is_visible' => true, 'parent_id' => $parentA->id]);

        $parentB = Category::factory()->create(['name' => 'Parent B', 'is_visible' => true, 'parent_id' => null]);
        $childB1 = Category::factory()->create(['name' => 'Child B1', 'is_visible' => true, 'parent_id' => $parentB->id]);

        // Product 1 -> Parent A
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentA->id, 'is_visible' => true]);
        // Product 2 -> Child A1
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childA1->id, 'is_visible' => true]);
        // Product 3 -> Child A2
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childA2->id, 'is_visible' => true]);
        // Product 4 & 5 -> Child B1
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childB1->id, 'is_visible' => true]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childB1->id, 'is_visible' => true]);

        $response = $this->getJson("/api/v1/public/suppliers/{$supplier->id}/categories");

        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertCount(2, $data);

        $names = collect($data)->pluck('name')->toArray();
        $this->assertContains('Parent A', $names);
        $this->assertContains('Parent B', $names);
    }
}
