<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Public Category collections and trees never return an empty Category: a Child needs a
 * publicly eligible Product assigned to it, a Parent one on itself or on a direct Child.
 * Requesting an empty Category directly (show, /children) is 404. Single relationships
 * (a Product's category / parent), Product filtering and the Admin context are unaffected.
 */
class PublicEmptyCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function adminHeaders(): array
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    private function parent(string $name): Category
    {
        return Category::factory()->create(['name' => $name, 'parent_id' => null, 'image' => 'categories/p.jpg']);
    }

    private function child(Category $parent, string $name): Category
    {
        return Category::factory()->create(['name' => $name, 'parent_id' => $parent->id, 'image' => null]);
    }

    private function products(Category $category, int $count = 1, array $attributes = []): void
    {
        Product::factory()->count($count)->create(['category_id' => $category->id] + $attributes);
    }

    /**
     * Example tree: every case of the rule.
     *
     * @return array<string, Category>
     */
    private function tree(): array
    {
        $viaChild = $this->parent('ViaChild');            // 0 direct, child A 5, child B 0
        $childA = $this->child($viaChild, 'ChildA');
        $childB = $this->child($viaChild, 'ChildB');
        $this->products($childA, 5);

        $direct = $this->parent('Direct');                // 3 direct, empty children
        $directEmptyChild = $this->child($direct, 'DirectEmptyChild');
        $this->products($direct, 3);

        $empty = $this->parent('Empty');                  // whole branch empty
        $emptyChild = $this->child($empty, 'EmptyChild');

        $lonely = $this->parent('Lonely');                // no children, no products

        return compact('viaChild', 'childA', 'childB', 'direct', 'directEmptyChild', 'empty', 'emptyChild', 'lonely');
    }

    private function publicIds(string $query): array
    {
        return collect($this->getJson('/api/v1/public/categories'.$query)->assertOk()->json('data'))->pluck('id')->all();
    }

    public function test_index_returns_only_non_empty_parents_and_children(): void
    {
        $t = $this->tree();

        // Effective public product count DESC, then id DESC (ordering unchanged): ViaChild and
        // ChildA both have 5, so the higher id (ChildA) comes first.
        $this->assertSame(
            [$t['childA']->id, $t['viaChild']->id, $t['direct']->id],
            $this->publicIds('?paginate=0&limit=16')
        );
        $this->assertSame([$t['viaChild']->id, $t['direct']->id], $this->publicIds('?parent_only=1&paginate=0&limit=16'));
    }

    public function test_tree_children_exclude_empty_children_and_counts_follow(): void
    {
        $t = $this->tree();

        $response = $this->getJson('/api/v1/public/categories?parent_only=1&includes[]=children&paginate=0&limit=16')->assertOk();
        $rows = collect($response->json('data'))->keyBy('id');

        // Example 1: Parent with a populated and an empty Child.
        $viaChild = $rows[$t['viaChild']->id];
        $this->assertSame([$t['childA']->id], collect($viaChild['children'])->pluck('id')->all());
        $this->assertSame(1, $viaChild['children_count']);
        $this->assertSame(5, $viaChild['products_count']);
        $this->assertSame(5, $viaChild['children'][0]['products_count']);
        $this->assertSame(0, $viaChild['children'][0]['children_count']);

        // Example 2: Parent with direct Products and only empty Children.
        $direct = $rows[$t['direct']->id];
        $this->assertSame([], $direct['children']);
        $this->assertSame(0, $direct['children_count']);
        $this->assertSame(3, $direct['products_count']);

        // Example 3: the whole empty branch is absent.
        $this->assertFalse($rows->has($t['empty']->id));
        $this->assertFalse($rows->has($t['lonely']->id));

        // Response structure unchanged.
        $response->assertJsonStructure([
            'success', 'message',
            'data' => [['id', 'name', 'image_url', 'is_visible', 'created_at', 'updated_at', 'deleted_at', 'children_count', 'products_count', 'children']],
            'meta' => ['count', 'total_count'],
        ]);
        $this->assertSame(2, $response->json('meta.total_count'));
        $this->assertSame(2, $response->json('meta.count'));
    }

    public function test_children_endpoint_excludes_empty_children_with_accurate_pagination(): void
    {
        $t = $this->tree();
        $more = collect(range(1, 3))->map(function ($i) use ($t) {
            $child = $this->child($t['viaChild'], "More{$i}");
            $this->products($child);

            return $child->id;
        });

        $response = $this->getJson("/api/v1/public/categories/{$t['viaChild']->id}/children?limit=2")->assertOk();
        $response->assertJsonPath('meta.total_count', 4)->assertJsonPath('meta.count', 2);

        $seen = collect($response->json('data'))->pluck('id');
        $next = $response->json('meta.next_cursor');
        while ($next) {
            $page = $this->getJson("/api/v1/public/categories/{$t['viaChild']->id}/children?limit=2&cursor={$next}")->assertOk();
            $seen = $seen->merge(collect($page->json('data'))->pluck('id'));
            $next = $page->json('meta.next_cursor');
        }

        $this->assertEqualsCanonicalizing([$t['childA']->id, ...$more->all()], $seen->all());
        $this->assertNotContains($t['childB']->id, $seen);

        // Example 4 + Example 2: only empty Children => empty array (200, same envelope).
        $this->getJson("/api/v1/public/categories/{$t['direct']->id}/children?paginate=0")
            ->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total_count', 0);
    }

    private function assertCategoryUnavailable(string $uri): void
    {
        $this->getJson($uri)->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'القسم غير متاح.', 'errors' => []]);
    }

    public function test_single_show_returns_404_for_empty_categories_and_filters_its_children_tree(): void
    {
        $t = $this->tree();

        // Non-empty: Child with Products, Parent with direct Products, Parent only through a Child.
        $this->getJson("/api/v1/public/categories/{$t['childA']->id}")->assertOk()
            ->assertJsonPath('data.id', $t['childA']->id)->assertJsonPath('data.products_count', 5);
        $this->getJson("/api/v1/public/categories/{$t['direct']->id}")->assertOk()
            ->assertJsonPath('data.products_count', 3)->assertJsonPath('data.children_count', 0);
        $show = $this->getJson("/api/v1/public/categories/{$t['viaChild']->id}?includes[]=children")->assertOk();
        $this->assertSame([$t['childA']->id], collect($show->json('data.children'))->pluck('id')->all());
        $show->assertJsonPath('data.children_count', 1)->assertJsonPath('data.products_count', 5);

        // Empty: Child, Parent whose Children are all empty, Parent with no Children.
        foreach (['childB', 'directEmptyChild', 'emptyChild', 'empty', 'lonely'] as $key) {
            $this->assertCategoryUnavailable("/api/v1/public/categories/{$t[$key]->id}");
        }
    }

    public function test_single_show_keeps_existing_404_for_missing_deleted_and_hidden_categories(): void
    {
        $t = $this->tree();

        $this->getJson('/api/v1/public/categories/999999')->assertNotFound()->assertJsonPath('success', false);

        $t['direct']->delete();
        $this->getJson("/api/v1/public/categories/{$t['direct']->id}")->assertNotFound()->assertJsonPath('success', false);

        $t['childA']->update(['is_visible' => false]);
        $this->assertCategoryUnavailable("/api/v1/public/categories/{$t['childA']->id}");
    }

    public function test_children_endpoint_returns_404_for_an_empty_parent(): void
    {
        $t = $this->tree();

        $this->assertCategoryUnavailable("/api/v1/public/categories/{$t['empty']->id}/children");
        $this->assertCategoryUnavailable("/api/v1/public/categories/{$t['lonely']->id}/children");
        // A Child is never a valid Parent, empty or not.
        $this->assertCategoryUnavailable("/api/v1/public/categories/{$t['childA']->id}/children");

        // Eligible Parent with direct Products but only empty Children: 200, empty collection.
        $this->getJson("/api/v1/public/categories/{$t['direct']->id}/children")->assertOk()
            ->assertJsonPath('data', [])->assertJsonPath('meta.total_count', 0)->assertJsonPath('meta.count', 0);
    }

    public function test_admin_get_one_still_returns_empty_categories(): void
    {
        $t = $this->tree();
        $headers = $this->adminHeaders();

        foreach (['emptyChild', 'empty', 'lonely'] as $key) {
            $this->withHeaders($headers)->getJson("/api/v1/admin/categories/{$t[$key]->id}")->assertOk()
                ->assertJsonPath('data.id', $t[$key]->id)->assertJsonPath('data.products_count', 0);
        }
        $this->withHeaders($headers)->getJson("/api/v1/admin/categories/{$t['empty']->id}/children")->assertOk()
            ->assertJsonPath('data.0.id', $t['emptyChild']->id);
    }

    public function test_search_never_matches_through_or_returns_an_empty_category(): void
    {
        $t = $this->tree();

        $this->assertSame([], $this->publicIds('?search=EmptyChild'));
        $this->assertSame([], $this->publicIds('?search=ChildB'));
        // Own name match, and the Parent through its non-empty Child.
        $this->assertEqualsCanonicalizing([$t['childA']->id, $t['viaChild']->id], $this->publicIds('?search=ChildA'));
        $this->assertSame([], $this->publicIds('?search=Lonely'));
    }

    public function test_hidden_deleted_and_ineligible_products_do_not_make_a_category_non_empty(): void
    {
        $hiddenProductCategory = $this->parent('HiddenProduct');
        $deletedProductCategory = $this->parent('DeletedProduct');
        $hiddenSupplierCategory = $this->parent('HiddenSupplier');

        $hidden = Product::factory()->create(['category_id' => $hiddenProductCategory->id]);
        $deleted = Product::factory()->create(['category_id' => $deletedProductCategory->id]);
        $supplier = Supplier::factory()->create();
        $this->products($hiddenSupplierCategory, 1, ['supplier_id' => $supplier->id]);

        $this->assertCount(3, $this->publicIds('?paginate=0&limit=16'));

        app(ProductService::class)->hideProduct($hidden);
        app(ProductService::class)->softDeleteProduct($deleted);
        app(SupplierService::class)->hideSupplier($supplier);

        $this->assertSame([], $this->publicIds('?paginate=0&limit=16'));

        app(ProductService::class)->showProduct($hidden->fresh());
        $this->assertSame([$hiddenProductCategory->id], $this->publicIds('?paginate=0&limit=16'));
    }

    public function test_supplier_categories_are_unchanged(): void
    {
        $t = $this->tree();
        $supplier = Supplier::factory()->create();
        $this->products($t['childA'], 1, ['supplier_id' => $supplier->id]);

        $this->getJson("/api/v1/public/suppliers/{$supplier->id}/categories?includes[]=children")->assertOk()
            ->assertJsonPath('data.0.id', $t['viaChild']->id)
            ->assertJsonPath('data.0.children.0.id', $t['childA']->id)
            ->assertJsonCount(1, 'data.0.children');

        $this->getJson("/api/v1/public/suppliers/{$supplier->id}?includes[]=categories")->assertOk()
            ->assertJsonPath('data.categories.0.id', $t['viaChild']->id)
            ->assertJsonPath('data.categories.0.children_count', 1);
    }

    public function test_product_category_relationship_and_category_filters_are_unchanged(): void
    {
        $t = $this->tree();
        $product = Product::where('category_id', $t['childA']->id)->first();

        $this->getJson("/api/v1/public/products/{$product->id}?includes[]=category")->assertOk()
            ->assertJsonPath('data.category.id', $t['childA']->id)
            ->assertJsonPath('data.category.parent.id', $t['viaChild']->id)
            ->assertJsonPath('data.category.parent.children_count', 1);

        $ids = fn (string $query) => collect($this->getJson('/api/v1/public/products?paginate=0&limit=16&'.$query)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $childA = Product::where('category_id', $t['childA']->id)->orderBy('id')->pluck('id')->all();
        $direct = Product::where('category_id', $t['direct']->id)->orderBy('id')->pluck('id')->all();

        $this->assertSame($childA, $ids("category_ids[]={$t['viaChild']->id}"));
        $this->assertSame($childA, $ids("category_ids[]={$t['childA']->id}&category_ids[]={$t['childB']->id}"));
        $this->assertSame([], $ids("category_ids[]={$t['childB']->id}"));
        $this->assertSame(collect([...$childA, ...$direct])->sort()->values()->all(), $ids("category_ids[]={$t['viaChild']->id}&category_ids[]={$t['directEmptyChild']->id}&category_ids[]={$t['direct']->id}"));
        $this->assertSame($childA, $ids('search=ChildA'));
    }

    public function test_admin_still_sees_and_manages_empty_categories(): void
    {
        $t = $this->tree();
        $headers = $this->adminHeaders();

        $ids = collect($this->withHeaders($headers)->getJson('/api/v1/admin/categories?paginate=0&limit=16')->assertOk()->json('data'))->pluck('id');
        $this->assertCount(8, $ids);
        $this->assertContains($t['emptyChild']->id, $ids);

        $tree = collect($this->withHeaders($headers)->getJson('/api/v1/admin/categories?parent_only=1&includes[]=children&paginate=0&limit=16')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(2, $tree[$t['viaChild']->id]['children_count']);
        $this->assertCount(2, $tree[$t['viaChild']->id]['children']);
        $this->assertSame(1, $tree[$t['empty']->id]['children_count']);

        $this->withHeaders($headers)->getJson("/api/v1/admin/categories/{$t['emptyChild']->id}")->assertOk();
        $this->withHeaders($headers)->postJson('/api/v1/admin/categories', ['name' => 'New Empty Child', 'parent_id' => $t['empty']->id])
            ->assertCreated();
    }

    public function test_statistics_count_matches_the_public_listing(): void
    {
        $this->tree();

        $this->getJson('/api/v1/public/platform/statistics')->assertOk()->assertJsonPath('data.categories_count', 3);
        $this->assertSame(3, $this->getJson('/api/v1/public/categories?paginate=0')->json('meta.total_count'));
    }

    public function test_query_count_does_not_grow_with_categories(): void
    {
        $measure = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/public/categories?includes[]=children&includes[]=parent&limit=16')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $this->tree();
        $before = $measure();

        foreach (range(1, 4) as $i) {
            $parent = $this->parent("Extra{$i}");
            $this->products($this->child($parent, "ExtraChild{$i}"));
            $this->child($parent, "ExtraEmpty{$i}");
        }

        $this->assertSame($before, $measure());
    }
}
