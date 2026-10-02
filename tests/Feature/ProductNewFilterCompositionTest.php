<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `new=1` / `new=0` are SQL filters on new_started_at (+ configured 72 h, inclusive boundary)
 * and compose with every other Product index filter, cursor pagination and includes in the
 * Admin, Public and Trashed collections.
 */
class ProductNewFilterCompositionTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    private Supplier $supplierA;

    private Supplier $supplierB;

    private Category $parent;

    private Category $child;

    /** @var array<string, Product> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->supplierA = Supplier::factory()->create(['name' => 'معرض النور', 'manager' => 'أحمد']);
        $this->supplierB = Supplier::factory()->create(['name' => 'معرض الأمل', 'manager' => 'محمود']);
        $this->parent = Category::factory()->create(['name' => 'غرف', 'image' => 'categories/p.jpg']);
        $this->child = Category::factory()->create(['name' => 'سفرة', 'parent_id' => $this->parent->id]);

        $featured = ['featured_from' => now()->subDay(), 'featured_until' => now()->addDay()];

        // name => [supplier, category, new_started_at offset in seconds, featured?, price]
        $this->make('newFeaturedA', $this->supplierA, $this->child, -3600, $featured, 500);
        $this->make('oldFeaturedA', $this->supplierA, $this->parent, -100 * 3600, $featured, 700);
        $this->make('oldPlainA', $this->supplierA, $this->parent, -200 * 3600, [], 300);
        $this->make('boundaryB', $this->supplierB, $this->child, -72 * 3600, $featured, 900);
        $this->make('expiredB', $this->supplierB, $this->child, -72 * 3600 - 1, $featured, 950);
    }

    private function make(string $key, Supplier $supplier, Category $category, int $offset, array $attrs, float $price): void
    {
        $product = Product::factory()->create(array_merge([
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'price' => $price,
            'name' => $key,
        ], $attrs));
        $product->forceFill(['new_started_at' => now()->addSeconds($offset)])->save();
        ProductImage::create(['product_id' => $product->id, 'path' => "product_images/{$key}.jpg", 'is_primary' => true]);

        $this->p[$key] = $product;
    }

    private function ids(string $uri): array
    {
        return collect($this->withHeaders($this->headers)->getJson($uri)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    }

    private function idsOf(string ...$keys): array
    {
        return collect($keys)->map(fn ($k) => $this->p[$k]->id)->sort()->values()->all();
    }

    public function test_exact_reported_admin_request_new_0(): void
    {
        $response = $this->withHeaders($this->headers)
            ->getJson("/api/v1/admin/products?supplier_ids[]={$this->supplierA->id}&new=0&featured=1&limit=2&includes[]=mainImage")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total_count', 1)
            ->assertJsonPath('meta.count', 1);

        $this->assertSame([$this->p['oldFeaturedA']->id], collect($response->json('data'))->pluck('id')->all());
        $this->assertSame('product_images/oldFeaturedA.jpg', str($response->json('data.0.mainImage.url'))->after('storage/')->toString());
    }

    public function test_same_request_with_new_1(): void
    {
        $this->assertSame(
            $this->idsOf('newFeaturedA'),
            $this->ids("/api/v1/admin/products?supplier_ids[]={$this->supplierA->id}&new=1&featured=1&limit=2&includes[]=mainImage")
        );
    }

    public function test_inclusive_72_hour_boundary(): void
    {
        $this->assertSame($this->idsOf('newFeaturedA', 'boundaryB'), $this->ids('/api/v1/admin/products?new=1&limit=16'));
        $this->assertSame($this->idsOf('oldFeaturedA', 'oldPlainA', 'expiredB'), $this->ids('/api/v1/admin/products?new=0&limit=16'));
    }

    public function test_new_composes_with_category_search_price_and_featured_0(): void
    {
        // Parent expands to its Child.
        $this->assertSame($this->idsOf('newFeaturedA', 'boundaryB'), $this->ids("/api/v1/admin/products?category_ids[]={$this->parent->id}&new=1&limit=16"));
        $this->assertSame($this->idsOf('oldFeaturedA', 'oldPlainA', 'expiredB'), $this->ids("/api/v1/admin/products?category_ids[]={$this->parent->id}&new=0&limit=16"));
        $this->assertSame($this->idsOf('expiredB'), $this->ids("/api/v1/admin/products?category_ids[]={$this->child->id}&new=0&limit=16"));

        // Search (Supplier name) + new.
        $this->assertSame($this->idsOf('oldFeaturedA', 'oldPlainA'), $this->ids('/api/v1/admin/products?search='.urlencode('النور').'&new=0&limit=16'));

        // Price ranges + new.
        $this->assertSame($this->idsOf('oldFeaturedA', 'expiredB'), $this->ids('/api/v1/admin/products?price_ranges[0][min]=600&new=0&featured=1&limit=16'));

        // featured=0 + new=0.
        $this->assertSame($this->idsOf('oldPlainA'), $this->ids('/api/v1/admin/products?new=0&featured=0&limit=16'));
    }

    public function test_new_0_cursor_traversal_and_paginate_0(): void
    {
        $first = $this->withHeaders($this->headers)->getJson('/api/v1/admin/products?new=0&limit=2&includes[]=mainImage')->assertOk();
        $this->assertSame(3, $first->json('meta.total_count'));
        $this->assertCount(2, $first->json('data'));

        $cursor = $first->json('meta.next_cursor');
        $ref = $first->json('meta.featured_reference_time');
        $second = $this->withHeaders($this->headers)
            ->getJson("/api/v1/admin/products?new=0&limit=2&includes[]=mainImage&cursor={$cursor}&featured_reference_time={$ref}")
            ->assertOk();

        $all = collect($first->json('data'))->merge($second->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertSame($this->idsOf('oldFeaturedA', 'oldPlainA', 'expiredB'), $all);

        $oneShot = $this->withHeaders($this->headers)->getJson('/api/v1/admin/products?new=0&paginate=0&includes[]=mainImage')->assertOk();
        $this->assertTrue(array_is_list($oneShot->json('data')));
        $this->assertArrayNotHasKey('featured_reference_time', $oneShot->json('meta'));
        $this->assertSame(3, $oneShot->json('meta.total_count'));
    }

    public function test_public_collection_applies_new_on_eligible_products_only(): void
    {
        app(ProductService::class)->hideProduct($this->p['oldFeaturedA']);

        $this->assertSame([], $this->ids("/api/v1/public/products?supplier_ids[]={$this->supplierA->id}&new=0&featured=1&limit=2&includes[]=mainImage"));
        $this->assertSame($this->idsOf('newFeaturedA'), $this->ids("/api/v1/public/products?supplier_ids[]={$this->supplierA->id}&new=1&featured=1&limit=2&includes[]=mainImage"));
        $this->assertSame($this->idsOf('oldPlainA', 'expiredB'), $this->ids('/api/v1/public/products?new=0&limit=16'));
    }

    public function test_trashed_collection_supports_new(): void
    {
        app(ProductService::class)->softDeleteProduct($this->p['newFeaturedA']);
        app(ProductService::class)->softDeleteProduct($this->p['oldPlainA']);

        $this->assertSame($this->idsOf('newFeaturedA'), $this->ids('/api/v1/admin/products/trashed?new=1&limit=16'));
        $this->assertSame($this->idsOf('oldPlainA'), $this->ids("/api/v1/admin/products/trashed?new=0&supplier_ids[]={$this->supplierA->id}&includes[]=mainImage&limit=16"));

        $response = $this->withHeaders($this->headers)->getJson('/api/v1/admin/products/trashed?new=0')->assertOk();
        $this->assertSame(2, $response->json('meta.total_trashed'));
        $this->assertSame(1, $response->json('meta.total_count'));
    }

    public function test_invalid_new_value_is_422(): void
    {
        $this->withHeaders($this->headers)->getJson('/api/v1/admin/products?new=maybe')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new']);
    }
}
