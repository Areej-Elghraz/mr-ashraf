<?php

namespace Tests\Feature;

use App\Http\Resources\CategoryResource;
use App\Http\Resources\SupplierResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\SupplierService;
use App\Support\QueryContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * To-many include previews behave the same on Index and Show in every context
 * (Public / Admin / Trashed): bounded per parent, canonical semantics and order.
 */
class IncludePreviewConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function admin(string $uri): TestResponse
    {
        $response = $this->withHeaders($this->headers)->getJson($uri);
        $this->app['auth']->forgetGuards();

        return $response;
    }

    /**
     * Supplier with $count eligible Products (distinct created_at, newest last) plus one
     * currently Featured OLDEST Product that canonical order must put first.
     *
     * @return array{0: Supplier, 1: Category, 2: Product}
     */
    private function supplierWithProducts(int $count): array
    {
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create(['image' => 'categories/c.jpg']);

        $featured = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'created_at' => now()->subDays(30),
            'featured_from' => now()->subDay(),
            'featured_until' => now()->addDay(),
        ]);

        for ($i = 0; $i < $count; $i++) {
            Product::factory()->create([
                'supplier_id' => $supplier->id,
                'category_id' => $category->id,
                'created_at' => now()->subDays(20 - $i),
                'featured_from' => null,
                'featured_until' => null,
            ]);
        }

        return [$supplier, $category, $featured];
    }

    private function previewIds(TestResponse $response, ?int $supplierId = null): array
    {
        $supplier = $supplierId === null
            ? $response->json('data')
            : collect($response->json('data'))->firstWhere('id', $supplierId);

        return collect($supplier['products'])->pluck('id')->all();
    }

    private function assertNoForeignKeys(array $products): void
    {
        foreach ($products as $product) {
            foreach (['supplier_id', 'category_id', 'parent_id'] as $fk) {
                $this->assertArrayNotHasKey($fk, $product);
            }
        }
    }

    // ------------------------------------------------------------------ Supplier products: six contexts

    public function test_public_supplier_products_preview_index_and_show(): void
    {
        [$supplier, $category, $featured] = $this->supplierWithProducts(6);
        [$other] = $this->supplierWithProducts(6);

        // Ineligible Products never leak: hidden Product, hidden Category, Child under hidden Parent.
        $hiddenProduct = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'is_visible' => false, 'created_at' => now()]);
        $hiddenCategory = Category::factory()->create(['is_visible' => false]);
        $inHiddenCategory = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $hiddenCategory->id, 'created_at' => now()]);
        $hiddenParent = Category::factory()->create(['is_visible' => false]);
        $child = Category::factory()->create(['parent_id' => $hiddenParent->id]);
        $underHiddenParent = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $child->id, 'created_at' => now()]);
        $ineligible = [$hiddenProduct->id, $inHiddenCategory->id, $underHiddenParent->id];

        // Dedicated full-list endpoint = the reference order and eligibility.
        $dedicated = collect($this->getJson("/api/v1/public/suppliers/{$supplier->id}/products?paginate=0&limit=16")->assertOk()->json('data'))->pluck('id')->all();
        // Public order is newest first: the oldest (Featured) Product is last.
        $this->assertSame($featured->id, $dedicated[array_key_last($dedicated)]);

        // Show: default 4, custom limit, same first N as the dedicated endpoint.
        $show = $this->getJson("/api/v1/public/suppliers/{$supplier->id}?includes[]=products")->assertOk();
        $this->assertSame(array_slice($dedicated, 0, 4), $this->previewIds($show));
        $this->assertSame(7, $show->json('data.products_count'));
        $this->assertNoForeignKeys($show->json('data.products'));

        $show = $this->getJson("/api/v1/public/suppliers/{$supplier->id}?includes[]=products&products_limit=6")->assertOk();
        $this->assertSame(array_slice($dedicated, 0, 6), $this->previewIds($show));
        $this->assertEmpty(array_intersect($ineligible, $this->previewIds($show)));

        // Index: every Supplier gets its OWN limit; same preview as Show.
        $index = $this->getJson('/api/v1/public/suppliers?includes[]=products&products_limit=6')->assertOk();
        $this->assertSame(array_slice($dedicated, 0, 6), $this->previewIds($index, $supplier->id));
        $this->assertCount(6, $this->previewIds($index, $other->id));
        $this->assertEmpty(array_intersect($ineligible, $this->previewIds($index, $supplier->id)));

        // Include absent => no products key content.
        $this->assertArrayNotHasKey('products', $this->getJson("/api/v1/public/suppliers/{$supplier->id}")->assertOk()->json('data'));
    }

    public function test_admin_supplier_products_preview_index_and_show_include_hidden(): void
    {
        [$supplier, $category] = $this->supplierWithProducts(5);
        [$other] = $this->supplierWithProducts(5);

        $hidden = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'is_visible' => false, 'created_at' => now()->subDays(40)]);
        $deleted = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'created_at' => now()]);
        app(ProductService::class)->softDeleteProduct($deleted);

        // Admin reference: Admin Product Index constrained to this Supplier (active, hidden included).
        $reference = collect($this->admin("/api/v1/admin/products?supplier_ids[]={$supplier->id}&paginate=0&limit=16")->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($hidden->id, $reference);
        $this->assertNotContains($deleted->id, $reference);

        $show = $this->admin("/api/v1/admin/suppliers/{$supplier->id}?includes[]=products")->assertOk();
        $this->assertSame(array_slice($reference, 0, 4), $this->previewIds($show));
        $this->assertSame(7, $show->json('data.products_count'));

        $show = $this->admin("/api/v1/admin/suppliers/{$supplier->id}?includes[]=products&products_limit=16")->assertOk();
        $this->assertSame($reference, $this->previewIds($show));
        $this->assertNoForeignKeys($show->json('data.products'));

        $index = $this->admin('/api/v1/admin/suppliers?includes[]=products&products_limit=16')->assertOk();
        $this->assertSame($reference, $this->previewIds($index, $supplier->id));
        $this->assertCount(6, $this->previewIds($index, $other->id));

        $index = $this->admin('/api/v1/admin/suppliers?includes[]=products')->assertOk();
        $this->assertCount(4, $this->previewIds($index, $supplier->id));
        $this->assertCount(4, $this->previewIds($index, $other->id));
    }

    public function test_trashed_supplier_products_preview_index_follows_provenance(): void
    {
        [$supplier, $category] = $this->supplierWithProducts(5);

        // Overlapping causes: a Product self-deleted BEFORE the Supplier cascade still carries
        // the Supplier-source cause afterwards and belongs to the Supplier's trashed context.
        $selfDeleted = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'created_at' => now()]);
        app(ProductService::class)->softDeleteProduct($selfDeleted);

        app(SupplierService::class)->softDeleteSupplier($supplier);

        $index = $this->admin('/api/v1/admin/suppliers/trashed?includes[]=products&products_limit=16')->assertOk();
        $ids = $this->previewIds($index, $supplier->id);
        $row = collect($index->json('data'))->firstWhere('id', $supplier->id);
        $this->assertCount(7, $ids);
        $this->assertContains($selfDeleted->id, $ids);
        $this->assertSame(7, $row['products_count']);
        $this->assertNoForeignKeys($row['products']);

        $this->assertCount(4, $this->previewIds($this->admin('/api/v1/admin/suppliers/trashed?includes[]=products')->assertOk(), $supplier->id));

        $index = $this->admin('/api/v1/admin/suppliers/trashed?includes[]=products&products_limit=2')->assertOk();
        $this->assertSame(array_slice($ids, 0, 2), $this->previewIds($index, $supplier->id));
    }

    public function test_trashed_supplier_products_preview_index_and_show_follow_provenance(): void
    {
        $this->skipDisabledEndpoint();

        [$supplier, $category] = $this->supplierWithProducts(5);
        [$active] = $this->supplierWithProducts(2);

        // Overlapping causes: a Product self-deleted BEFORE the Supplier cascade still carries
        // the Supplier-source cause afterwards and belongs to the Supplier's trashed context.
        $selfDeleted = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'created_at' => now()]);
        app(ProductService::class)->softDeleteProduct($selfDeleted);

        app(SupplierService::class)->softDeleteSupplier($supplier);

        $show = $this->admin("/api/v1/admin/suppliers/trashed/{$supplier->id}?includes[]=products&products_limit=16")->assertOk();
        $showIds = $this->previewIds($show);
        $this->assertCount(7, $showIds);
        $this->assertContains($selfDeleted->id, $showIds);
        $this->assertSame(7, $show->json('data.products_count'));
        $this->assertNoForeignKeys($show->json('data.products'));

        $this->assertCount(4, $this->previewIds($this->admin("/api/v1/admin/suppliers/trashed/{$supplier->id}?includes[]=products")->assertOk()));

        // Trashed Index row = Trashed Show preview (same context, same order, own limit).
        $index = $this->admin('/api/v1/admin/suppliers/trashed?includes[]=products&products_limit=16')->assertOk();
        $this->assertSame($showIds, $this->previewIds($index, $supplier->id));

        $index = $this->admin('/api/v1/admin/suppliers/trashed?includes[]=products&products_limit=2')->assertOk();
        $this->assertSame(array_slice($showIds, 0, 2), $this->previewIds($index, $supplier->id));

        // Trashed Show never resolves an active Supplier.
        $this->admin("/api/v1/admin/suppliers/trashed/{$active->id}?includes[]=products")->assertNotFound();
    }

    public function test_supplier_show_include_validation(): void
    {
        [$supplier] = $this->supplierWithProducts(1);

        $uris = [
            'public' => fn ($q) => $this->getJson("/api/v1/public/suppliers/{$supplier->id}?{$q}"),
            'admin' => fn ($q) => $this->admin("/api/v1/admin/suppliers/{$supplier->id}?{$q}"),
        ];

        foreach ($uris as $get) {
            $this->assertSupplierShowIncludeValidation($get);
        }
    }

    public function test_trashed_supplier_show_include_validation(): void
    {
        $this->skipDisabledEndpoint();

        app(SupplierService::class)->softDeleteSupplier($trashed = Supplier::factory()->create());

        $this->assertSupplierShowIncludeValidation(fn ($q) => $this->admin("/api/v1/admin/suppliers/trashed/{$trashed->id}?{$q}"));
    }

    private function assertSupplierShowIncludeValidation(callable $get): void
    {
        $get('includes[]=products&products_limit=17')->assertUnprocessable()->assertJsonValidationErrors(['products_limit']);
        $get('includes[]=products&products_limit=0')->assertUnprocessable()->assertJsonValidationErrors(['products_limit']);
        $get('includes[]=images')->assertUnprocessable()->assertJsonValidationErrors(['includes.0']);
        $get('includes[]=products&products_limit=16')->assertOk();
        // Established convention: a valid limit without its include is accepted and ignored.
        $this->assertArrayNotHasKey('products', $get('products_limit=3')->assertOk()->json('data'));
        // categories preview keeps working alongside products.
        $get('includes[]=products&includes[]=categories&categories_limit=1')->assertOk();
    }

    public function test_supplier_show_categories_keep_global_category_counts(): void
    {
        [$supplier, $category] = $this->supplierWithProducts(2);
        // Another Supplier's Products in the same Category count globally.
        Product::factory()->count(3)->create(['category_id' => $category->id]);

        $response = $this->getJson("/api/v1/public/suppliers/{$supplier->id}?includes[]=categories&includes[]=products")->assertOk();

        $this->assertSame([$category->id], collect($response->json('data.categories'))->pluck('id')->all());
        $this->assertSame(6, $response->json('data.categories.0.products_count'));
        $this->assertCount(3, $response->json('data.products'));
    }

    // ------------------------------------------------------------------ Category children: Index = Show in every context

    public function test_category_children_preview_is_the_same_on_index_and_show_in_every_context(): void
    {
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $children = Category::factory()->count(6)->create(['parent_id' => $parent->id]);
        $children->each(fn ($child) => Product::factory()->create(['category_id' => $child->id]));

        $public = fn ($uri) => $this->getJson($uri);
        $admin = fn ($uri) => $this->admin($uri);

        foreach (['public' => $public, 'admin' => $admin] as $context => $get) {
            $prefix = $context === 'public' ? '/api/v1/public' : '/api/v1/admin';
            $show = collect($get("{$prefix}/categories/{$parent->id}?includes[]=children&children_limit=5")->assertOk()->json('data.children'))->pluck('id')->all();
            $index = collect($get("{$prefix}/categories?parent_only=1&includes[]=children&children_limit=5")->assertOk()->json('data'))
                ->firstWhere('id', $parent->id)['children'];

            $this->assertCount(5, $show, $context);
            $this->assertSame($show, collect($index)->pluck('id')->all(), $context);
        }

        app(CategoryService::class)->softDeleteCategory($parent);

        $index = collect($this->admin('/api/v1/admin/categories/trashed?children_limit=5')->assertOk()->json('data'))->firstWhere('id', $parent->id)['children'];
        $this->assertCount(5, $index);
    }

    public function test_trashed_category_children_preview_is_the_same_on_index_and_show(): void
    {
        $this->skipDisabledEndpoint();

        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $children = Category::factory()->count(6)->create(['parent_id' => $parent->id]);
        $children->each(fn ($child) => Product::factory()->create(['category_id' => $child->id]));
        app(CategoryService::class)->softDeleteCategory($parent);

        $show = collect($this->admin("/api/v1/admin/categories/trashed/{$parent->id}?includes[]=children&children_limit=5")->assertOk()->json('data.children'))->pluck('id')->all();
        $index = collect($this->admin('/api/v1/admin/categories/trashed?children_limit=5')->assertOk()->json('data'))->firstWhere('id', $parent->id)['children'];

        $this->assertCount(5, $show);
        $this->assertSame($show, collect($index)->pluck('id')->all());
    }

    // ------------------------------------------------------------------ Category products: six contexts

    /**
     * Parent P with direct + Child Products and ineligible variants.
     *
     * @return array<string, mixed>
     */
    private function categoryTree(): array
    {
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $childA = Category::factory()->create(['parent_id' => $parent->id]);
        $childB = Category::factory()->create(['parent_id' => $parent->id]);
        $hiddenChild = Category::factory()->create(['parent_id' => $parent->id, 'is_visible' => false]);
        $deletedChild = Category::factory()->create(['parent_id' => $parent->id]);
        $hiddenSupplier = Supplier::factory()->create(['is_visible' => false]);

        $day = 0;
        $make = function (Category $category, array $attributes = []) use (&$day) {
            return Product::factory()->create(array_merge([
                'category_id' => $category->id,
                'created_at' => now()->subDays(50 - $day++),
                'featured_from' => null,
                'featured_until' => null,
            ], $attributes));
        };

        // Oldest but currently Featured: first in the Admin order, last in the public order.
        $featured = $make($parent, ['featured_from' => now()->subDay(), 'featured_until' => now()->addDay()]);
        $eligible = [$featured->id, $make($parent)->id, $make($childA)->id, $make($childA)->id, $make($childB)->id, $make($childB)->id];

        $hiddenProduct = $make($parent, ['is_visible' => false]);
        $inHiddenChild = $make($hiddenChild);
        $ofHiddenSupplier = $make($parent, ['supplier_id' => $hiddenSupplier->id]);
        $inDeletedChild = $make($deletedChild);
        $deletedProduct = $make($parent);

        app(ProductService::class)->softDeleteProduct($deletedProduct);
        app(CategoryService::class)->softDeleteCategory($deletedChild);

        return [
            'parent' => $parent,
            'childA' => $childA,
            'featured' => $featured,
            'public' => $eligible,
            'adminOnly' => [$hiddenProduct->id, $inHiddenChild->id, $ofHiddenSupplier->id],
            'never' => [$inDeletedChild->id, $deletedProduct->id],
        ];
    }

    private function categoryPreview(TestResponse $response, ?int $categoryId = null): array
    {
        $category = $categoryId === null
            ? $response->json('data')
            : collect($response->json('data'))->firstWhere('id', $categoryId);

        return collect($category['products'])->pluck('id')->all();
    }

    public function test_public_category_products_preview_index_and_show(): void
    {
        $tree = $this->categoryTree();
        $parent = $tree['parent'];
        $other = Category::factory()->create(['image' => 'categories/o.jpg']);
        Product::factory()->count(5)->create(['category_id' => $other->id]);

        // Public Product Index filtered by this Category is the reference (same eligibility +
        // canonical order; the disabled Category -> Products route delegates to it).
        $dedicated = collect($this->getJson("/api/v1/public/products?category_ids[]={$parent->id}&paginate=0&limit=16")->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing($tree['public'], $dedicated);
        // Public order is newest first: the oldest (Featured) Product is last.
        $this->assertSame($tree['featured']->id, $dedicated[array_key_last($dedicated)]);

        // Show: default 4, custom limit, products_count = FULL count.
        $show = $this->getJson("/api/v1/public/categories/{$parent->id}?includes[]=products")->assertOk();
        $this->assertSame(array_slice($dedicated, 0, 4), $this->categoryPreview($show));
        $this->assertSame(6, $show->json('data.products_count'));
        $this->assertNoForeignKeys($show->json('data.products'));
        $this->assertArrayNotHasKey('meta', $show->json());

        $show = $this->getJson("/api/v1/public/categories/{$parent->id}?includes[]=products&products_limit=16")->assertOk();
        $this->assertSame($dedicated, $this->categoryPreview($show));

        // Child: direct Products only.
        $childShow = $this->getJson("/api/v1/public/categories/{$tree['childA']->id}?includes[]=products")->assertOk();
        $this->assertEqualsCanonicalizing(array_slice($tree['public'], 2, 2), $this->categoryPreview($childShow));

        // Index: per-Category limit, same preview as Show, no featured_reference_time exposed.
        $index = $this->getJson('/api/v1/public/categories?parent_only=1&includes[]=products&products_limit=3')->assertOk();
        $this->assertSame(array_slice($dedicated, 0, 3), $this->categoryPreview($index, $parent->id));
        $this->assertCount(3, $this->categoryPreview($index, $other->id));
        $this->assertSame(6, collect($index->json('data'))->firstWhere('id', $parent->id)['products_count']);
        $this->assertArrayNotHasKey('featured_reference_time', $index->json('meta'));

        // Children + products together; nested Children carry no products preview.
        $both = $this->getJson("/api/v1/public/categories/{$parent->id}?includes[]=children&includes[]=products")->assertOk();
        $this->assertCount(4, $both->json('data.products'));
        foreach ($both->json('data.children') as $child) {
            $this->assertArrayNotHasKey('products', $child);
        }

        $this->assertArrayNotHasKey('products', $this->getJson("/api/v1/public/categories/{$parent->id}")->json('data'));
    }

    public function test_admin_category_products_preview_index_and_show_include_hidden(): void
    {
        $tree = $this->categoryTree();
        $parent = $tree['parent'];
        $other = Category::factory()->create(['image' => 'categories/o.jpg']);
        Product::factory()->count(5)->create(['category_id' => $other->id]);

        $reference = collect($this->admin("/api/v1/admin/products?category_ids[]={$parent->id}&paginate=0&limit=16")->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing(array_merge($tree['public'], $tree['adminOnly']), $reference);
        $this->assertEmpty(array_intersect($tree['never'], $reference));

        $show = $this->admin("/api/v1/admin/categories/{$parent->id}?includes[]=products&products_limit=16")->assertOk();
        $this->assertSame($reference, $this->categoryPreview($show));
        $this->assertSame(9, $show->json('data.products_count'));
        $this->assertNoForeignKeys($show->json('data.products'));

        $this->assertSame(array_slice($reference, 0, 4), $this->categoryPreview($this->admin("/api/v1/admin/categories/{$parent->id}?includes[]=products")->assertOk()));

        $index = $this->admin('/api/v1/admin/categories?limit=16&includes[]=products&products_limit=2')->assertOk();
        $this->assertSame(array_slice($reference, 0, 2), $this->categoryPreview($index, $parent->id));
        $this->assertCount(2, $this->categoryPreview($index, $other->id));
        $this->assertCount(2, $this->categoryPreview($index, $tree['childA']->id));
    }

    public function test_trashed_category_products_preview_index_follows_provenance(): void
    {
        $tree = $this->categoryTree();
        $parent = $tree['parent'];

        // Case B: a Child self-deleted under an ACTIVE Parent.
        $activeParent = Category::factory()->create(['image' => 'categories/a.jpg']);
        $selfDeletedChild = Category::factory()->create(['parent_id' => $activeParent->id]);
        $caseB = Product::factory()->count(2)->create(['category_id' => $selfDeletedChild->id]);
        app(CategoryService::class)->softDeleteCategory($selfDeletedChild);

        app(CategoryService::class)->softDeleteCategory($parent);

        // Expected: Products carrying a deletion cause sourced by this Parent.
        $caused = DB::table('deletion_blocks')
            ->where('blockable_type', (new Product)->getMorphClass())
            ->where('source_type', (new Category)->getMorphClass())
            ->where('source_id', $parent->id)
            ->pluck('blockable_id')->all();

        $index = $this->admin('/api/v1/admin/categories/trashed?includes[]=products&products_limit=16')->assertOk();
        $ids = $this->categoryPreview($index, $parent->id);
        $row = collect($index->json('data'))->firstWhere('id', $parent->id);
        $this->assertEqualsCanonicalizing($caused, $ids);
        // Admin/Trashed previews are newest first (the Featured Product does not lead).
        $newest = Product::withTrashed()->whereIn('id', $caused)->orderByDesc('created_at')->orderByDesc('id')->value('id');
        $this->assertSame($newest, $ids[0]);
        $this->assertNotSame($tree['featured']->id, $ids[0]);
        $this->assertSame(count($caused), $row['products_count']);
        $this->assertNoForeignKeys($row['products']);
        $this->assertEqualsCanonicalizing($caseB->modelKeys(), $this->categoryPreview($index, $selfDeletedChild->id));

        $this->assertCount(4, $this->categoryPreview($this->admin('/api/v1/admin/categories/trashed?includes[]=products')->assertOk(), $parent->id));

        $index = $this->admin('/api/v1/admin/categories/trashed?includes[]=products&products_limit=1')->assertOk();
        $this->assertSame([$ids[0]], $this->categoryPreview($index, $parent->id));
        $this->assertCount(1, $this->categoryPreview($index, $selfDeletedChild->id));
    }

    public function test_trashed_category_products_preview_follows_provenance(): void
    {
        $this->skipDisabledEndpoint();

        $tree = $this->categoryTree();
        $parent = $tree['parent'];

        // Case B: a Child self-deleted under an ACTIVE Parent.
        $activeParent = Category::factory()->create(['image' => 'categories/a.jpg']);
        $selfDeletedChild = Category::factory()->create(['parent_id' => $activeParent->id]);
        $caseB = Product::factory()->count(2)->create(['category_id' => $selfDeletedChild->id]);
        app(CategoryService::class)->softDeleteCategory($selfDeletedChild);

        app(CategoryService::class)->softDeleteCategory($parent);

        // Expected: Products carrying a deletion cause sourced by this Parent.
        $caused = DB::table('deletion_blocks')
            ->where('blockable_type', (new Product)->getMorphClass())
            ->where('source_type', (new Category)->getMorphClass())
            ->where('source_id', $parent->id)
            ->pluck('blockable_id')->all();

        $show = $this->admin("/api/v1/admin/categories/trashed/{$parent->id}?includes[]=products&products_limit=16")->assertOk();
        $ids = $this->categoryPreview($show);
        $this->assertEqualsCanonicalizing($caused, $ids);
        $this->assertSame($tree['featured']->id, $ids[0]);
        $this->assertSame(count($caused), $show->json('data.products_count'));
        $this->assertNoForeignKeys($show->json('data.products'));
        $this->assertCount(4, $this->categoryPreview($this->admin("/api/v1/admin/categories/trashed/{$parent->id}?includes[]=products")->assertOk()));

        // Trashed Index row = Trashed Show preview; each row gets its own limit.
        $index = $this->admin('/api/v1/admin/categories/trashed?includes[]=products&products_limit=16')->assertOk();
        $this->assertSame($ids, $this->categoryPreview($index, $parent->id));
        $this->assertEqualsCanonicalizing($caseB->modelKeys(), $this->categoryPreview($index, $selfDeletedChild->id));

        $index = $this->admin('/api/v1/admin/categories/trashed?includes[]=products&products_limit=1')->assertOk();
        $this->assertSame([$ids[0]], $this->categoryPreview($index, $parent->id));
        $this->assertCount(1, $this->categoryPreview($index, $selfDeletedChild->id));

        // Case B Child Show: its own direct Products only.
        $childShow = $this->admin("/api/v1/admin/categories/trashed/{$selfDeletedChild->id}?includes[]=products")->assertOk();
        $this->assertEqualsCanonicalizing($caseB->modelKeys(), $this->categoryPreview($childShow));
    }

    public function test_category_products_include_validation(): void
    {
        $category = Category::factory()->create(['image' => 'categories/c.jpg']);
        // Non-empty, so the public Show is available.
        Product::factory()->create(['category_id' => $category->id]);
        $trashed = Category::factory()->create(['image' => 'categories/t.jpg']);
        app(CategoryService::class)->softDeleteCategory($trashed);

        $gets = [
            fn ($q) => $this->getJson("/api/v1/public/categories/{$category->id}?{$q}"),
            fn ($q) => $this->getJson("/api/v1/public/categories?{$q}"),
            fn ($q) => $this->admin("/api/v1/admin/categories/{$category->id}?{$q}"),
            fn ($q) => $this->admin("/api/v1/admin/categories?{$q}"),
            fn ($q) => $this->admin("/api/v1/admin/categories/trashed?{$q}"),
        ];

        foreach ($gets as $get) {
            $this->assertCategoryProductsIncludeValidation($get);
        }
    }

    public function test_trashed_category_show_products_include_validation(): void
    {
        $this->skipDisabledEndpoint();

        $trashed = Category::factory()->create(['image' => 'categories/t.jpg']);
        app(CategoryService::class)->softDeleteCategory($trashed);

        $this->assertCategoryProductsIncludeValidation(fn ($q) => $this->admin("/api/v1/admin/categories/trashed/{$trashed->id}?{$q}"));
    }

    private function assertCategoryProductsIncludeValidation(callable $get): void
    {
        $get('includes[]=products&products_limit=17')->assertUnprocessable()->assertJsonValidationErrors(['products_limit']);
        $get('includes[]=products&products_limit=0')->assertUnprocessable()->assertJsonValidationErrors(['products_limit']);
        $get('includes[]=suppliers')->assertUnprocessable();
        $get('includes[]=products&products_limit=16')->assertOk();
    }

    public function test_category_products_preview_query_count_is_flat_and_resources_are_query_free(): void
    {
        $makeParent = function () {
            $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
            $child = Category::factory()->create(['parent_id' => $parent->id]);
            Product::factory()->count(3)->create(['category_id' => $parent->id]);
            Product::factory()->count(3)->create(['category_id' => $child->id]);

            return $parent;
        };

        $makeParent();
        $makeParent();
        app(CategoryService::class)->softDeleteCategory($makeParent());

        $uris = [
            '/api/v1/public/categories?limit=16&includes[]=products&includes[]=children',
            '/api/v1/admin/categories?limit=16&includes[]=products&includes[]=children',
            '/api/v1/admin/categories/trashed?limit=16&includes[]=products',
        ];

        $before = [];
        foreach ($uris as $uri) {
            $this->admin($uri)->assertOk();
            $before[$uri] = $this->countQueries(fn () => $this->admin($uri)->assertOk());
        }

        foreach (range(1, 4) as $i) {
            $makeParent();
            app(CategoryService::class)->softDeleteCategory($makeParent());
        }

        foreach ($uris as $uri) {
            $this->assertSame($before[$uri], $this->countQueries(fn () => $this->admin($uri)->assertOk()), $uri);
        }

        $request = Request::create('/');
        $parent = $makeParent();

        foreach ([QueryContext::PUBLIC, QueryContext::ADMIN] as $context) {
            $prepared = Category::findForResource($parent->id, $context, ['products', 'children'], ['products' => 3]);
            $this->assertCount(3, $prepared->products);
            $this->assertSame(0, $this->countQueries(fn () => json_encode((new CategoryResource($prepared))->toResponse($request)->getData())), $context);
        }
    }

    // ------------------------------------------------------------------ Performance

    private function countQueries(callable $request): int
    {
        $count = 0;
        DB::listen(function ($query) use (&$count) {
            // Sanctum's last_used_at update is time-dependent auth bookkeeping, not preview work.
            if (! str_contains($query->sql, 'personal_access_tokens')) {
                $count++;
            }
        });

        $request();

        return $count;
    }

    public function test_supplier_index_preview_query_count_does_not_grow_with_suppliers(): void
    {
        $this->supplierWithProducts(5);
        $this->supplierWithProducts(5);

        $uri = '/api/v1/public/suppliers?limit=16&includes[]=products&includes[]=categories&products_limit=3';
        $this->getJson($uri)->assertOk();
        $small = $this->countQueries(fn () => $this->getJson($uri)->assertOk()->assertJsonCount(2, 'data'));

        foreach (range(1, 5) as $i) {
            $this->supplierWithProducts(5);
        }

        $large = $this->countQueries(fn () => $this->getJson($uri)->assertOk()->assertJsonCount(7, 'data'));
        $this->assertSame($small, $large);

        // Admin + Trashed (warm-up first: the first authenticated request resolves the token).
        // Baseline Trashed collection must be non-empty so its eager loads run.
        [$firstTrashed] = $this->supplierWithProducts(2);
        app(SupplierService::class)->softDeleteSupplier($firstTrashed);

        foreach (['/api/v1/admin/suppliers', '/api/v1/admin/suppliers/trashed'] as $base) {
            $adminUri = "{$base}?limit=16&includes[]=products&includes[]=categories";
            $this->admin($adminUri)->assertOk();
            $before = $this->countQueries(fn () => $this->admin($adminUri)->assertOk());

            $supplier = Supplier::factory()->create();
            Product::factory()->count(3)->create(['supplier_id' => $supplier->id]);
            if (str_ends_with($base, 'trashed')) {
                app(SupplierService::class)->softDeleteSupplier($supplier);
                [$another] = $this->supplierWithProducts(2);
                app(SupplierService::class)->softDeleteSupplier($another);
            }

            $after = $this->countQueries(fn () => $this->admin($adminUri)->assertOk());
            $this->assertSame($before, $after, $base);
        }
    }

    public function test_prepared_resources_execute_no_queries(): void
    {
        [$supplier] = $this->supplierWithProducts(5);
        $request = Request::create('/');

        foreach ([QueryContext::PUBLIC, QueryContext::ADMIN] as $context) {
            $prepared = Supplier::findForResource($supplier->id, $context, ['products'], ['products' => 3]);
            app(SupplierService::class)->loadDerivedCategories($prepared, $context, 2);

            $queries = $this->countQueries(fn () => json_encode((new SupplierResource($prepared))->toResponse($request)->getData()));
            $this->assertSame(0, $queries, $context);
        }

        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        Category::factory()->count(3)->create(['parent_id' => $parent->id]);
        $prepared = Category::findForResource($parent->id, QueryContext::ADMIN, ['children'], ['children' => 2]);

        $this->assertSame(0, $this->countQueries(fn () => json_encode((new CategoryResource($prepared))->toResponse($request)->getData())));
    }
}
