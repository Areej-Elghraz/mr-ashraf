<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeletionBlock;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VisibilityBlock;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Provenance-aware Trashed context (Category Case A/B/C, Supplier, Product), explicit
 * Trashed Show endpoints, restore guards and soft-deleted-Parent Category guards.
 */
class TrashContextTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function admin(string $method, string $uri, array $data = [])
    {
        return $this->withHeaders($this->headers)->json($method, $uri, $data);
    }

    /**
     * @return array<int, string> sorted "source_type:source_id" deletion causes
     */
    private function deletionSources(Model $model): array
    {
        return DeletionBlock::where('blockable_type', $model->getMorphClass())
            ->where('blockable_id', $model->id)
            ->get()
            ->map(fn ($block) => "{$block->source_type}:{$block->source_id}")
            ->sort()->values()->all();
    }

    private function allDeletionBlocks(): array
    {
        return DeletionBlock::orderBy('id')->get(['blockable_type', 'blockable_id', 'source_type', 'source_id'])->toArray();
    }

    /**
     * Parent P with Children A (Case A) and C (Case C); Parent Q (active) with Child B (Case B).
     *
     * p1 on P (self-deleted first => overlapping self + P causes), p2 on A, p3+p4 on C,
     * p5 on B, q1 active on Q, unrelated: soft-deleted Product on P with only its own cause.
     */
    private function createCategoryTrashFixture(): array
    {
        $service = app(CategoryService::class);

        $p = Category::factory()->create(['name' => 'Trash Parent', 'image' => 'categories/p.jpg']);
        $a = Category::factory()->create(['name' => 'Case A Child', 'parent_id' => $p->id]);
        $c = Category::factory()->create(['name' => 'Case C Child', 'parent_id' => $p->id]);
        $q = Category::factory()->create(['name' => 'Active Parent', 'image' => 'categories/q.jpg']);
        $b = Category::factory()->create(['name' => 'Case B Child', 'parent_id' => $q->id]);

        $p1 = Product::factory()->create(['category_id' => $p->id]);
        $p2 = Product::factory()->create(['category_id' => $a->id]);
        $p3 = Product::factory()->create(['category_id' => $c->id]);
        $p4 = Product::factory()->create(['category_id' => $c->id]);
        $p5 = Product::factory()->create(['category_id' => $b->id]);
        Product::factory()->create(['category_id' => $q->id]);

        app(ProductService::class)->softDeleteProduct($p1);
        $service->softDeleteCategory($c);   // Case C: self cause first
        $service->softDeleteCategory($p);   // cascades to A and C (+ their Products)
        $service->softDeleteCategory($b);   // Case B

        // Unrelated soft-deleted Product on P: only its own cause (not caused by any Category).
        $unrelated = Product::factory()->create(['category_id' => $p->id, 'deleted_at' => now()]);
        DeletionBlock::create(['blockable_type' => 'product', 'blockable_id' => $unrelated->id, 'source_type' => 'product', 'source_id' => $unrelated->id]);

        return compact('p', 'a', 'c', 'q', 'b', 'p1', 'p2', 'p3', 'p4', 'p5', 'unrelated');
    }

    // ================================================================== Category trash collection

    public function test_category_trash_collection_case_a_b_c_and_counts(): void
    {
        ['p' => $p, 'a' => $a, 'c' => $c, 'q' => $q, 'b' => $b, 'p1' => $p1] = $this->createCategoryTrashFixture();

        // Exact provenance: A = Parent cause only (Case A); C = own + Parent (Case C); p1 overlapping.
        $this->assertSame(["category:{$p->id}"], $this->deletionSources($a));
        $this->assertEqualsCanonicalizing(["category:{$c->id}", "category:{$p->id}"], $this->deletionSources($c));
        $this->assertEqualsCanonicalizing(["category:{$p->id}", "product:{$p1->id}"], $this->deletionSources($p1));

        $response = $this->admin('GET', '/api/v1/admin/categories/trashed?limit=16')->assertOk();
        $rows = collect($response->json('data'));

        // Standalone rows: P, C (Case C), B (Case B). Case A is NOT standalone.
        $this->assertEqualsCanonicalizing([$p->id, $c->id, $b->id], $rows->pluck('id')->all());
        $response->assertJsonPath('meta.count', 3)
            ->assertJsonPath('meta.total_count', 3)
            ->assertJsonPath('meta.total_trashed', 4); // P, A, C, B once each (Case C not doubled)

        $parent = $rows->firstWhere('id', $p->id);
        $this->assertEqualsCanonicalizing([$a->id, $c->id], collect($parent['children'])->pluck('id')->all());
        $this->assertSame(2, $parent['children_count']);
        // p1 (overlapping causes, once) + p2 + p3 + p4; the unrelated Product is excluded.
        $this->assertSame(4, $parent['products_count']);

        $nested = collect($parent['children']);
        $this->assertSame(1, $nested->firstWhere('id', $a->id)['products_count']);
        $this->assertSame(2, $nested->firstWhere('id', $c->id)['products_count']);

        $standaloneC = $rows->firstWhere('id', $c->id);
        $this->assertSame(0, $standaloneC['children_count']);
        $this->assertSame(2, $standaloneC['products_count']); // same as nested position

        // Case B: parent Q is ACTIVE => row-state Admin counts for Q.
        $standaloneB = $rows->firstWhere('id', $b->id);
        $this->assertSame(1, $standaloneB['products_count']);
        $this->assertSame($q->id, $standaloneB['parent']['id']);
        $this->assertSame(0, $standaloneB['parent']['children_count']);
        $this->assertSame(1, $standaloneB['parent']['products_count']);

        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('parent_id', $row);
        }
    }

    public function test_category_trash_search_limits_and_paginate_zero(): void
    {
        ['p' => $p] = $this->createCategoryTrashFixture();

        // Nested Child name matches its trashed Parent (hierarchy semantics preserved).
        $this->admin('GET', '/api/v1/admin/categories/trashed?search=Case+A')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $p->id);

        $flat = $this->admin('GET', '/api/v1/admin/categories/trashed?paginate=0&limit=2')->assertOk();
        $this->assertCount(2, $flat->json('data'));
        $this->assertArrayNotHasKey('next_cursor', $flat->json('meta'));

        $this->admin('GET', '/api/v1/admin/categories/trashed?limit=17')->assertUnprocessable();

        // Forced nested children are a bounded preview; children_count stays the full count.
        $parentRow = collect($this->admin('GET', '/api/v1/admin/categories/trashed?children_limit=1')->assertOk()->json('data'))
            ->firstWhere('id', $p->id);
        $this->assertCount(1, $parentRow['children']);
        $this->assertSame(2, $parentRow['children_count']);
    }

    public function test_aggregate_trashed_counts_are_distinct(): void
    {
        $this->createCategoryTrashFixture();

        // Categories P, A, C, B (Case C once); Products p1..p5 + unrelated.
        $this->admin('GET', '/api/v1/admin/trashed-counts')
            ->assertOk()
            ->assertJsonPath('data.categories', 4)
            ->assertJsonPath('data.products', 6)
            ->assertJsonPath('data.suppliers', 0);
    }

    // ================================================================== Category restore

    public function test_category_case_c_restore_guards_and_provenance(): void
    {
        [
            'p' => $p, 'a' => $a, 'c' => $c,
            'p1' => $p1, 'p2' => $p2, 'p3' => $p3,
        ] = $this->createCategoryTrashFixture();

        $before = $this->allDeletionBlocks();

        // Standalone Case C Child while Parent deleted => 409, nothing changes.
        $this->admin('POST', "/api/v1/admin/categories/{$c->id}/restore")->assertStatus(409);
        $this->assertSame($before, $this->allDeletionBlocks());
        $this->assertSoftDeleted($c);

        // Restore Parent: removes ONLY Parent-source causes.
        $this->admin('POST', "/api/v1/admin/categories/{$p->id}/restore")->assertOk();

        $this->assertNotSoftDeleted($p);
        $this->assertNotSoftDeleted($a);              // Case A restored through its Parent
        $this->assertNotSoftDeleted($p2);
        $this->assertSoftDeleted($c);                 // Case C keeps its own cause
        $this->assertSame(["category:{$c->id}"], $this->deletionSources($c));
        $this->assertSame(["category:{$c->id}"], $this->deletionSources($p3));
        $this->assertSame(["product:{$p1->id}"], $this->deletionSources($p1));
        $this->assertSame(0, DeletionBlock::where('source_type', 'category')->where('source_id', $p->id)->count());

        // Now the Child can be restored independently.
        $this->admin('POST', "/api/v1/admin/categories/{$c->id}/restore")->assertOk();
        $this->assertNotSoftDeleted($c);
        $this->assertNotSoftDeleted($p3);
        $this->assertSoftDeleted($p1);                // independent self cause untouched
    }

    // ================================================================== Supplier trash

    private function createSupplierTrashFixture(): array
    {
        $parentOne = Category::factory()->create();
        $childOne = Category::factory()->create(['parent_id' => $parentOne->id]);
        // Older than parentOne: the derived Category order (Trashed/Admin) is newest first.
        $parentTwo = Category::factory()->create(['created_at' => now()->subMinute()]);
        $parentThree = Category::factory()->create(['created_at' => now()->subMinute()]);
        Product::factory()->create(['category_id' => $parentOne->id]); // other Supplier, active

        $suppliers = Supplier::factory()->count(2)->create();
        $overlap = [];

        foreach ($suppliers as $supplier) {
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childOne->id]);
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentOne->id]);
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentTwo->id]);
            $overlap[$supplier->id] = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentTwo->id]);
            app(ProductService::class)->softDeleteProduct($overlap[$supplier->id]);

            app(SupplierService::class)->softDeleteSupplier($supplier);

            // Unrelated: soft-deleted with only its own cause (Supplier did not cause it).
            $unrelated = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentThree->id, 'deleted_at' => now()]);
            DeletionBlock::create(['blockable_type' => 'product', 'blockable_id' => $unrelated->id, 'source_type' => 'product', 'source_id' => $unrelated->id]);
        }

        return compact('suppliers', 'overlap', 'parentOne', 'parentTwo', 'parentThree');
    }

    public function test_supplier_trash_counts_and_bounded_previews_use_provenance(): void
    {
        ['suppliers' => $suppliers, 'overlap' => $overlap, 'parentOne' => $parentOne, 'parentThree' => $parentThree] = $this->createSupplierTrashFixture();

        foreach ($suppliers as $supplier) {
            $this->assertSame(["product:{$overlap[$supplier->id]->id}", "supplier:{$supplier->id}"], $this->deletionSources($overlap[$supplier->id]));
        }

        $response = $this->admin('GET', '/api/v1/admin/suppliers/trashed?includes[]=categories&includes[]=products&categories_limit=1&products_limit=2')->assertOk();
        $response->assertJsonPath('meta.total_trashed', 2);

        foreach ($suppliers as $supplier) {
            $row = collect($response->json('data'))->firstWhere('id', $supplier->id);

            $this->assertSame(4, $row['products_count']);            // overlap counted once, unrelated excluded
            $this->assertSame(2, $row['parent_categories_count']);   // Child maps to Parent, deduped; parentThree excluded
            $this->assertCount(2, $row['products']);
            $this->assertCount(1, $row['categories']);
            $this->assertSame($parentOne->id, $row['categories'][0]['id']); // Trashed/Admin order: newest first
            // Active derived Category => row-state Admin (global) counts: only the other Supplier's active Product.
            $this->assertSame(1, $row['categories'][0]['products_count']);
        }

        $full = collect($this->admin('GET', '/api/v1/admin/suppliers/trashed?includes[]=categories&categories_limit=16')->json('data'))->first();
        $this->assertNotContains($parentThree->id, collect($full['categories'])->pluck('id'));
    }

    // ================================================================== Product trash + restore

    public function test_product_trashed_show_relationships(): void
    {
        $this->skipDisabledEndpoint();

        $supplier = Supplier::factory()->create();
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $child->id]);

        app(ProductService::class)->softDeleteProduct($product);
        app(CategoryService::class)->softDeleteCategory($parent);
        app(SupplierService::class)->softDeleteSupplier($supplier);

        $show = $this->admin('GET', "/api/v1/admin/products/trashed/{$product->id}?includes[]=supplier&includes[]=category")->assertOk();
        $show->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.supplier.id', $supplier->id)
            ->assertJsonPath('data.category.id', $child->id)
            ->assertJsonPath('data.category.parent.id', $parent->id);
        $this->assertNotNull($show->json('data.supplier.deleted_at'));
        $this->assertNotNull($show->json('data.category.deleted_at'));
        $this->assertNotNull($show->json('data.category.parent.deleted_at'));
        foreach (['supplier_id', 'category_id'] as $foreignKey) {
            $this->assertArrayNotHasKey($foreignKey, $show->json('data'));
        }
    }

    public function test_product_restore_guards_with_overlapping_deletion_causes(): void
    {
        $supplier = Supplier::factory()->create();
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $child->id]);

        app(ProductService::class)->softDeleteProduct($product);          // own cause
        app(CategoryService::class)->softDeleteCategory($parent);         // Parent cause (cascades Child)
        app(SupplierService::class)->softDeleteSupplier($supplier);       // Supplier cause

        $this->assertSame(["category:{$parent->id}", "product:{$product->id}", "supplier:{$supplier->id}"], $this->deletionSources($product));

        // Normal relations are not broadened.
        $this->admin('GET', "/api/v1/admin/products/{$product->id}")->assertNotFound();
        $this->getJson("/api/v1/public/products/{$product->id}")->assertNotFound();

        $before = $this->allDeletionBlocks();

        // Supplier + Parent deleted => 409, causes preserved.
        $this->admin('POST', "/api/v1/admin/products/{$product->id}/restore")->assertStatus(409);
        $this->assertSame($before, $this->allDeletionBlocks());

        // Supplier restored; Parent still deleted => 409.
        $this->admin('POST', "/api/v1/admin/suppliers/{$supplier->id}/restore")->assertOk();
        $this->admin('POST', "/api/v1/admin/products/{$product->id}/restore")->assertStatus(409);
        $this->assertSame(["category:{$parent->id}", "product:{$product->id}"], $this->deletionSources($product));

        // Parent restored => only the Product's own cause remains; restore now succeeds.
        $this->admin('POST', "/api/v1/admin/categories/{$parent->id}/restore")->assertOk();
        $this->assertSame(["product:{$product->id}"], $this->deletionSources($product));
        $this->assertSoftDeleted($product);

        $this->admin('POST', "/api/v1/admin/products/{$product->id}/restore")->assertOk();
        $this->assertNotSoftDeleted($product);
        $this->assertSame([], $this->deletionSources($product));
    }

    public function test_product_restore_blocked_by_each_deleted_dependency(): void
    {
        $cases = [
            'supplier' => fn (Supplier $s, Category $parent, Category $child) => app(SupplierService::class)->softDeleteSupplier($s),
            'category' => fn (Supplier $s, Category $parent, Category $child) => app(CategoryService::class)->softDeleteCategory($child),
            'parent' => fn (Supplier $s, Category $parent, Category $child) => app(CategoryService::class)->softDeleteCategory($parent),
        ];

        foreach ($cases as $name => $deleteDependency) {
            $supplier = Supplier::factory()->create();
            $parent = Category::factory()->create();
            $child = Category::factory()->create(['parent_id' => $parent->id]);
            $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $child->id]);

            app(ProductService::class)->softDeleteProduct($product);
            $deleteDependency($supplier, $parent, $child);

            $before = $this->deletionSources($product);
            $this->admin('POST', "/api/v1/admin/products/{$product->id}/restore")->assertStatus(409);
            $this->assertSame($before, $this->deletionSources($product), $name);
            $this->assertSoftDeleted($product);
        }
    }

    // ================================================================== Trashed Show

    public function test_supplier_and_category_trashed_show(): void
    {
        $this->skipDisabledEndpoint();

        ['suppliers' => $suppliers, 'parentOne' => $parentOne] = $this->createSupplierTrashFixture();
        $supplier = $suppliers[0];

        $this->admin('GET', "/api/v1/admin/suppliers/trashed/{$supplier->id}?includes[]=categories&categories_limit=1")
            ->assertOk()
            ->assertJsonPath('data.id', $supplier->id)
            ->assertJsonPath('data.products_count', 4)
            ->assertJsonPath('data.parent_categories_count', 2)
            ->assertJsonCount(1, 'data.categories')
            ->assertJsonPath('data.categories.0.id', $parentOne->id);
        $this->admin('GET', "/api/v1/admin/suppliers/trashed/{$supplier->id}?categories_limit=17")->assertUnprocessable();

        $activeSupplier = Supplier::factory()->create();
        $this->admin('GET', "/api/v1/admin/suppliers/trashed/{$activeSupplier->id}")->assertNotFound();
        $this->admin('GET', "/api/v1/admin/suppliers/{$supplier->id}")->assertNotFound();

        ['p' => $p, 'a' => $a, 'c' => $c, 'b' => $b, 'q' => $q] = $this->createCategoryTrashFixture();

        $this->admin('GET', "/api/v1/admin/categories/trashed/{$p->id}?includes[]=children&children_limit=1")
            ->assertOk()
            ->assertJsonPath('data.children_count', 2)
            ->assertJsonPath('data.products_count', 4)
            ->assertJsonCount(1, 'data.children');

        // Case A (nested only in the collection) can still be opened directly.
        $this->admin('GET', "/api/v1/admin/categories/trashed/{$a->id}?includes[]=parent")
            ->assertOk()
            ->assertJsonPath('data.products_count', 1)
            ->assertJsonPath('data.parent.id', $p->id);
        $this->admin('GET', "/api/v1/admin/categories/trashed/{$b->id}")->assertOk()->assertJsonPath('data.products_count', 1);
        $this->admin('GET', "/api/v1/admin/categories/trashed/{$c->id}")->assertOk()->assertJsonPath('data.products_count', 2);

        $this->admin('GET', "/api/v1/admin/categories/trashed/{$q->id}")->assertNotFound();
        $this->admin('GET', "/api/v1/admin/categories/{$p->id}")->assertNotFound();
        $this->admin('GET', "/api/v1/admin/categories/trashed/{$p->id}?children_limit=17")->assertUnprocessable();
        $this->admin('GET', "/api/v1/admin/categories/trashed/{$p->id}?includes[]=unknown")->assertUnprocessable();

        $data = $this->admin('GET', "/api/v1/admin/categories/trashed/{$a->id}")->json('data');
        $this->assertArrayNotHasKey('parent_id', $data);
    }

    // ================================================================== Category soft-deleted Parent guards

    public function test_category_create_and_reparent_reject_soft_deleted_parent(): void
    {
        Storage::fake('public');
        $service = app(CategoryService::class);

        $deletedParent = Category::factory()->create(['image' => 'categories/d.jpg']);
        $service->softDeleteCategory($deletedParent);

        $countBefore = Category::withTrashed()->count();
        $this->admin('POST', '/api/v1/admin/categories', ['name' => 'Orphan', 'parent_id' => $deletedParent->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
        $this->assertSame($countBefore, Category::withTrashed()->count());

        // Hidden-but-active Parent is valid; visibility provenance is inherited.
        $hiddenParent = Category::factory()->create(['image' => 'categories/h.jpg']);
        $service->hideCategory($hiddenParent);
        $created = $this->admin('POST', '/api/v1/admin/categories', ['name' => 'Under Hidden', 'parent_id' => $hiddenParent->id])
            ->assertCreated()->assertJsonPath('data.is_visible', false);
        $createdChild = Category::findOrFail($created->json('data.id'));
        $this->assertSame(["category:{$hiddenParent->id}"], VisibilityBlock::where('blockable_type', 'category')->where('blockable_id', $createdChild->id)
            ->get()->map(fn ($b) => "{$b->source_type}:{$b->source_id}")->all());

        // Re-parent to a soft-deleted Parent is rejected; nothing changes.
        $activeParent = Category::factory()->create(['image' => 'categories/a.jpg']);
        $child = Category::factory()->create(['parent_id' => $activeParent->id]);
        $visibilityBefore = VisibilityBlock::orderBy('id')->get()->toArray();
        $deletionBefore = $this->allDeletionBlocks();

        $this->admin('PUT', "/api/v1/admin/categories/{$child->id}", ['parent_id' => $deletedParent->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
        $this->assertSame($activeParent->id, $child->fresh()->parent_id);
        $this->assertSame($visibilityBefore, VisibilityBlock::orderBy('id')->get()->toArray());
        $this->assertSame($deletionBefore, $this->allDeletionBlocks());

        // Re-parent to a hidden active Parent works and reconciles visibility provenance.
        $this->admin('PUT', "/api/v1/admin/categories/{$child->id}", ['parent_id' => $hiddenParent->id])
            ->assertOk()->assertJsonPath('data.is_visible', false);
        $this->assertSame($hiddenParent->id, $child->fresh()->parent_id);
        $this->assertSame([], $this->deletionSources($child));
    }

    // ================================================================== Performance

    public function test_trash_collections_do_not_scale_queries_with_items(): void
    {
        $queryCount = function (int $parents): int {
            DeletionBlock::query()->delete();
            Product::withTrashed()->forceDelete();
            Category::withTrashed()->forceDelete();
            Supplier::withTrashed()->forceDelete();

            for ($i = 0; $i < $parents; $i++) {
                $parent = Category::factory()->create();
                $child = Category::factory()->create(['parent_id' => $parent->id]);
                $supplier = Supplier::factory()->create();
                Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $child->id]);
                app(CategoryService::class)->softDeleteCategory($parent);
                app(SupplierService::class)->softDeleteSupplier($supplier);
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->admin('GET', '/api/v1/admin/categories/trashed?limit=16')->assertOk()->assertJsonCount($parents, 'data');
            $this->admin('GET', '/api/v1/admin/suppliers/trashed?limit=16&includes[]=categories&includes[]=products')->assertOk()->assertJsonCount($parents, 'data');
            $this->admin('GET', '/api/v1/admin/products/trashed?limit=16&includes[]=supplier&includes[]=category')->assertOk()->assertJsonCount($parents, 'data');
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        // Warm up token authentication, which is resolved once per test process.
        $queryCount(1);

        $this->assertSame($queryCount(2), $queryCount(6));
    }
}
