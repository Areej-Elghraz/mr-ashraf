<?php

namespace Tests\Feature;

use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * `delivery.all_governorates`: true only when delivery is available and the Product's delivery
 * areas cover every existing Governorate (none existing => false). Computed in SQL by the
 * Product query/loading logic; `delivery.areas` is unchanged.
 */
class ProductAllGovernoratesTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    private Supplier $supplier;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->supplier = Supplier::factory()->create();
        $this->category = Category::factory()->create(['image' => 'categories/p.jpg']);
    }

    private function governorates(int $count): array
    {
        $ids = [];
        $existing = DB::table('governorates')->count();

        for ($i = $existing + 1; $i <= $existing + $count; $i++) {
            $ids[] = DB::table('governorates')->insertGetId(['name' => "محافظة {$i}"]);
        }

        return $ids;
    }

    private function product(array $areaIds, bool $deliveryAvailable = true, array $attributes = []): Product
    {
        $product = Product::factory()->create(array_merge([
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->category->id,
            'delivery_available' => $deliveryAvailable,
            'delivery_from_days' => $deliveryAvailable ? 1 : null,
            'delivery_to_days' => $deliveryAvailable ? 3 : null,
        ], $attributes));
        $product->deliveryAreas()->sync($areaIds);
        ProductImage::create(['product_id' => $product->id, 'path' => 'product_images/a.jpg', 'is_primary' => true]);

        return $product;
    }

    private function publicShowFlag(Product $product): mixed
    {
        return $this->getJson("/api/v1/public/products/{$product->id}")->assertOk()->json('data.delivery.all_governorates');
    }

    private function adminShowFlag(Product $product): mixed
    {
        return $this->withHeaders($this->headers)->getJson("/api/v1/admin/products/{$product->id}")->assertOk()->json('data.delivery.all_governorates');
    }

    public function test_product_with_every_governorate_is_true(): void
    {
        $product = $this->product($this->governorates(3));

        $this->assertTrue($this->publicShowFlag($product));
        $this->assertTrue($this->adminShowFlag($product));
    }

    public function test_product_with_some_governorates_is_false(): void
    {
        $ids = $this->governorates(3);
        $product = $this->product([$ids[0], $ids[2]]);

        $this->assertFalse($this->publicShowFlag($product));
        $this->assertFalse($this->adminShowFlag($product));
    }

    public function test_product_with_no_governorates_is_false(): void
    {
        $this->governorates(3);
        $product = $this->product([]);

        $this->assertFalse($this->publicShowFlag($product));
        $this->assertFalse($this->adminShowFlag($product));
    }

    public function test_delivery_unavailable_is_false_even_with_every_governorate_linked(): void
    {
        // Legacy rows may still hold areas; the service clears them on update, the flag ignores them.
        $product = $this->product($this->governorates(2), false);

        $response = $this->getJson("/api/v1/public/products/{$product->id}?includes[]=deliveryAreas")->assertOk();

        $this->assertFalse($response->json('data.delivery.all_governorates'));
        $this->assertSame([], $response->json('data.delivery.areas'));
        $this->assertNull($response->json('data.delivery.period'));
        $this->assertFalse($this->adminShowFlag($product));
    }

    public function test_no_governorates_in_the_system_is_false(): void
    {
        $product = $this->product([]);

        $this->assertSame(0, DB::table('governorates')->count());
        $this->assertFalse($this->publicShowFlag($product));
        $this->assertFalse($this->adminShowFlag($product));
    }

    public function test_adding_a_governorate_makes_a_previously_complete_product_false(): void
    {
        $product = $this->product($this->governorates(2));
        $this->assertTrue($this->publicShowFlag($product));

        $this->governorates(1);

        $this->assertFalse($this->publicShowFlag($product));
        $this->assertFalse($this->adminShowFlag($product));
        $this->assertSame(2, $product->deliveryAreas()->count());
    }

    public function test_delivery_areas_are_unchanged_and_the_flag_is_present_without_the_include(): void
    {
        $ids = $this->governorates(2);
        $product = $this->product($ids);

        $withAreas = $this->getJson("/api/v1/public/products/{$product->id}?includes[]=deliveryAreas")->assertOk();
        $this->assertSame(
            [['id' => $ids[0], 'name' => 'محافظة 1'], ['id' => $ids[1], 'name' => 'محافظة 2']],
            $withAreas->json('data.delivery.areas')
        );
        $this->assertSame(
            ['available', 'areas', 'all_governorates', 'period'],
            array_keys($withAreas->json('data.delivery'))
        );
        $this->assertSame(['from_days' => 1, 'to_days' => 3], $withAreas->json('data.delivery.period'));

        // Without the include `areas` stays absent (as before); the flag is still there.
        $withoutAreas = $this->getJson("/api/v1/public/products/{$product->id}")->assertOk();
        $this->assertSame(['available', 'all_governorates', 'period'], array_keys($withoutAreas->json('data.delivery')));
        $this->assertTrue($withoutAreas->json('data.delivery.all_governorates'));
    }

    public function test_public_and_admin_collections_including_cursor_and_paginate_false(): void
    {
        $ids = $this->governorates(2);
        $all = $this->product($ids);
        $some = $this->product([$ids[0]]);
        $off = $this->product($ids, false);

        $expected = [$all->id => true, $some->id => false, $off->id => false];

        foreach ([
            '/api/v1/public/products',
            '/api/v1/public/products?paginate=0',
            '/api/v1/public/products?includes[]=deliveryAreas&includes[]=supplier',
            '/api/v1/admin/products',
            '/api/v1/admin/products?paginate=0&includes[]=deliveryAreas',
        ] as $url) {
            $data = $this->withHeaders($this->headers)->getJson($url)->assertOk()->json('data');

            $this->assertSame($expected, collect($data)->pluck('delivery.all_governorates', 'id')->sortKeys()->all(), $url);
        }

        $all->delete();
        $trashed = $this->withHeaders($this->headers)->getJson('/api/v1/admin/products/trashed')->assertOk()->json('data');
        $this->assertSame([$all->id => true], collect($trashed)->pluck('delivery.all_governorates', 'id')->all());
    }

    public function test_cursor_second_page_keeps_the_flag(): void
    {
        $ids = $this->governorates(2);
        $first = $this->product($ids, true, ['created_at' => now()->subMinute()]);
        $second = $this->product([$ids[1]]);

        $page1 = $this->getJson('/api/v1/public/products?limit=1')->assertOk();
        $this->assertSame([$second->id => false], collect($page1->json('data'))->pluck('delivery.all_governorates', 'id')->all());

        $page2 = $this->getJson($page1->json('links.next'))->assertOk();
        $this->assertSame([$first->id => true], collect($page2->json('data'))->pluck('delivery.all_governorates', 'id')->all());
    }

    public function test_nested_product_endpoints(): void
    {
        $ids = $this->governorates(2);
        $otherCategory = Category::factory()->create(['image' => 'categories/o.jpg']);

        $base = $this->product($ids);
        $similar = $this->product($ids);
        $other = $this->product([$ids[0]], true, ['category_id' => $otherCategory->id]);

        $this->assertSame(
            [$similar->id => true],
            collect($this->getJson("/api/v1/public/products/{$base->id}/similar-products")->assertOk()->json('data'))
                ->pluck('delivery.all_governorates', 'id')->all()
        );
        $this->assertSame(
            [$other->id => false],
            collect($this->getJson("/api/v1/public/products/{$base->id}/supplier-other-products")->assertOk()->json('data'))
                ->pluck('delivery.all_governorates', 'id')->all()
        );
        $this->assertSame(
            [$base->id => true, $similar->id => true, $other->id => false],
            collect($this->getJson("/api/v1/public/suppliers/{$this->supplier->id}/products")->assertOk()->json('data'))
                ->pluck('delivery.all_governorates', 'id')->sortKeys()->all()
        );
    }

    public function test_products_embedded_in_supplier_and_category_resources(): void
    {
        $ids = $this->governorates(2);
        $all = $this->product($ids);
        $some = $this->product([$ids[1]]);
        $expected = [$all->id => true, $some->id => false];

        foreach ([
            ['/api/v1/public/suppliers?includes[]=products', 'data.0.products'],
            ["/api/v1/public/suppliers/{$this->supplier->id}?includes[]=products", 'data.products'],
            ['/api/v1/admin/suppliers?includes[]=products', 'data.0.products'],
            ['/api/v1/public/categories?includes[]=products', 'data.0.products'],
            ["/api/v1/public/categories/{$this->category->id}?includes[]=products", 'data.products'],
            ['/api/v1/admin/categories?includes[]=products', 'data.0.products'],
        ] as [$url, $path]) {
            $products = $this->withHeaders($this->headers)->getJson($url)->assertOk()->json($path);

            $this->assertSame($expected, collect($products)->pluck('delivery.all_governorates', 'id')->sortKeys()->all(), $url);
        }
    }

    public function test_admin_store_and_update_responses(): void
    {
        $ids = $this->governorates(2);

        $created = $this->withHeaders($this->headers)->post('/api/v1/admin/products', [
            'name' => 'كنبة',
            'price' => '1500',
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->category->id,
            'delivery_available' => '1',
            'delivery_from_days' => '1',
            'delivery_to_days' => '2',
            'delivery_areas' => $ids,
            'images' => [['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => '1']],
        ])->assertCreated();

        $this->assertTrue($created->json('data.delivery.all_governorates'));
        $this->assertSame($ids, array_column($created->json('data.delivery.areas'), 'id'));

        $id = $created->json('data.id');

        $updated = $this->withHeaders($this->headers)->patchJson("/api/v1/admin/products/{$id}", ['delivery_areas' => [$ids[0]]])->assertOk();
        $this->assertFalse($updated->json('data.delivery.all_governorates'));
        $this->assertSame([$ids[0]], array_column($updated->json('data.delivery.areas'), 'id'));

        $off = $this->withHeaders($this->headers)->patchJson("/api/v1/admin/products/{$id}", ['delivery_available' => false])->assertOk();
        $this->assertFalse($off->json('data.delivery.all_governorates'));
        $this->assertSame(0, Product::find($id)->deliveryAreas()->count());
    }

    public function test_admin_single_product_mutation_responses(): void
    {
        $product = $this->product($this->governorates(2), true, [
            'featured_from' => now()->subDay(),
            'featured_until' => now()->addDay(),
        ]);
        $admin = fn (string $method, string $uri, array $data = []) => $this->withHeaders($this->headers)
            ->json($method, "/api/v1/admin/products/{$product->id}{$uri}", $data)
            ->assertSuccessful()
            ->json('data.delivery.all_governorates');

        $this->assertTrue($admin('POST', '/hide'));
        $this->assertTrue($admin('POST', '/show'));
        $this->assertTrue($admin('POST', '/cancel-featured'));
        $this->assertTrue($admin('POST', '/cancel-featured'));
        $this->assertTrue($admin('POST', '/images', ['image' => UploadedFile::fake()->image('b.jpg')]));
        $this->assertTrue($admin('POST', '/images/change-primary', ['image' => UploadedFile::fake()->image('c.jpg')]));
        $secondary = $product->images()->where('is_primary', false)->firstOrFail();
        $this->assertTrue($admin('PATCH', "/images/{$secondary->id}/set-primary"));
        $this->assertTrue($admin('DELETE', '/images/'.$product->images()->where('is_primary', false)->value('id')));
        $this->assertTrue($admin('DELETE', '', ['confirm' => true]));
        $this->assertTrue($admin('POST', '/restore'));
    }

    public function test_query_counts_do_not_grow_with_products_or_parents_in_any_product_response(): void
    {
        $ids = $this->governorates(3);
        $otherCategory = Category::factory()->create(['image' => 'categories/o.jpg']);

        $base = $this->product($ids);
        $this->product([$ids[0]]);
        $this->product($ids, true, ['category_id' => $otherCategory->id]);
        $this->trashedParentsWithProducts($ids, 1);

        $s = $this->supplier->id;
        $c = $this->category->id;
        $endpoints = [
            '/api/v1/public/products?limit=16&includes[]=deliveryAreas&includes[]=supplier&includes[]=category' => 'data',
            '/api/v1/public/products?paginate=0&limit=16' => 'data',
            '/api/v1/admin/products?limit=16&includes[]=deliveryAreas' => 'data',
            '/api/v1/admin/products/trashed?limit=16&includes[]=deliveryAreas' => 'data',
            "/api/v1/public/products/{$base->id}/similar-products?limit=16" => 'data',
            "/api/v1/public/products/{$base->id}/supplier-other-products?limit=16" => 'data',
            "/api/v1/public/suppliers/{$s}/products?limit=16" => 'data',
            '/api/v1/public/suppliers?limit=16&includes[]=products&products_limit=16' => 'data.*.products',
            "/api/v1/public/suppliers/{$s}?includes[]=products&products_limit=16" => 'data.products',
            '/api/v1/admin/suppliers?limit=16&includes[]=products&products_limit=16' => 'data.*.products',
            "/api/v1/admin/suppliers/{$s}?includes[]=products&products_limit=16" => 'data.products',
            '/api/v1/admin/suppliers/trashed?limit=16&includes[]=products&products_limit=16' => 'data.*.products',
            '/api/v1/public/categories?limit=16&includes[]=products&products_limit=16' => 'data.*.products',
            "/api/v1/public/categories/{$c}?includes[]=products&products_limit=16" => 'data.products',
            '/api/v1/admin/categories?limit=16&includes[]=products&products_limit=16' => 'data.*.products',
            '/api/v1/admin/categories/trashed?limit=16&includes[]=products&products_limit=16' => 'data.*.products',
        ];

        // [queries, serialized products] per endpoint; every product carries a boolean flag.
        $measure = function () use ($endpoints): array {
            $result = [];

            foreach ($endpoints as $url => $path) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $json = $this->withHeaders($this->headers)->getJson($url)->assertOk()->json();
                $queries = count(DB::getQueryLog());
                DB::disableQueryLog();

                $products = str_contains($path, '*') ? collect(data_get($json, $path))->flatten(1) : collect(data_get($json, $path));
                $this->assertTrue($products->every(fn ($p) => is_bool($p['delivery']['all_governorates'] ?? null)), $url);
                $result[$url] = [$queries, $products->count()];
            }

            return $result;
        };

        $measure(); // Warm-up: the first authenticated request resolves the token.
        $before = $measure();

        // More Products on the same parents, plus new active and trashed parents with Products.
        foreach (range(1, 4) as $i) {
            $this->product($i % 2 ? $ids : [$ids[1]]);
        }
        foreach (range(1, 3) as $i) {
            $this->product($i % 2 ? $ids : [], true, ['category_id' => $otherCategory->id]);
        }
        $newSupplier = Supplier::factory()->create();
        $newCategory = Category::factory()->create(['image' => 'categories/n.jpg']);
        foreach (range(1, 3) as $i) {
            $this->product($ids, $i !== 2, ['supplier_id' => $newSupplier->id, 'category_id' => $newCategory->id]);
        }
        $this->trashedParentsWithProducts($ids, 3);

        $after = $measure();

        foreach ($endpoints as $url => $path) {
            $this->assertSame($before[$url][0], $after[$url][0], "Query count grew: {$url}");
            $this->assertGreaterThan($before[$url][1], $after[$url][1], "No additional products serialized: {$url}");
        }
    }

    /**
     * A Supplier and a Category, each with $count Products, soft-deleted through the admin API
     * (canonical lifecycle provenance), so the Trashed collections and previews have content.
     */
    private function trashedParentsWithProducts(array $areaIds, int $count): void
    {
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create(['image' => 'categories/t.jpg']);

        foreach (range(1, $count) as $i) {
            $this->product($areaIds, true, ['supplier_id' => $supplier->id]);
            $this->product([$areaIds[0]], true, ['category_id' => $category->id]);
        }

        $this->withHeaders($this->headers)->deleteJson("/api/v1/admin/suppliers/{$supplier->id}", ['confirm' => true])->assertOk();
        $this->withHeaders($this->headers)->deleteJson("/api/v1/admin/categories/{$category->id}", ['confirm' => true])->assertOk();
    }

    public function test_an_unprepared_flag_fails_loudly_in_testing(): void
    {
        $product = $this->product($this->governorates(1));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('delivery.all_governorates was not prepared');

        (new ProductResource(Product::findOrFail($product->id)))->toArray(request());
    }

    public function test_an_unprepared_flag_is_reported_outside_local_and_testing(): void
    {
        $product = $this->product($this->governorates(1));
        Exceptions::fake();
        $this->app['env'] = 'production';

        try {
            $data = (new ProductResource(Product::findOrFail($product->id)))->toArray(request());
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertFalse($data['delivery']['all_governorates']);
        Exceptions::assertReported(fn (\LogicException $e) => str_contains($e->getMessage(), 'was not prepared'));

        // Prepared through the canonical loader, the same Product is true and nothing is thrown.
        $prepared = Product::findOrFail($product->id)->loadResourceRelations([], 'admin');
        $this->assertTrue((new ProductResource($prepared))->toArray(request())['delivery']['all_governorates']);
    }

    public function test_featured_filter_and_sorting_are_unaffected(): void
    {
        $ids = $this->governorates(2);
        $plain = $this->product($ids, true, ['created_at' => now()->subMinute()]);
        $featured = $this->product([$ids[0]], true, [
            'created_at' => now()->subHour(),
            'featured_from' => now()->subDay(),
            'featured_until' => now()->addDay(),
        ]);

        // Public order is newest first (the older Featured Product does not lead).
        $data = $this->getJson('/api/v1/public/products')->assertOk()->json('data');
        $this->assertSame([$plain->id, $featured->id], array_column($data, 'id'));
        $this->assertSame([false, true], array_column($data, 'is_featured'));
        $this->assertSame([true, false], array_column(array_column($data, 'delivery'), 'all_governorates'));

        $onlyFeatured = $this->getJson('/api/v1/public/products?featured=1')->assertOk();
        $this->assertSame([$featured->id], array_column($onlyFeatured->json('data'), 'id'));
        $this->assertSame(1, $onlyFeatured->json('meta.total_count'));
    }
}
