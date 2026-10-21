<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RunsOrphanCleanup;
use Tests\TestCase;

class OrphanFilesCleanupTest extends TestCase
{
    use RefreshDatabase;
    use RunsOrphanCleanup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeOrphanCleanupDisks();
    }

    public function test_cleans_unreferenced_old_files()
    {
        $disk = Storage::disk('public');
        // At least one referenced image: an installation without any reference is a hard stop.
        Category::factory()->create(['image' => 'categories/referenced.jpg']);
        $disk->put('categories/old_orphan.jpg', 'content');

        $this->assertSame('ok', $this->runApprovedOrphanCleanup(25)['status']);

        $disk->assertMissing('categories/old_orphan.jpg');
        $disk->assertExists('categories/referenced.jpg');
    }

    public function test_preserves_unreferenced_new_files()
    {
        $disk = Storage::disk('public');
        Category::factory()->create(['image' => 'categories/referenced.jpg']);
        $disk->put('categories/new_orphan.jpg', 'content');

        $this->assertSame('ok', $this->runApprovedOrphanCleanup(23)['status']);

        $disk->assertExists('categories/new_orphan.jpg');
    }

    public function test_preserves_referenced_old_category_files()
    {
        $disk = Storage::disk('public');
        Category::factory()->create(['image' => 'categories/old_referenced.jpg']);
        $disk->put('categories/old_referenced.jpg', 'content');

        $this->assertSame('ok', $this->runApprovedOrphanCleanup(25)['status']);

        $disk->assertExists('categories/old_referenced.jpg');
    }

    public function test_preserves_referenced_old_product_files()
    {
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

        $this->assertSame('ok', $this->runApprovedOrphanCleanup(25)['status']);

        $disk->assertExists('products/old_referenced_product.jpg');
    }
}
