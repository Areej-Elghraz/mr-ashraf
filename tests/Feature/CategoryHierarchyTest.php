<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryHierarchyTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_service_expands_descendants_for_filtering()
    {
        $parent1 = Category::factory()->create();
        $child1 = Category::factory()->create(['parent_id' => $parent1->id]);
        $child2 = Category::factory()->create(['parent_id' => $parent1->id]);
        $grandchild1 = Category::factory()->create(['parent_id' => $child1->id]);

        $parent2 = Category::factory()->create();

        $service = app(CategoryService::class);
        $expandedIds = $service->getExpandedCategoryIds([$parent1->id]);

        $this->assertContains($parent1->id, $expandedIds);
        $this->assertContains($child1->id, $expandedIds);
        $this->assertContains($child2->id, $expandedIds);

        $this->assertNotContains($grandchild1->id, $expandedIds);
        $this->assertNotContains($parent2->id, $expandedIds);
    }
}
