<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\CategoryService;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CategoryLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_soft_delete_preserves_image()
    {
        Storage::fake('public');

        $service = app(CategoryService::class);
        $image = UploadedFile::fake()->image('cat.jpg');
        $path = $image->store('categories', 'public');

        $category = Category::factory()->create(['image' => $path]);

        Storage::disk('public')->assertExists($path);

        $service->softDeleteCategory($category);

        $this->assertSoftDeleted('categories', ['id' => $category->id]);
        Storage::disk('public')->assertExists($path);
    }

    public function test_category_image_update_and_replace()
    {
        Storage::fake('public');

        $service = app(CategoryService::class);
        $image1 = UploadedFile::fake()->image('old.jpg');
        $oldPath = $image1->store('categories', 'public');

        $category = Category::factory()->create(['image' => $oldPath]);

        $image2 = UploadedFile::fake()->image('new.jpg');
        $service->updateCategory($category, [], $image2);

        $category->refresh();
        $newPath = $category->image;

        $this->assertNotEquals($oldPath, $newPath);
        Storage::disk('public')->assertExists($newPath);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_category_image_update_db_failure_preserves_old_image()
    {
        Storage::fake('public');

        $service = app(CategoryService::class);
        $image1 = UploadedFile::fake()->image('old.jpg');
        $oldPath = $image1->store('categories', 'public');

        $category = Category::factory()->create(['image' => $oldPath]);
        $image2 = UploadedFile::fake()->image('new.jpg');

        Event::listen("eloquent.updating: App\Models\Category", function () {
            throw new Exception('DB Error!');
        });

        try {
            $service->updateCategory($category, [], $image2);
        } catch (Exception $e) {
            $this->assertEquals('DB Error!', $e->getMessage());
        }

        $category->refresh();
        $this->assertEquals($oldPath, $category->image);
        Storage::disk('public')->assertExists($oldPath);

        $files = Storage::disk('public')->files('categories');
        $this->assertCount(1, $files);
    }

    public function test_repeated_cascade_cycle_generates_blocks()
    {
        $service = app(CategoryService::class);
        $category = Category::factory()->create();

        $service->softDeleteCategory($category);
        $this->assertDatabaseHas('deletion_blocks', [
            'blockable_type' => 'category',
            'blockable_id' => $category->id,
            'source_type' => 'category',
            'source_id' => $category->id,
        ]);

        $service->restoreCategory($category);
        $this->assertDatabaseMissing('deletion_blocks', [
            'blockable_type' => 'category',
            'blockable_id' => $category->id,
            'source_type' => 'category',
            'source_id' => $category->id,
        ]);

        $service->softDeleteCategory($category);
        $this->assertDatabaseHas('deletion_blocks', [
            'blockable_type' => 'category',
            'blockable_id' => $category->id,
            'source_type' => 'category',
            'source_id' => $category->id,
        ]);
    }

    public function test_independent_child_soft_delete()
    {
        $service = app(CategoryService::class);
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $sibling = Category::factory()->create(['parent_id' => $parent->id]);
        $product = Product::factory()->create(['category_id' => $child->id]);

        $service->softDeleteCategory($child);

        // child deleted
        $this->assertSoftDeleted('categories', ['id' => $child->id]);
        $this->assertSoftDeleted('products', ['id' => $product->id]);

        // parent active
        $this->assertNotSoftDeleted('categories', ['id' => $parent->id]);

        // sibling active
        $this->assertNotSoftDeleted('categories', ['id' => $sibling->id]);
    }

    public function test_post_commit_file_cleanup_failure()
    {
        Storage::fake('public');

        // Mock Storage to throw exception on delete
        Storage::shouldReceive('disk')->with('public')->andReturnSelf();
        Storage::shouldReceive('delete')->andThrow(new Exception('File system locked'));

        $service = app(CategoryService::class);
        $image = UploadedFile::fake()->image('cat.jpg');
        // Simulate already stored
        $path = 'categories/cat.jpg';

        $category = Category::factory()->create(['image' => $path]);
        $service->softDeleteCategory($category);

        // DB commit should succeed despite file delete exception
        $service->forceDeleteCategory($category);

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }
}
