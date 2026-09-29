<?php

namespace Tests\Feature;

use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_belongs_to_category_only()
    {
        $product = Product::factory()->create();

        $this->assertNotNull($product->category_id);
        $this->assertArrayNotHasKey('subcategory_id', $product->getAttributes());
    }

    public function test_product_specifications_visibility_logic_in_resource()
    {
        $product = Product::factory()->create([
            'color' => 'Beige / Brown',
            'color_visible' => true,
            'width' => 100,
            'height' => 200,
            'size_visible' => false,
            'pieces_count' => null, // null value
            'pieces_count_visible' => true,
        ]);

        $request = Request::create('/', 'GET');
        $resource = (new ProductResource($product))->toArray($request);
        $specs = (array) $resource['specifications'];

        $this->assertArrayHasKey('color', $specs);
        $this->assertEquals('Beige / Brown', $specs['color']);

        // Size visible is false, so width/height should be hidden
        $this->assertArrayNotHasKey('width', $specs);
        $this->assertArrayNotHasKey('height', $specs);

        // Pieces count is null, should be excluded even though it's visible
        $this->assertArrayNotHasKey('pieces_count', $specs);
    }

    public function test_product_service_creates_images_correctly()
    {
        Storage::fake('public');

        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();

        $data = [
            'name' => 'Test Product',
            'price' => 100,
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
        ];

        $images = [
            ['file' => UploadedFile::fake()->create('1.jpg', 100, 'image/jpeg'), 'is_primary' => false],
            ['file' => UploadedFile::fake()->create('2.jpg', 100, 'image/jpeg'), 'is_primary' => true],
            ['file' => UploadedFile::fake()->create('3.jpg', 100, 'image/jpeg'), 'is_primary' => false],
        ];

        $service = app(ProductService::class);
        $data['images'] = $images;
        $product = $service->createProduct($data);

        $this->assertCount(3, $product->images);
        $this->assertEquals(1, $product->images()->where('is_primary', true)->count());
        $this->assertEquals(2, $product->images()->where('is_primary', false)->count());
        // The flagged entry (second) is the primary one, not simply the first.
        $this->assertTrue($product->images()->orderBy('id')->get()[1]->is_primary);
    }

    public function test_product_service_rejects_more_than_4_images()
    {
        $this->expectException(ValidationException::class);

        $service = app(ProductService::class);
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();

        $images = array_map(
            fn ($i) => ['file' => UploadedFile::fake()->create("{$i}.jpg", 100, 'image/jpeg'), 'is_primary' => $i === 0],
            range(0, 4)
        );

        $service->createProduct([
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'images' => $images,
        ]);
    }
}
