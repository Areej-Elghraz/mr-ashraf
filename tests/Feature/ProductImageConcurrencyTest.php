<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * C2: image mutations decide on the CURRENT image rows (re-read under the Product lock), never
 * on a model loaded before a concurrent request changed it. Each test loads the image first,
 * then simulates the concurrent change, then calls the service with the stale model.
 */
class ProductImageConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private ProductService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->service = app(ProductService::class);
    }

    private function product(int $images = 3): Product
    {
        return $this->service->createProduct([
            'name' => 'P', 'price' => 10,
            'supplier_id' => Supplier::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'images' => array_map(
                fn ($i) => ['file' => UploadedFile::fake()->image("p{$i}.jpg"), 'is_primary' => $i === 0],
                range(0, $images - 1)
            ),
        ]);
    }

    private function assertExactlyOnePrimary(Product $product): void
    {
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());
    }

    public function test_delete_rejects_an_image_that_became_primary_after_it_was_loaded(): void
    {
        $product = $this->product();
        $stale = $product->images()->where('is_primary', false)->first();

        // Concurrent request: makes it the primary.
        $this->service->setPrimaryImage($product, $stale->fresh());

        try {
            $this->service->deleteImage($product, $stale);
            $this->fail('Deleting the (now) primary image must be rejected.');
        } catch (ValidationException $e) {
            $this->assertSame(['لا يمكن حذف الصورة الرئيسية. قم بتعيين صورة أخرى كرئيسية أولاً.'], $e->errors()['image']);
        }

        $this->assertNotNull(ProductImage::find($stale->id));
        Storage::disk('public')->assertExists($stale->path);
        $this->assertExactlyOnePrimary($product);
    }

    public function test_set_primary_on_an_image_deleted_meanwhile_is_404_and_keeps_the_primary(): void
    {
        $product = $this->product();
        $stale = $product->images()->where('is_primary', false)->first();

        // Concurrent request: deletes it.
        $this->service->deleteImage($product, $stale->fresh());

        try {
            $this->service->setPrimaryImage($product, $stale);
            $this->fail('Setting a deleted image as primary must be 404.');
        } catch (ModelNotFoundException) {
        }

        $this->assertExactlyOnePrimary($product);
    }

    public function test_set_primary_on_an_image_that_became_primary_meanwhile_is_a_no_op(): void
    {
        $product = $this->product();
        $stale = $product->images()->where('is_primary', false)->first();
        $this->service->setPrimaryImage($product, $stale->fresh());
        $before = $product->fresh()->new_started_at;

        $this->assertFalse($this->service->setPrimaryImage($product, $stale));
        $this->assertTrue($stale->fresh()->is_primary);
        $this->assertEquals($before, $product->fresh()->new_started_at);
        $this->assertExactlyOnePrimary($product);
    }

    public function test_replace_primary_replaces_the_current_primary_and_deletes_only_its_old_file(): void
    {
        $product = $this->product();
        $stalePrimary = $product->images()->where('is_primary', true)->first();
        $newPrimary = $product->images()->where('is_primary', false)->first();
        $newPrimaryOldPath = $newPrimary->path;

        // Concurrent request: the primary moved to another image.
        $this->service->setPrimaryImage($product, $newPrimary);

        $this->service->replacePrimaryImage($product, $stalePrimary, UploadedFile::fake()->image('n.jpg'));

        // The stale (no longer primary) image and its file are untouched.
        $this->assertSame($stalePrimary->path, $stalePrimary->fresh()->path);
        Storage::disk('public')->assertExists($stalePrimary->path);

        // The CURRENT primary got the new file; only its old file was deleted.
        $replaced = $newPrimary->fresh();
        $this->assertTrue($replaced->is_primary);
        $this->assertNotSame($newPrimaryOldPath, $replaced->path);
        Storage::disk('public')->assertExists($replaced->path);
        Storage::disk('public')->assertMissing($newPrimaryOldPath);
        $this->assertExactlyOnePrimary($product);
    }

    public function test_replace_primary_without_any_primary_is_404_and_keeps_no_new_file(): void
    {
        $product = $this->product(2);
        $primary = $product->images()->where('is_primary', true)->first();
        $files = Storage::disk('public')->allFiles();

        // Legacy / concurrent state: no primary row any more.
        ProductImage::where('product_id', $product->id)->update(['is_primary' => false]);

        try {
            $this->service->replacePrimaryImage($product, $primary, UploadedFile::fake()->image('n.jpg'));
            $this->fail('Expected 404.');
        } catch (ModelNotFoundException) {
        }

        $this->assertSame($files, Storage::disk('public')->allFiles());
    }

    public function test_delete_uses_the_current_path_and_removes_the_file_after_commit(): void
    {
        $product = $this->product();
        $image = $product->images()->where('is_primary', false)->first();

        $this->service->deleteImage($product, $image);

        $this->assertNull(ProductImage::find($image->id));
        Storage::disk('public')->assertMissing($image->path);
        $this->assertExactlyOnePrimary($product);
    }

    public function test_api_set_primary_and_delete_keep_their_contract(): void
    {
        $product = $this->product();
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $image = $product->images()->where('is_primary', false)->first();

        $this->withToken($token)->patchJson("/api/v1/admin/products/{$product->id}/images/{$image->id}/set-primary")
            ->assertOk()->assertJsonPath('message', 'تم تعيين الصورة كصورة رئيسية بنجاح.');
        $this->withToken($token)->patchJson("/api/v1/admin/products/{$product->id}/images/{$image->id}/set-primary")
            ->assertOk()->assertJsonPath('message', 'الصورة هي الصورة الرئيسية بالفعل.');
        $this->withToken($token)->deleteJson("/api/v1/admin/products/{$product->id}/images/{$image->id}")
            ->assertUnprocessable()->assertJsonPath('errors.image.0', 'لا يمكن حذف الصورة الرئيسية. قم بتعيين صورة أخرى كرئيسية أولاً.');
        $this->assertExactlyOnePrimary($product);
    }
}
