<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrphanFilesCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_cleans_unreferenced_old_files()
    {
        config(['mr_ashraf.orphan_file_grace_hours' => 24]);

        $disk = Storage::disk('public');
        $disk->put('categories/old_orphan.jpg', 'content');

        $past = Carbon::now()->subHours(25)->timestamp;
        touch($disk->path('categories/old_orphan.jpg'), $past);

        Artisan::call('files:clean-orphans');

        $disk->assertMissing('categories/old_orphan.jpg');
    }

    public function test_preserves_unreferenced_new_files()
    {
        config(['mr_ashraf.orphan_file_grace_hours' => 24]);

        $disk = Storage::disk('public');
        $disk->put('categories/new_orphan.jpg', 'content');

        $past = Carbon::now()->subHours(23)->timestamp;
        touch($disk->path('categories/new_orphan.jpg'), $past);

        Artisan::call('files:clean-orphans');

        $disk->assertExists('categories/new_orphan.jpg');
    }

    public function test_preserves_referenced_old_category_files()
    {
        config(['mr_ashraf.orphan_file_grace_hours' => 24]);

        $disk = Storage::disk('public');
        Category::factory()->create(['image' => 'categories/old_referenced.jpg']);
        $disk->put('categories/old_referenced.jpg', 'content');

        $past = Carbon::now()->subHours(25)->timestamp;
        touch($disk->path('categories/old_referenced.jpg'), $past);

        Artisan::call('files:clean-orphans');

        $disk->assertExists('categories/old_referenced.jpg');
    }

    public function test_preserves_referenced_old_product_files()
    {
        config(['mr_ashraf.orphan_file_grace_hours' => 24]);

        $disk = Storage::disk('public');
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id]);

        ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/old_referenced_product.jpg',
            'is_primary' => true,
        ]);

        $disk->put('products/old_referenced_product.jpg', 'content');

        $past = Carbon::now()->subHours(25)->timestamp;
        touch($disk->path('products/old_referenced_product.jpg'), $past);

        Artisan::call('files:clean-orphans');

        $disk->assertExists('products/old_referenced_product.jpg');
    }
}
