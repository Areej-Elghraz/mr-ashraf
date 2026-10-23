<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Policy A (collection `limit`), Policy B (per-parent `<relation>_limit` previews)
 * and the dedicated Category Children endpoints.
 */
class CollectionLimitsAndPreviewsTest extends TestCase
{
    use RefreshDatabase;

    private function adminHeaders(): array
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    // ------------------------------------------------------------------ A. Limit policies

    public function test_collection_limit_policy_default_max_and_rejection(): void
    {
        Product::factory()->count(17)->create();

        $this->getJson('/api/v1/public/products')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson('/api/v1/public/products?limit=16')->assertOk()->assertJsonCount(16, 'data');
        $this->getJson('/api/v1/public/products?limit=17')->assertUnprocessable()->assertJsonValidationErrors(['limit']);
        $this->getJson('/api/v1/public/products?limit=0')->assertUnprocessable()->assertJsonValidationErrors(['limit']);

        // paginate=0 follows the same limit policy, without cursor metadata.
        $unpaginated = $this->getJson('/api/v1/public/products?paginate=0')->assertOk()->assertJsonCount(4, 'data');
        $this->assertArrayNotHasKey('next_cursor', $unpaginated->json('meta'));
        $this->assertSame(17, $unpaginated->json('meta.total_count'));
        $this->getJson('/api/v1/public/products?paginate=0&limit=17')->assertUnprocessable();

        $this->getJson('/api/v1/public/suppliers?limit=17')->assertUnprocessable();
        $this->getJson('/api/v1/public/categories?limit=17')->assertUnprocessable();
    }

    public function test_relationship_preview_limit_policy_rejects_out_of_range_values(): void
    {
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();

        foreach (['products_limit', 'categories_limit'] as $parameter) {
            $this->getJson("/api/v1/public/suppliers?{$parameter}=17")->assertUnprocessable()->assertJsonValidationErrors([$parameter]);
            $this->getJson("/api/v1/public/suppliers?{$parameter}=0")->assertUnprocessable()->assertJsonValidationErrors([$parameter]);
            $this->getJson("/api/v1/public/suppliers?{$parameter}=16")->assertOk();
        }

        $this->getJson('/api/v1/public/categories?children_limit=17')->assertUnprocessable()->assertJsonValidationErrors(['children_limit']);
        $this->getJson("/api/v1/public/categories/{$category->id}?children_limit=17")->assertUnprocessable();
        $this->getJson("/api/v1/public/suppliers/{$supplier->id}?categories_limit=17")->assertUnprocessable();
        $this->getJson('/api/v1/public/categories?children_limit=16')->assertOk();
    }

    public function test_collection_and_preview_limits_are_independent(): void
    {
        $category = Category::factory()->create();
        Supplier::factory()->count(5)->create()->each(
            fn (Supplier $supplier) => Product::factory()->count(6)->create(['supplier_id' => $supplier->id, 'category_id' => $category->id])
        );

        $limited = $this->getJson('/api/v1/public/suppliers?limit=2&includes[]=products&products_limit=3')->assertOk();
        $this->assertCount(2, $limited->json('data'));
        $limited->assertJsonPath('meta.count', 2)->assertJsonPath('meta.total_count', 5);
        foreach ($limited->json('data') as $row) {
            $this->assertCount(3, $row['products']);
        }

        // Preview omitted limit => 4 per Supplier; collection default => 4 Suppliers.
        $defaults = $this->getJson('/api/v1/public/suppliers?includes[]=products')->assertOk();
        $this->assertCount(4, $defaults->json('data'));
        foreach ($defaults->json('data') as $row) {
            $this->assertCount(4, $row['products']);
            $this->assertSame(6, $row['products_count']);
        }
    }

    // ------------------------------------------------------------------ B. Supplier -> Products

