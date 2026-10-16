<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VisibilityBlock;
use App\Services\CategoryService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class CategoryContextTest extends TestCase
{
    use RefreshDatabase;

    private function adminHeaders(): array
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    private function publicCategoryIds(string $query = ''): array
    {
        return collect($this->getJson('/api/v1/public/categories'.$query)->assertOk()->json('data'))
            ->pluck('id')
            ->all();
    }

    private function visibilitySources(Category|Product $model): array
    {
        return VisibilityBlock::where('blockable_type', $model->getMorphClass())
            ->where('blockable_id', $model->id)
            ->get()
            ->map(fn ($block) => "{$block->source_type}:{$block->source_id}")
            ->sort()
            ->values()
            ->all();
    }

    // ---------------------------------------------------------------- Eligibility

    public function test_public_category_eligibility_requires_eligible_parent(): void
    {
        $visibleParent = Category::factory()->create(['is_visible' => true]);
        $visibleChild = Category::factory()->create(['is_visible' => true, 'parent_id' => $visibleParent->id]);

        // Invalid states created directly (not through lifecycle cascades).
        $hiddenParent = Category::factory()->create(['is_visible' => false]);
        $childOfHidden = Category::factory()->create(['is_visible' => true, 'parent_id' => $hiddenParent->id]);
        $deletedParent = Category::factory()->create(['is_visible' => true, 'deleted_at' => now()]);
        $childOfDeleted = Category::factory()->create(['is_visible' => true, 'parent_id' => $deletedParent->id]);
        foreach ([$visibleChild, $childOfHidden, $childOfDeleted] as $category) {
            Product::factory()->create(['category_id' => $category->id]);
        }

        $ids = $this->publicCategoryIds();

        $this->assertContains($visibleParent->id, $ids);
        $this->assertContains($visibleChild->id, $ids);
        $this->assertNotContains($childOfHidden->id, $ids);
        $this->assertNotContains($childOfDeleted->id, $ids);

        $this->assertSame([], $this->publicCategoryIds("?parent_id={$hiddenParent->id}"));

        $this->getJson("/api/v1/public/categories/{$visibleChild->id}")->assertOk();
        $this->getJson("/api/v1/public/categories/{$childOfHidden->id}")->assertNotFound();
        $this->getJson("/api/v1/public/categories/{$childOfDeleted->id}")->assertNotFound();
    }

    public function test_public_parent_counts_use_eligible_children_and_products(): void
    {
        $parent = Category::factory()->create(['is_visible' => true]);
        $visibleChild = Category::factory()->create(['is_visible' => true, 'parent_id' => $parent->id]);
        $hiddenChild = Category::factory()->create(['is_visible' => false, 'parent_id' => $parent->id]);

        Product::factory()->create(['category_id' => $parent->id, 'is_visible' => true]);
        Product::factory()->count(2)->create(['category_id' => $visibleChild->id, 'is_visible' => true]);
        Product::factory()->create(['category_id' => $hiddenChild->id, 'is_visible' => true]);
        Product::factory()->create(['category_id' => $parent->id, 'is_visible' => false]);

        $this->getJson("/api/v1/public/categories/{$parent->id}")
            ->assertOk()
            ->assertJsonPath('data.children_count', 1)
            ->assertJsonPath('data.products_count', 3);

        // Admin counts include hidden active records.
        $this->withHeaders($this->adminHeaders())
            ->getJson("/api/v1/admin/categories/{$parent->id}")
            ->assertOk()
            ->assertJsonPath('data.children_count', 2)
            ->assertJsonPath('data.products_count', 5);
    }

    // ---------------------------------------------------------------- Search

    public function test_public_search_ignores_ineligible_related_categories(): void
    {
        $parent = Category::factory()->create(['name' => 'Living Room', 'is_visible' => true]);
        $hiddenChild = Category::factory()->create(['name' => 'Secret Sofa', 'is_visible' => false, 'parent_id' => $parent->id]);
        $eligibleChild = Category::factory()->create(['name' => 'Armchairs', 'is_visible' => true, 'parent_id' => $parent->id]);
        Product::factory()->create(['category_id' => $hiddenChild->id]);
        Product::factory()->create(['category_id' => $eligibleChild->id]);

        $this->assertSame([], $this->publicCategoryIds('?search=Secret'));

        $response = $this->getJson('/api/v1/public/categories?search=Armchairs&parent_only=1&includes[]=children')->assertOk();
        $this->assertSame([$parent->id], collect($response->json('data'))->pluck('id')->all());
        $this->assertSame([$eligibleChild->id], collect($response->json('data.0.children'))->pluck('id')->all());

        // Admin search still matches through the hidden (active) Child.
        $admin = collect($this->withHeaders($this->adminHeaders())
            ->getJson('/api/v1/admin/categories?search=Secret')
            ->assertOk()->json('data'))->pluck('id');
        $this->assertContains($parent->id, $admin);
        $this->assertContains($hiddenChild->id, $admin);
    }

    public function test_trashed_search_matches_through_soft_deleted_children(): void
    {
        $parent = Category::factory()->create(['name' => 'Garden']);
        Category::factory()->create(['name' => 'Buried Child', 'parent_id' => $parent->id]);

        app(CategoryService::class)->softDeleteCategory($parent);

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/v1/admin/categories/trashed?search=Buried')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id);
    }

    // ---------------------------------------------------------------- Sort

    private function createSortFixture(): array
    {
        $parentA = Category::factory()->create(['is_visible' => true]);
        $childA1 = Category::factory()->create(['is_visible' => true, 'parent_id' => $parentA->id]);
        Product::factory()->count(3)->create(['category_id' => $childA1->id, 'is_visible' => true]);

        $parentB = Category::factory()->create(['is_visible' => true]);
        Product::factory()->count(2)->create(['category_id' => $parentB->id, 'is_visible' => true]);

        $parentC = Category::factory()->create(['is_visible' => true]);
        Product::factory()->create(['category_id' => $parentC->id, 'is_visible' => true]);

        $parentD = Category::factory()->create(['is_visible' => true]);
        Product::factory()->create(['category_id' => $parentD->id, 'is_visible' => true]);

        return [$parentA, $parentB, $parentC, $parentD];
    }

    public function test_public_parents_sort_by_effective_product_count_with_id_tie_break(): void
    {
        [$parentA, $parentB, $parentC, $parentD] = $this->createSortFixture();

        $response = $this->getJson('/api/v1/public/categories?parent_only=1&paginate=0')->assertOk();

        $this->assertSame(
            [$parentA->id, $parentB->id, $parentD->id, $parentC->id],
            collect($response->json('data'))->pluck('id')->all()
        );
        $response->assertJsonPath('data.0.products_count', 3);
    }

    public function test_public_effective_sort_is_cursor_paginated_stably(): void
    {
        $expected = collect($this->createSortFixture())->pluck('id');
        $expected = [$expected[0], $expected[1], $expected[3], $expected[2]];

        $seen = [];
        $url = '/api/v1/public/categories?parent_only=1&limit=1';

        for ($page = 0; $page < 4; $page++) {
            $response = $this->getJson($url)->assertOk();
            $seen[] = $response->json('data.0.id');

            $cursor = $response->json('meta.next_cursor');
            $url = "/api/v1/public/categories?parent_only=1&limit=1&cursor={$cursor}";
        }

        $this->assertSame($expected, $seen);
        $this->assertNull($response->json('meta.next_cursor'));
    }

    // ---------------------------------------------------------------- Create inheritance

    public function test_child_created_under_hidden_parent_inherits_parent_provenance(): void
    {
        $service = app(CategoryService::class);

        $parent = Category::factory()->create(['is_visible' => true]);
        $service->hideCategory($parent);

        $inherited = $service->createCategory(['name' => 'Inherited', 'parent_id' => $parent->id]);
        $selfHidden = $service->createCategory(['name' => 'Self Hidden', 'parent_id' => $parent->id, 'is_visible' => false]);
        Product::factory()->create(['category_id' => $inherited->id]);

        $this->assertFalse($inherited->fresh()->is_visible);
        $this->assertSame(["category:{$parent->id}"], $this->visibilitySources($inherited));
        $this->assertEqualsCanonicalizing(
            ["category:{$parent->id}", "category:{$selfHidden->id}"],
            $this->visibilitySources($selfHidden)
        );
        $this->assertNotContains($inherited->id, $this->publicCategoryIds());

        // Showing the Parent removes only the Parent-source cause.
        $service->showCategory($parent);

        $this->assertTrue($inherited->fresh()->is_visible);
        $this->assertSame([], $this->visibilitySources($inherited));
        $this->assertFalse($selfHidden->fresh()->is_visible);
        $this->assertSame(["category:{$selfHidden->id}"], $this->visibilitySources($selfHidden));
        $this->assertContains($inherited->id, $this->publicCategoryIds());
    }

    // ---------------------------------------------------------------- Re-parenting

    public function test_reparenting_moves_parent_visibility_provenance(): void
    {
        $service = app(CategoryService::class);

        $hiddenParent = Category::factory()->create(['is_visible' => true]);
        $service->hideCategory($hiddenParent);
        $eligibleParent = Category::factory()->create(['is_visible' => true]);

        $moved = Category::factory()->create(['is_visible' => true]);
        $product = Product::factory()->create(['category_id' => $moved->id, 'is_visible' => true]);

        // Move under the hidden Parent: its cause is inherited by the Category and its Products.
        $service->updateCategory($moved, ['parent_id' => $hiddenParent->id]);

        $this->assertFalse($moved->fresh()->is_visible);
        $this->assertSame(["category:{$hiddenParent->id}"], $this->visibilitySources($moved));
        $this->assertSame(["category:{$hiddenParent->id}"], $this->visibilitySources($product));
        $this->assertNotContains($moved->id, $this->publicCategoryIds());

        // Move away to an eligible Parent: the stale old-Parent cause is removed.
        $service->updateCategory($moved->fresh(), ['parent_id' => $eligibleParent->id]);

        $this->assertTrue($moved->fresh()->is_visible);
        $this->assertTrue($product->fresh()->is_visible);
        $this->assertSame([], $this->visibilitySources($moved));
        $this->assertSame([], $this->visibilitySources($product));
        $this->assertContains($moved->id, $this->publicCategoryIds());
    }

    public function test_reparenting_preserves_self_and_unrelated_causes(): void
    {
        $service = app(CategoryService::class);

        $hiddenParent = Category::factory()->create(['is_visible' => true]);
        $service->hideCategory($hiddenParent);
        $eligibleParent = Category::factory()->create(['is_visible' => true]);

        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $moved = Category::factory()->create(['is_visible' => true, 'parent_id' => $eligibleParent->id]);
        $product = Product::factory()->create(['category_id' => $moved->id, 'supplier_id' => $supplier->id, 'is_visible' => true]);

        $service->hideCategory($moved);
        app(SupplierService::class)->hideSupplier($supplier);

        $service->updateCategory($moved->fresh(), ['parent_id' => $hiddenParent->id]);

        $this->assertEqualsCanonicalizing(
            ["category:{$hiddenParent->id}", "category:{$moved->id}"],
            $this->visibilitySources($moved)
        );
        $this->assertEqualsCanonicalizing(
            ["category:{$hiddenParent->id}", "category:{$moved->id}", "supplier:{$supplier->id}"],
            $this->visibilitySources($product)
        );

        // Convert back to a Parent: only the old-Parent cause is removed.
        $service->updateCategory($moved->fresh(), ['parent_id' => null]);

        $this->assertSame(["category:{$moved->id}"], $this->visibilitySources($moved));
        $this->assertEqualsCanonicalizing(
            ["category:{$moved->id}", "supplier:{$supplier->id}"],
            $this->visibilitySources($product)
        );
        $this->assertFalse($moved->fresh()->is_visible);
        $this->assertFalse($product->fresh()->is_visible);
    }

    // ---------------------------------------------------------------- Context guard & performance

    public function test_category_scopes_reject_ambiguous_context_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Category::query()->applyIndexFilters(new Request, true);
    }

    public function test_public_category_index_has_no_per_category_queries(): void
    {
        $queryCountFor = function (int $parents): int {
            Product::query()->forceDelete();
            Category::query()->forceDelete();

            // Deterministic names so the search request always matches (otherwise eager loads are skipped).
            Category::factory()->count($parents)->create(['is_visible' => true, 'name' => 'Parent a'])->each(function (Category $parent) {
                $child = Category::factory()->create(['is_visible' => true, 'parent_id' => $parent->id]);
                Product::factory()->create(['category_id' => $child->id, 'is_visible' => true]);
            });

            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->getJson('/api/v1/public/categories?parent_only=1&includes[]=children&search=a')->assertOk();
            $this->getJson('/api/v1/public/categories?parent_only=1&includes[]=children&limit=16')
                ->assertOk()
                ->assertJsonCount($parents, 'data');

            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $this->assertSame($queryCountFor(2), $queryCountFor(6));
    }
}
