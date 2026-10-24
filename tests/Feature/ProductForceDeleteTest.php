<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeletionBlock;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VisibilityBlock;
use App\Services\CategoryService;
use App\Services\LifecycleService;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * DELETE /api/v1/admin/products/{id}/force physically removes the Product row, its domain
 * relations and its exact-identity provenance; image files go only after commit.
 */
class ProductForceDeleteTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function product(?Supplier $supplier = null, ?Category $category = null, int $images = 2): Product
    {
        $files = [];
        for ($i = 0; $i < $images; $i++) {
            $files[] = ['file' => UploadedFile::fake()->image("p{$i}.jpg"), 'is_primary' => $i === 0];
        }

        $product = app(ProductService::class)->createProduct([
            'name' => 'P', 'price' => 10,
            'supplier_id' => ($supplier ?? Supplier::factory()->create())->id,
            'category_id' => ($category ?? Category::factory()->create())->id,
            'images' => $files,
        ]);

        DB::table('governorates')->insert(['id' => 1, 'name' => 'القاهرة']);
        $product->deliveryAreas()->sync([1]);

        return $product;
    }

    private function forceDelete(int $id, array $body = ['confirm' => true])
    {
        return $this->withHeaders($this->headers)->deleteJson("/api/v1/admin/products/{$id}/force", $body);
    }

    private function assertPhysicallyGone(Product $product, array $paths): void
    {
        $this->assertNull(Product::withTrashed()->find($product->id));
        $this->assertSame(0, ProductImage::where('product_id', $product->id)->count());
        $this->assertSame(0, DB::table('product_delivery_areas')->where('product_id', $product->id)->count());
        $this->assertSame(0, VisibilityBlock::where('blockable_type', 'product')->where('blockable_id', $product->id)->count());
        $this->assertSame(0, DeletionBlock::where('blockable_type', 'product')->where('blockable_id', $product->id)->count());

        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
        }
    }

    public function test_force_delete_of_an_active_product_removes_the_row(): void
    {
        $product = $this->product();
        $paths = $product->images()->pluck('path')->all();
        $this->assertCount(2, $paths);

        $this->forceDelete($product->id)
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'تم الحذف النهائي للمنتج بنجاح.']);

        $this->assertPhysicallyGone($product, $paths);
        $trashed = $this->withHeaders($this->headers)->getJson('/api/v1/admin/products/trashed?paginate=0&limit=16')->assertOk();
        $this->assertNotContains($product->id, collect($trashed->json('data'))->pluck('id'));
    }

    public function test_force_delete_from_trashed_context_removes_the_row(): void
    {
        $product = $this->product();
        $paths = $product->images()->pluck('path')->all();

        $this->withHeaders($this->headers)->deleteJson("/api/v1/admin/products/{$product->id}", ['confirm' => true])->assertOk();
        $this->assertSoftDeleted('products', ['id' => $product->id]);

        $this->forceDelete($product->id)->assertOk();

        $this->assertPhysicallyGone($product, $paths);
        $this->assertSame(0, $this->withHeaders($this->headers)->getJson('/api/v1/admin/products/trashed')->json('meta.total_trashed'));
    }

    public function test_soft_delete_endpoint_is_not_a_force_delete(): void
    {
        $product = $this->product();

        // DELETE /admin/products/{id} is the SOFT delete; the row must remain restorable.
        $this->withHeaders($this->headers)->deleteJson("/api/v1/admin/products/{$product->id}", ['confirm' => true])
            ->assertOk()
            ->assertJsonPath('message', 'تم حذف المنتج بنجاح.');

        $this->assertNotNull(Product::withTrashed()->find($product->id));
    }

    public function test_force_delete_requires_confirmation_and_keeps_everything(): void
    {
        $product = $this->product();
        $paths = $product->images()->pluck('path')->all();

        $this->forceDelete($product->id, [])->assertUnprocessable()->assertJsonValidationErrors(['confirm']);
        $this->forceDelete($product->id, ['confirm' => false])->assertUnprocessable()->assertJsonValidationErrors(['confirm']);

        $this->assertNotNull(Product::withTrashed()->find($product->id));
        foreach ($paths as $path) {
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_force_delete_of_unknown_product_is_404(): void
    {
        $this->forceDelete(999)->assertNotFound();
    }

    public function test_force_delete_cleans_overlapping_provenance_but_not_other_entities_with_the_same_id(): void
    {
        $supplier = Supplier::factory()->create();
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $child = Category::factory()->create(['parent_id' => $parent->id]);

        $product = $this->product($supplier, $child);
        $paths = $product->images()->pluck('path')->all();

        // Overlapping causes on the Product: self + Supplier + Category hide, Supplier delete.
        app(ProductService::class)->hideProduct($product);
        app(SupplierService::class)->hideSupplier($supplier);
        app(CategoryService::class)->hideCategory($child);
        app(ProductService::class)->softDeleteProduct($product);

        $this->assertGreaterThanOrEqual(3, VisibilityBlock::where('blockable_type', 'product')->where('blockable_id', $product->id)->count());

        // A Category shares the Product's numeric id; its own causes must survive. On a fresh
        // SQLite database that is the Parent (both ids are 1); elsewhere (MariaDB keeps
        // AUTO_INCREMENT across rolled-back tests) it is created with that id.
        $sameId = Category::find($product->id) ?? Category::factory()->create(['id' => $product->id, 'image' => 'categories/same-id.jpg']);
        $this->assertSame($product->id, $sameId->id);
        VisibilityBlock::create(['blockable_type' => 'category', 'blockable_id' => $product->id, 'source_type' => 'category', 'source_id' => $product->id]);
        DeletionBlock::create(['blockable_type' => 'category', 'blockable_id' => $product->id, 'source_type' => 'category', 'source_id' => $product->id]);

        $this->forceDelete($product->id)->assertOk();

        $this->assertPhysicallyGone($product, $paths);
        $this->assertSame(0, VisibilityBlock::where('source_type', 'product')->where('source_id', $product->id)->count());

        // Same numeric id, different morph type: untouched.
        $this->assertSame(1, VisibilityBlock::where('blockable_type', 'category')->where('blockable_id', $product->id)->where('source_type', 'category')->count());
        $this->assertSame(1, DeletionBlock::where('blockable_type', 'category')->where('blockable_id', $product->id)->count());

        // Dependency causes on the dependencies themselves survive.
        $this->assertTrue(VisibilityBlock::where('blockable_type', 'supplier')->where('blockable_id', $supplier->id)->exists());
        $this->assertTrue(VisibilityBlock::where('blockable_type', 'category')->where('blockable_id', $child->id)->exists());
        $this->assertNotNull(Supplier::find($supplier->id));
        $this->assertNotNull(Category::find($child->id));
    }

    public function test_failed_force_delete_rolls_back_and_keeps_files(): void
    {
        $product = $this->product();
        $paths = $product->images()->pluck('path')->all();

        // Make the provenance cleanup (last DB step) fail inside the transaction. A mock instead
        // of dropping a table: DDL would commit the test transaction implicitly on MariaDB.
        $this->partialMock(LifecycleService::class, fn ($mock) => $mock
            ->shouldReceive('cleanProvenanceForForceDeletedRecords')
            ->once()
            ->andThrow(new RuntimeException('simulated provenance cleanup failure')));

        $this->forceDelete($product->id)->assertStatus(500);

        $this->assertNotNull(Product::withTrashed()->find($product->id));
        $this->assertSame(2, ProductImage::where('product_id', $product->id)->count());
        foreach ($paths as $path) {
            Storage::disk('public')->assertExists($path);
        }
    }
}
