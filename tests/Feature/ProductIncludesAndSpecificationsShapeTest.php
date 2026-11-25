<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Admin Product Show honors every validated image include, and empty public
 * specifications serialize as a JSON object on every Product response path
 * (including cursor-paginated collections).
 */
class ProductIncludesAndSpecificationsShapeTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    private Category $category;

    private Supplier $supplier;

    private const NO_SPECIFICATIONS = [
        'base_material' => null,
        'color' => null,
        'size' => null,
        'style_pattern' => null,
        'pieces_count' => null,
        'manufacturing_origin_country' => null,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->category = Category::factory()->create(['image' => 'categories/c.jpg']);
        $this->supplier = Supplier::factory()->create();
    }

    private function product(array $attributes = []): Product
    {
        return Product::factory()->create(array_merge(self::NO_SPECIFICATIONS, [
            'category_id' => $this->category->id,
            'supplier_id' => $this->supplier->id,
        ], $attributes));
    }

    private function productWithImages(): array
    {
        $product = $this->product();
        $primary = $product->images()->create(['path' => 'product_images/primary.jpg', 'is_primary' => true]);
        $galleryA = $product->images()->create(['path' => 'product_images/a.jpg', 'is_primary' => false]);
        $galleryB = $product->images()->create(['path' => 'product_images/b.jpg', 'is_primary' => false]);

        return [$product, $primary, $galleryA, $galleryB];
    }

    private function adminShow(Product $product, string $query = ''): TestResponse
    {
        return $this->withHeaders($this->headers)
            ->getJson("/api/v1/admin/products/{$product->id}{$query}")
            ->assertOk();
    }

    /**
     * A plain browser-style GET (no JSON request body/content type), as the frontend sends
     * when following `links.next`.
     */
    private function browserGet(string $uri): TestResponse
    {
        return $this->get($uri, ['Accept' => 'application/json'])->assertOk();
    }

    private function assertEmptySpecificationsObject(TestResponse $response): void
    {
        $raw = $response->getContent();

        $this->assertStringContainsString('"specifications":{}', $raw);
        $this->assertStringNotContainsString('"specifications":[]', $raw);
    }

    // ------------------------------------------------------------------ Admin Show includes

    public function test_admin_show_includes_main_image(): void
    {
        [$product, $primary] = $this->productWithImages();

        $data = $this->adminShow($product, '?includes[]=mainImage')->json('data');

        $this->assertSame(['id' => $primary->id, 'url' => url('storage/product_images/primary.jpg'), 'is_primary' => true], $data['mainImage']);
        $this->assertArrayNotHasKey('galleryImages', $data);
        $this->assertArrayNotHasKey('images', $data);
    }

    public function test_admin_show_includes_gallery_images(): void
    {
        [$product, , $galleryA, $galleryB] = $this->productWithImages();

        $data = $this->adminShow($product, '?includes[]=galleryImages')->json('data');

        $this->assertEqualsCanonicalizing([$galleryA->id, $galleryB->id], array_column($data['galleryImages'], 'id'));
        $this->assertSame([false, false], array_column($data['galleryImages'], 'is_primary'));
        $this->assertArrayNotHasKey('mainImage', $data);
        $this->assertArrayNotHasKey('images', $data);
    }

    public function test_admin_show_includes_main_and_gallery_images_together(): void
    {
        [$product, $primary, $galleryA, $galleryB] = $this->productWithImages();

        $data = $this->adminShow($product, '?includes[]=mainImage&includes[]=galleryImages')->json('data');

        $this->assertSame($primary->id, $data['mainImage']['id']);
        $this->assertEqualsCanonicalizing([$galleryA->id, $galleryB->id], array_column($data['galleryImages'], 'id'));
        $this->assertNotContains($primary->id, array_column($data['galleryImages'], 'id'));
        // Admin-only fields are still present.
        $this->assertArrayHasKey('is_visible', $data);
        $this->assertArrayHasKey('deleted_at', $data);
    }

    public function test_admin_show_without_includes_is_unchanged(): void
    {
        [$product] = $this->productWithImages();

        $data = $this->adminShow($product)->json('data');

        $this->assertSame([
            'id', 'name', 'price', 'description', 'delivery', 'specifications', 'is_new', 'is_featured',
            'is_visible', 'featured_from', 'featured_until', 'featured_cancelled_at', 'deleted_at',
        ], array_keys($data));
        $this->assertSame(['value' => null, 'visible' => true], $data['specifications']['color']);
    }

    public function test_admin_show_still_rejects_unsupported_includes(): void
    {
        [$product] = $this->productWithImages();

        $this->withHeaders($this->headers)
            ->getJson("/api/v1/admin/products/{$product->id}?includes[]=reviews")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['includes.0']);
    }

    // ------------------------------------------------------------------ Empty specifications shape

    public function test_empty_specifications_is_object_in_cursor_paginated_public_products(): void
    {
        $this->product();
        $this->product();

        $response = $this->browserGet('/api/v1/public/products?limit=1');

        $this->assertEmptySpecificationsObject($response);
        $this->assertNotNull($response->json('meta.next_cursor'));

        // Continuation page (cursor + reference time from links.next) keeps the same shape.
        $this->assertEmptySpecificationsObject($this->browserGet($response->json('links.next')));
    }

    public function test_empty_specifications_is_object_in_similar_products(): void
    {
        $product = $this->product();
        $this->product();

        $this->assertEmptySpecificationsObject(
            $this->getJson("/api/v1/public/products/{$product->id}/similar-products")->assertOk()
        );
    }

    public function test_empty_specifications_is_object_in_supplier_other_products(): void
    {
        $product = $this->product();
        $otherCategory = Category::factory()->create(['image' => 'categories/o.jpg']);
        $this->product(['category_id' => $otherCategory->id]);

        $this->assertEmptySpecificationsObject(
            $this->getJson("/api/v1/public/products/{$product->id}/supplier-other-products")->assertOk()
        );
    }

    public function test_empty_specifications_is_object_in_supplier_products(): void
    {
        $this->product();

        $this->assertEmptySpecificationsObject(
            $this->getJson("/api/v1/public/suppliers/{$this->supplier->id}/products")->assertOk()
        );
    }

    public function test_empty_specifications_is_object_on_every_other_product_path(): void
    {
        $product = $this->product();

        foreach ([
            '/api/v1/public/products?paginate=0',
            "/api/v1/public/products/{$product->id}",
            "/api/v1/public/categories/{$this->category->id}?includes[]=products",
            "/api/v1/public/suppliers/{$this->supplier->id}?includes[]=products",
        ] as $uri) {
            $this->assertEmptySpecificationsObject($this->getJson($uri)->assertOk());
        }
    }

    public function test_hidden_specifications_only_also_serialize_as_object(): void
    {
        $this->product(['color' => 'بيج / بني', 'color_visible' => false]);

        $this->assertEmptySpecificationsObject($this->getJson('/api/v1/public/products')->assertOk());
    }

    public function test_non_empty_specifications_are_unchanged(): void
    {
        $this->product([
            'color' => 'بيج / بني',
            'size' => '180×200 سم',
            'style_pattern' => 'مودرن',
            'style_pattern_visible' => false,
        ]);

        $public = $this->getJson('/api/v1/public/products')->assertOk();
        $this->assertSame(['color' => 'بيج / بني', 'size' => '180×200 سم'], $public->json('data.0.specifications'));

        $admin = $this->withHeaders($this->headers)->getJson('/api/v1/admin/products')->assertOk();
        $specifications = $admin->json('data.0.specifications');
        $this->assertSame([
            'base_material', 'color', 'size', 'style_pattern', 'pieces_count', 'manufacturing_origin_country',
        ], array_keys($specifications));
        $this->assertSame(['value' => 'مودرن', 'visible' => false], $specifications['style_pattern']);
        $this->assertSame(['value' => 'بيج / بني', 'visible' => true], $specifications['color']);
    }

    // ------------------------------------------------------------------ Collection contract compatibility

    public function test_cursor_collection_envelope_is_unchanged(): void
    {
        [$product] = $this->productWithImages();
        $this->product();

        $response = $this->browserGet('/api/v1/public/products?limit=1&includes[]=mainImage');

        $this->assertSame(['success', 'message', 'data', 'meta', 'links'], array_keys($response->json()));
        $this->assertTrue(array_is_list($response->json('data')));
        $this->assertSame(
            ['path', 'per_page', 'next_cursor', 'prev_cursor', 'featured_reference_time', 'total_count', 'filterable_count', 'count'],
            array_keys($response->json('meta'))
        );
        $this->assertSame(['first', 'last', 'prev', 'next'], array_keys($response->json('links')));
        $this->assertSame(2, $response->json('meta.total_count'));
        $this->assertSame(1, $response->json('meta.count'));
        $this->assertIsInt($response->json('meta.featured_reference_time'));

        // Optional relations stay absent unless requested; requested ones are serialized.
        $item = collect($response->json('data'))->firstWhere('id', $product->id)
            ?? $this->browserGet($response->json('links.next'))->json('data.0');
        $this->assertArrayNotHasKey('supplier', $item);
        $this->assertArrayNotHasKey('galleryImages', $item);
        $this->assertSame(true, $item['mainImage']['is_primary']);
    }

    public function test_one_shot_and_empty_collections_are_unchanged(): void
    {
        $this->product();

        $flat = $this->getJson('/api/v1/public/products?paginate=0')->assertOk();
        $this->assertSame(['success', 'message', 'data', 'meta'], array_keys($flat->json()));
        $this->assertSame(['total_count' => 1, 'filterable_count' => 1, 'count' => 1], $flat->json('meta'));

        $empty = $this->getJson('/api/v1/public/products?search=no-such-product')->assertOk();
        $this->assertStringContainsString('"data":[]', $empty->getContent());
        $this->assertSame(0, $empty->json('meta.total_count'));
        $this->assertSame(0, $empty->json('meta.count'));
    }
}
