<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\LifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_admin_can_create_category_with_image()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;
        $image = UploadedFile::fake()->image('cat.jpg');

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson('/api/v1/admin/categories', [
                'name' => 'Electronics',
                'image' => $image,
                'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
            ]);

        $response->assertStatus(201);
        $category = Category::first();
        $this->assertNotNull($category->image);
        Storage::disk('public')->assertExists($category->image);
    }

    public function test_parent_category_requires_image_if_not_present()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson('/api/v1/admin/categories', [
                'name' => 'Parent without image',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        // But child is accepted without image
        $parent = Category::factory()->create();
        $responseChild = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson('/api/v1/admin/categories', [
                'name' => 'Child without image',
                'parent_id' => $parent->id,
            ]);

        $responseChild->assertStatus(201);
    }

    public function test_category_soft_delete_cascades_with_uuid()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $unrelated = Category::factory()->create();

        $productParent = Product::factory()->create(['category_id' => $parent->id]);
        $productChild = Product::factory()->create(['category_id' => $child->id]);
        $unrelatedProduct = Product::factory()->create(['category_id' => $unrelated->id]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", [
                'confirm' => true,
            ]);

        $response->assertStatus(200);

        $this->assertSoftDeleted('categories', ['id' => $parent->id]);
        $this->assertSoftDeleted('categories', ['id' => $child->id]);
        $this->assertSoftDeleted('products', ['id' => $productParent->id]);
        $this->assertSoftDeleted('products', ['id' => $productChild->id]);

        $this->assertNotSoftDeleted('categories', ['id' => $unrelated->id]);
        $this->assertNotSoftDeleted('products', ['id' => $unrelatedProduct->id]);

        // Verify Cascade block exists
        $this->assertDatabaseHas('deletion_blocks', [
            'blockable_type' => 'category',
            'blockable_id' => $parent->id,
            'source_type' => 'category',
            'source_id' => $parent->id,
        ]);
        $this->assertDatabaseHas('deletion_blocks', [
            'blockable_type' => 'category',
            'blockable_id' => $child->id,
            'source_type' => 'category',
            'source_id' => $parent->id,
        ]);
        $this->assertDatabaseHas('deletion_blocks', [
            'blockable_type' => 'product',
            'blockable_id' => $productChild->id,
            'source_type' => 'category',
            'source_id' => $parent->id,
        ]);
    }

    public function test_category_restore_safely_ignores_independent_deletions()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);

        // Independently delete a product before cascade
        $independentProduct = Product::factory()->create(['category_id' => $child->id]);
        // Represent direct deletion via self-referential block
        app(LifecycleService::class)->softDelete($independentProduct, [$independentProduct]);

        // Perform cascade delete
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", [
                'confirm' => true,
            ]);

        // Now restore parent
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/categories/{$parent->id}/restore");

        $response->assertStatus(200);

        // Verify restored
        $this->assertNotSoftDeleted('categories', ['id' => $parent->id]);
        $this->assertNotSoftDeleted('categories', ['id' => $child->id]);

        // Verify independent product remains deleted
        $this->assertSoftDeleted('products', ['id' => $independentProduct->id]);

        // Verify cascade marker is cleared
        $this->assertDatabaseMissing('deletion_blocks', [
            'blockable_type' => 'category',
            'blockable_id' => $parent->id,
            'source_type' => 'category',
            'source_id' => $parent->id,
        ]);
    }

    public function test_child_cannot_be_restored_if_parent_is_deleted()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);

        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", [
                'confirm' => true,
            ]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/categories/{$child->id}/restore");

        $response->assertStatus(409);
        $this->assertSoftDeleted('categories', ['id' => $child->id]);
    }

    public function test_soft_delete_requires_confirm_true()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create();

        // 1. Missing confirm
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", []);
        $response->assertStatus(422)->assertJsonValidationErrors(['confirm']);

        // 2. confirm = false
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", ['confirm' => false]);
        $response->assertStatus(422)->assertJsonValidationErrors(['confirm']);

        // 3. confirm = "true" (string instead of boolean)
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", ['confirm' => 'true']);
        $response->assertStatus(422)->assertJsonValidationErrors(['confirm']);

        // 4. confirm = true (boolean, valid)
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", ['confirm' => true]);
        $response->assertStatus(200);
    }

    public function test_force_delete_requires_confirm_true()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create();
        $parent->delete();

        // 1. Missing confirm
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}/force", []);
        $response->assertStatus(422)->assertJsonValidationErrors(['confirm']);

        // 2. confirm = false
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}/force", ['confirm' => false]);
        $response->assertStatus(422)->assertJsonValidationErrors(['confirm']);

        // 3. confirm = "true" (string)
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}/force", ['confirm' => 'true']);
        $response->assertStatus(422)->assertJsonValidationErrors(['confirm']);

        // 4. confirm = true (boolean, valid)
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}/force", ['confirm' => true]);
        $response->assertStatus(200);
    }

    public function test_category_force_delete_removes_image_and_cascades()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $image = UploadedFile::fake()->image('cat.jpg');
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson('/api/v1/admin/categories', [
                'name' => 'Electronics',
                'image' => $image,
                'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
            ]);

        $category = Category::first();
        $category->delete();

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$category->id}/force", [
                'confirm' => true,
            ]);

        $response->assertStatus(200);
        Storage::disk('public')->assertMissing($category->image);
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_impact_preview()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        Product::factory()->create(['category_id' => $parent->id]);
        Product::factory()->create(['category_id' => $child->id]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson("/api/v1/admin/categories/{$parent->id}/delete-impact");

        $response->assertStatus(200)
            ->assertJsonPath('data.categories_count', 1)
            ->assertJsonPath('data.products_count', 2);
    }

    public function test_impact_preview_counts_only_child_categories_excluding_the_selected_one()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create();
        $children = Category::factory()->count(4)->create(['parent_id' => $parent->id]);
        Product::factory()->count(2)->create(['category_id' => $parent->id]);
        foreach ($children as $child) {
            Product::factory()->count(2)->create(['category_id' => $child->id]);
        }
        Category::factory()->create(); // unrelated category is never counted

        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson("/api/v1/admin/categories/{$parent->id}/delete-impact")
            ->assertOk()
            ->assertJsonPath('data.categories_count', 4)
            ->assertJsonPath('data.products_count', 10);

        // Same counts once the Parent (and with it the children and products) is soft-deleted.
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/categories/{$parent->id}", ['confirm' => true])
            ->assertOk();
        $this->assertSoftDeleted($parent);
        $this->assertSoftDeleted($children->first());

        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson("/api/v1/admin/categories/{$parent->id}/delete-impact")
            ->assertOk()
            ->assertJsonPath('data.categories_count', 4)
            ->assertJsonPath('data.products_count', 10);
    }

    public function test_impact_preview_for_a_category_without_children_returns_zero_categories()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $lonelyParent = Category::factory()->create();
        Product::factory()->count(3)->create(['category_id' => $child->id]);
        Product::factory()->create(['category_id' => $parent->id]);

        // A Child category (no children of its own): only its own products.
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson("/api/v1/admin/categories/{$child->id}/delete-impact")
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'بيانات تأثير الحذف.',
                'data' => ['categories_count' => 0, 'products_count' => 3],
            ]);

        // A Parent category without children or products.
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson("/api/v1/admin/categories/{$lonelyParent->id}/delete-impact")
            ->assertOk()
            ->assertJsonPath('data.categories_count', 0)
            ->assertJsonPath('data.products_count', 0);
    }

    public function test_category_overlapping_visibility()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $parent = Category::factory()->create(['is_visible' => true]);
        $child = Category::factory()->create(['parent_id' => $parent->id, 'is_visible' => true]);

        // Hide parent (adds blocks to parent and child)
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/categories/{$parent->id}/hide");

        // Hide child directly (adds block to child)
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/categories/{$child->id}/hide");

        $this->assertDatabaseHas('visibility_blocks', [
            'blockable_type' => 'category', 'blockable_id' => $child->id,
            'source_type' => 'category', 'source_id' => $parent->id,
        ]);

        $this->assertDatabaseHas('visibility_blocks', [
            'blockable_type' => 'category', 'blockable_id' => $child->id,
            'source_type' => 'category', 'source_id' => $child->id,
        ]);

        // Show child directly while the Parent still blocks it.
        // Canonical contract: 409 with blocking_dependencies; no cause is removed.
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/categories/{$child->id}/show");

        $response->assertStatus(409)
            ->assertJsonPath('errors.blocking_dependencies', ['parent_category']);

        $this->assertDatabaseHas('visibility_blocks', [
            'blockable_type' => 'category', 'blockable_id' => $child->id,
            'source_type' => 'category', 'source_id' => $child->id,
        ]);

        $this->assertDatabaseHas('visibility_blocks', [
            'blockable_type' => 'category', 'blockable_id' => $child->id,
            'source_type' => 'category', 'source_id' => $parent->id,
        ]);

        $this->assertDatabaseHas('categories', ['id' => $child->id, 'is_visible' => false]);
    }

    public function test_public_category_filters_composed()
    {
        $parent = Category::factory()->create(['name' => 'Tech', 'is_visible' => true]);
        $child1 = Category::factory()->create(['name' => 'Laptops', 'parent_id' => $parent->id, 'is_visible' => true]);
        $child2 = Category::factory()->create(['name' => 'Desktops', 'parent_id' => $parent->id, 'is_visible' => true]);
        Product::factory()->create(['category_id' => $child1->id]);
        Product::factory()->create(['category_id' => $child2->id]);

        // Combined: parent_id filter + search
        $response = $this->getJson("/api/v1/public/categories?parent_id={$parent->id}&search=Laptop");
        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertCount(1, $data);
        $this->assertEquals($child1->id, $data[0]['id']);
    }

    public function test_categories_by_supplier_filters()
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);

        $category1 = Category::factory()->create(['name' => 'Alpha Cat', 'is_visible' => true]);
        $category2 = Category::factory()->create(['name' => 'Beta Cat', 'is_visible' => true]);
        $category3 = Category::factory()->create(['name' => 'Gamma Cat', 'is_visible' => true]); // not linked to supplier

        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category1->id, 'is_visible' => true]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category2->id, 'is_visible' => true]);

        // Constraints + Search
        $response = $this->getJson("/api/v1/public/suppliers/{$supplier->id}/categories?search=Beta");
        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertCount(1, $data);
        $this->assertEquals($category2->id, $data[0]['id']);
    }
}