    /**
     * Per Supplier: 6 eligible Products (one currently Featured), 1 hidden, 1 soft-deleted,
     * 1 on a hidden Category. Public count = 6; Admin count = 8.
     */
    private function createSupplierProductsFixture(): array
    {
        $category = Category::factory()->create();
        $hiddenCategory = Category::factory()->create();
        app(CategoryService::class)->hideCategory($hiddenCategory);

        $suppliers = Supplier::factory()->count(2)->create();
        $featured = [];
        $hidden = [];

        foreach ($suppliers as $supplier) {
            Product::factory()->count(5)->create(['supplier_id' => $supplier->id, 'category_id' => $category->id]);
            $featured[$supplier->id] = Product::factory()->create([
                'supplier_id' => $supplier->id,
                'category_id' => $category->id,
                'created_at' => now()->subDays(30),
                'featured_from' => now()->subDay(),
                'featured_until' => now()->addDay(),
            ])->id;
            $hidden[$supplier->id] = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'is_visible' => false])->id;
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'deleted_at' => now()]);
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $hiddenCategory->id]);
        }

        return [$suppliers, $featured, $hidden];
    }

    public function test_public_supplier_products_preview_is_bounded_per_supplier_and_eligible(): void
    {
        [$suppliers, $featured, $hidden] = $this->createSupplierProductsFixture();

        $rows = collect($this->getJson('/api/v1/public/suppliers?includes[]=products&products_limit=3')->assertOk()->json('data'));

        foreach ($suppliers as $supplier) {
            $row = $rows->firstWhere('id', $supplier->id);

            $this->assertCount(3, $row['products']);
            $this->assertSame(6, $row['products_count']);
            $this->assertNotContains($hidden[$supplier->id], collect($row['products'])->pluck('id'));

            // Public Product order: newest first; the (oldest) Featured Product does not lead.
            $this->assertSame(
                Product::publiclyEligible()->where('supplier_id', $supplier->id)->orderByDesc('created_at')->orderByDesc('id')->limit(3)->pluck('id')->all(),
                collect($row['products'])->pluck('id')->all()
            );
            $this->assertNotContains($featured[$supplier->id], collect($row['products'])->pluck('id'));
        }

        $withoutInclude = $this->getJson('/api/v1/public/suppliers')->assertOk()->json('data.0');
        $this->assertArrayNotHasKey('products', $withoutInclude);
        $this->assertArrayNotHasKey('featured_reference_time', $this->getJson('/api/v1/public/suppliers?includes[]=products')->json('meta'));
    }

    public function test_admin_supplier_products_preview_includes_hidden_active_products(): void
    {
        [$suppliers, , $hidden] = $this->createSupplierProductsFixture();

        $rows = collect($this->withHeaders($this->adminHeaders())
            ->getJson('/api/v1/admin/suppliers?includes[]=products&products_limit=16')
            ->assertOk()->json('data'));

        foreach ($suppliers as $supplier) {
            $row = $rows->firstWhere('id', $supplier->id);

            $this->assertCount(8, $row['products']);
            $this->assertSame(8, $row['products_count']);
            $this->assertContains($hidden[$supplier->id], collect($row['products'])->pluck('id'));
        }
    }

    // ------------------------------------------------------------------ C. Supplier -> Categories

    public function test_supplier_categories_preview_is_bounded_distinct_and_global(): void
    {
        $parents = Category::factory()->count(6)->create();
        $sharedChildA = Category::factory()->create(['parent_id' => $parents[5]->id]);
        $sharedChildB = Category::factory()->create(['parent_id' => $parents[5]->id]);
        $adminOnlyParent = Category::factory()->create();

        // Global weight: another Supplier adds Products to parents[2] so it ranks first publicly.
        Product::factory()->count(5)->create(['category_id' => $parents[2]->id]);

        $suppliers = Supplier::factory()->count(2)->create();
        foreach ($suppliers as $supplier) {
            foreach ($parents->take(5) as $parent) {
                Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id]);
            }
            // Two Children of the same Parent => one mapped Parent group.
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $sharedChildA->id]);
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $sharedChildB->id]);
            // Hidden Product => Admin-only Parent group.
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $adminOnlyParent->id, 'is_visible' => false]);
        }

        $public = collect($this->getJson('/api/v1/public/suppliers?includes[]=categories&categories_limit=3')->assertOk()->json('data'));
        $admin = collect($this->withHeaders($this->adminHeaders())
            ->getJson('/api/v1/admin/suppliers?includes[]=categories&categories_limit=3')->assertOk()->json('data'));

        foreach ($suppliers as $supplier) {
            $publicRow = $public->firstWhere('id', $supplier->id);
            $this->assertCount(3, $publicRow['categories']);
            $this->assertSame(6, $publicRow['parent_categories_count']);

            // Public order: effective count DESC; GLOBAL count (1 + 1 + 5 = 7), not Supplier-specific (1).
            $this->assertSame($parents[2]->id, $publicRow['categories'][0]['id']);
            $this->assertSame(7, $publicRow['categories'][0]['products_count']);

            $adminRow = $admin->firstWhere('id', $supplier->id);
            $this->assertCount(3, $adminRow['categories']);
            $this->assertSame(7, $adminRow['parent_categories_count']);
            // Admin order: newest first (created_at DESC, id DESC) over the mapped Parent set.
            $mapped = Product::where('supplier_id', $supplier->id)->with('category')->get()
                ->map(fn (Product $p) => $p->category->parent_id ?? $p->category_id)->unique()->all();
            $expectedAdmin = Category::whereIn('id', $mapped)->orderByDesc('created_at')->orderByDesc('id')->limit(3)->pluck('id')->all();
            $this->assertSame($expectedAdmin, collect($adminRow['categories'])->pluck('id')->all());
        }

        // Full distinct mapping (Child Products map to their Parent once).
        $full = collect($this->getJson('/api/v1/public/suppliers?includes[]=categories&categories_limit=16')->json('data'))
            ->firstWhere('id', $suppliers[0]->id);
        $this->assertEqualsCanonicalizing($parents->pluck('id')->all(), collect($full['categories'])->pluck('id')->all());
    }

    // ------------------------------------------------------------------ D. Category -> Children preview

    /**
     * Two Parents, each with 6 visible Children and 1 hidden Child.
     */
    private function createParentsWithChildren(): array
    {
        $parents = Category::factory()->count(2)->create();
        $hiddenChildren = [];
        $topChildren = [];

        foreach ($parents as $parent) {
            $children = Category::factory()->count(6)->create(['parent_id' => $parent->id]);
            // Give one Child the most eligible Products so it leads the Public preview.
            // Every Child is non-empty (empty Categories are never public).
            foreach ($children as $child) {
                Product::factory()->create(['category_id' => $child->id]);
            }
            Product::factory()->count(2)->create(['category_id' => $children[1]->id]);
            $topChildren[$parent->id] = $children[1]->id;

            $hidden = Category::factory()->create(['parent_id' => $parent->id]);
            Product::factory()->create(['category_id' => $hidden->id]);
            app(CategoryService::class)->hideCategory($hidden);
            $hiddenChildren[$parent->id] = $hidden->id;
        }

        return [$parents, $hiddenChildren, $topChildren];
    }

    public function test_category_children_preview_is_bounded_per_parent(): void
    {
        [$parents, $hiddenChildren, $topChildren] = $this->createParentsWithChildren();

        $public = collect($this->getJson('/api/v1/public/categories?parent_only=1&includes[]=children&children_limit=3')->assertOk()->json('data'));

        foreach ($parents as $parent) {
            $row = $public->firstWhere('id', $parent->id);

            $this->assertCount(3, $row['children']);
            $this->assertSame(6, $row['children_count']);
            $this->assertNotContains($hiddenChildren[$parent->id], collect($row['children'])->pluck('id'));
            $this->assertSame($topChildren[$parent->id], $row['children'][0]['id']);
            // Never recursive.
            $this->assertArrayNotHasKey('children', $row['children'][0]);
        }

        $admin = collect($this->withHeaders($this->adminHeaders())
            ->getJson('/api/v1/admin/categories?parent_only=1&includes[]=children&children_limit=16')->assertOk()->json('data'));

        foreach ($parents as $parent) {
            $row = $admin->firstWhere('id', $parent->id);

            $this->assertCount(7, $row['children']);
            $this->assertSame(7, $row['children_count']);
            $this->assertContains($hiddenChildren[$parent->id], collect($row['children'])->pluck('id'));
        }

        // Show uses the same bounded preview.
        $this->getJson("/api/v1/public/categories/{$parents[0]->id}?includes[]=children")
            ->assertOk()->assertJsonCount(4, 'data.children')->assertJsonPath('data.children_count', 6);
    }

    // ------------------------------------------------------------------ E. Children endpoints

    public function test_public_children_endpoint(): void
    {
        [$parents, $hiddenChildren, $topChildren] = $this->createParentsWithChildren();
        $parent = $parents[0];

        $response = $this->getJson("/api/v1/public/categories/{$parent->id}/children")->assertOk();
        $this->assertCount(4, $response->json('data'));
        $response->assertJsonPath('meta.total_count', 6)
            ->assertJsonPath('meta.count', 4)
            ->assertJsonPath('data.0.id', $topChildren[$parent->id])
            ->assertJsonPath('data.0.products_count', 3)
            ->assertJsonPath('data.0.children_count', 0);

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertNotContains($hiddenChildren[$parent->id], $ids);
        $this->assertNotContains($parents[1]->id, $ids);

        // Cursor pagination across pages: stable, no duplicates, all 6 direct Children.
        $seen = [];
        $url = "/api/v1/public/categories/{$parent->id}/children?limit=2";
        for ($page = 0; $page < 3; $page++) {
            $pageResponse = $this->getJson($url)->assertOk();
            $seen = array_merge($seen, collect($pageResponse->json('data'))->pluck('id')->all());
            $url = "/api/v1/public/categories/{$parent->id}/children?limit=2&cursor=".$pageResponse->json('meta.next_cursor');
        }
        $this->assertCount(6, array_unique($seen));
        $this->assertNull($pageResponse->json('meta.next_cursor'));

        // Search within the Child set (same Category search semantics).
        $target = Category::where('parent_id', $parent->id)->where('is_visible', true)->orderByDesc('id')->first();
        $target->update(['name' => 'Unique Child Name']);
        $this->getJson("/api/v1/public/categories/{$parent->id}/children?search=Unique+Child")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $target->id);

        // paginate=0: same limit policy, array data, no cursor metadata.
        $flat = $this->getJson("/api/v1/public/categories/{$parent->id}/children?paginate=0&limit=16")->assertOk();
        $this->assertCount(6, $flat->json('data'));
        $this->assertArrayNotHasKey('next_cursor', $flat->json('meta'));

        $this->getJson("/api/v1/public/categories/{$parent->id}/children?limit=17")->assertUnprocessable();

        // Hidden Parent and Child-as-Parent follow the not-public contract.
        $hiddenParent = Category::factory()->create();
        app(CategoryService::class)->hideCategory($hiddenParent);
        $this->getJson("/api/v1/public/categories/{$hiddenParent->id}/children")->assertNotFound()->assertJsonPath('message', 'القسم غير متاح.');
        $this->getJson("/api/v1/public/categories/{$topChildren[$parent->id]}/children")->assertNotFound();
    }

    public function test_admin_children_endpoint_includes_hidden_active_children(): void
    {
        [$parents, $hiddenChildren, $topChildren] = $this->createParentsWithChildren();
        $parent = $parents[0];
        $headers = $this->adminHeaders();

        $response = $this->withHeaders($headers)->getJson("/api/v1/admin/categories/{$parent->id}/children?limit=16")->assertOk();
        $this->assertCount(7, $response->json('data'));
        $response->assertJsonPath('meta.total_count', 7);
        $this->assertContains($hiddenChildren[$parent->id], collect($response->json('data'))->pluck('id'));

        $row = collect($response->json('data'))->firstWhere('id', $topChildren[$parent->id]);
        $this->assertSame(3, $row['products_count']);

        $this->withHeaders($headers)->getJson("/api/v1/admin/categories/{$parent->id}/children")->assertOk()->assertJsonCount(4, 'data');
        $this->withHeaders($headers)->getJson("/api/v1/admin/categories/{$parent->id}/children?limit=17")->assertUnprocessable();
        $this->withHeaders($headers)->getJson("/api/v1/admin/categories/{$topChildren[$parent->id]}/children")->assertNotFound();
    }

    // ------------------------------------------------------------------ G. Performance

    public function test_supplier_previews_do_not_add_per_supplier_queries(): void
    {
        $queryCount = function (int $suppliers): int {
            Product::query()->forceDelete();
            Supplier::query()->forceDelete();
            Category::query()->forceDelete();

            $parents = Category::factory()->count(3)->create();
            Supplier::factory()->count($suppliers)->create()->each(function (Supplier $supplier) use ($parents) {
                foreach ($parents as $parent) {
                    Product::factory()->count(2)->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id]);
                }
            });

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/public/suppliers?limit=16&includes[]=products&includes[]=categories&products_limit=2&categories_limit=2')
                ->assertOk()
                ->assertJsonCount($suppliers, 'data');
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $this->assertSame($queryCount(2), $queryCount(6));
    }
}
