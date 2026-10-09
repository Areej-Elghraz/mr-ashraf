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
 * Admin Product Show honors every validated image include.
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
}
