<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryChildCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_child_counts(): void
    {
        $parent = Category::factory()->create(['name' => 'Parent A', 'is_visible' => true, 'parent_id' => null]);
        $child1 = Category::factory()->create(['name' => 'Child A1', 'is_visible' => true, 'parent_id' => $parent->id]);
        $child2 = Category::factory()->create(['name' => 'Child A2', 'is_visible' => true, 'parent_id' => $parent->id]);

        // Parent products = 3
        Product::factory()->count(3)->create(['category_id' => $parent->id, 'is_visible' => true]);
        // Child 1 products = 2
        Product::factory()->count(2)->create(['category_id' => $child1->id, 'is_visible' => true]);
        // Child 2 products = 5
        Product::factory()->count(5)->create(['category_id' => $child2->id, 'is_visible' => true]);

        $response = $this->getJson('/api/v1/public/categories?includes[]=children');
        $response->assertStatus(200);

        $data = collect($response->json('data'));
        $parentData = $data->firstWhere('id', $parent->id);

        $this->assertEquals(10, $parentData['products_count']);
        $this->assertEquals(2, $parentData['children_count']);

        $childrenData = collect($parentData['children']);
        $child1Data = $childrenData->firstWhere('id', $child1->id);
        $child2Data = $childrenData->firstWhere('id', $child2->id);

        $this->assertEquals(2, $child1Data['products_count']);
        $this->assertEquals(0, $child1Data['children_count']);
        $this->assertEquals(5, $child2Data['products_count']);
        $this->assertEquals(0, $child2Data['children_count']);
    }
}
