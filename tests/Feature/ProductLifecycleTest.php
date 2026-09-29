<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Supplier;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_soft_delete_preserves_images()
    {
        Storage::fake('public');

        $service = app(ProductService::class);
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();

        $image = UploadedFile::fake()->image('test1.jpg');
        $product = $service->createProduct(
            ['name' => 'P', 'price' => 10, 'supplier_id' => $supplier->id, 'category_id' => $category->id, 'images' => [['file' => $image, 'is_primary' => true]]]
        );

        $imagePath = $product->images->first()->path;
        Storage::disk('public')->assertExists($imagePath);

        // Soft delete
        $service->softDeleteProduct($product);

        // Assert DB records
        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertDatabaseHas('product_images', ['product_id' => $product->id]);

        // Physical file remains
        Storage::disk('public')->assertExists($imagePath);
    }

    public function test_product_force_delete_cleans_up_images()
    {
        Storage::fake('public');

        $service = app(ProductService::class);
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();

        $image = UploadedFile::fake()->image('test2.jpg');
        $product = $service->createProduct(
            ['name' => 'P', 'price' => 10, 'supplier_id' => $supplier->id, 'category_id' => $category->id, 'images' => [['file' => $image, 'is_primary' => true]]]
        );

        $imagePath = $product->images->first()->path;
        Storage::disk('public')->assertExists($imagePath);

        // Force delete
        $service->forceDeleteProduct($product);

        // Assert DB records
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('product_images', ['product_id' => $product->id]);

        // Physical file deleted
        Storage::disk('public')->assertMissing($imagePath);
    }
}
