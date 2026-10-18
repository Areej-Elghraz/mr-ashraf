<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_supplier_with_images()
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $logo = UploadedFile::fake()->image('logo.jpg');
        $cover = UploadedFile::fake()->image('cover.jpg');

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson('/api/v1/admin/suppliers', [
                'manager' => 'John Doe',
                'name' => 'Acme Corp',
                'description' => 'A great supplier',
                'phone' => '1234567890',
                'whatsapp' => '0987654321',
                'logo' => $logo,
                'cover' => $cover,
                'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Acme Corp')
            ->assertJsonPath('data.manager', 'John Doe');

        $supplier = Supplier::first();
        $this->assertNotNull($supplier->logo);
        $this->assertNotNull($supplier->cover);
        Storage::disk('public')->assertExists($supplier->logo);
        Storage::disk('public')->assertExists($supplier->cover);
    }

    public function test_admin_can_update_supplier()
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $supplier = Supplier::factory()->create();
        $supplier->contacts()->create(['type' => 'phone', 'value' => '12345']);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => '67890']);

        // Test omitted phone/whatsapp preserves existing
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->putJson("/api/v1/admin/suppliers/{$supplier->id}", [
                'name' => 'New Name',
            ]);

        $response->assertStatus(200)->assertJsonPath('data.name', 'New Name');
        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'name' => 'New Name',
        ]);

        $this->assertDatabaseHas('supplier_contacts', [
            'supplier_id' => $supplier->id,
            'type' => 'phone',
            'value' => '12345',
        ]);

        // Test null phone/whatsapp rejects
        $responseNull = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->putJson("/api/v1/admin/suppliers/{$supplier->id}", [
                'phone' => '',
                'whatsapp' => null,
            ]);

        $responseNull->assertStatus(422)
            ->assertJsonValidationErrors(['phone', 'whatsapp']);
    }

    public function test_supplier_soft_delete_cascades_to_products()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create(['supplier_id' => $supplier->id]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/suppliers/{$supplier->id}", [
                'confirm' => true,
            ]);

        $response->assertStatus(200);

        $this->assertSoftDeleted('suppliers', ['id' => $supplier->id]);
        $this->assertSoftDeleted('products', ['id' => $product->id]);

        $this->assertDatabaseHas('deletion_blocks', [
            'blockable_type' => 'supplier',
            'blockable_id' => $supplier->id,
            'source_type' => 'supplier',
            'source_id' => $supplier->id,
        ]);

        $this->assertDatabaseHas('deletion_blocks', [
            'blockable_type' => 'product',
            'blockable_id' => $product->id,
            'source_type' => 'supplier',
            'source_id' => $supplier->id,
        ]);
    }

    public function test_supplier_restore_cascades()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create(['supplier_id' => $supplier->id]);

        // Soft delete
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/suppliers/{$supplier->id}", [
                'confirm' => true,
            ]);

        // Restore
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/suppliers/{$supplier->id}/restore");

        $response->assertStatus(200);

        $this->assertNotSoftDeleted('suppliers', ['id' => $supplier->id]);
        $this->assertNotSoftDeleted('products', ['id' => $product->id]);

        $this->assertDatabaseMissing('deletion_blocks', [
            'blockable_type' => 'supplier',
            'blockable_id' => $supplier->id,
            'source_type' => 'supplier',
            'source_id' => $supplier->id,
        ]);
    }

    public function test_supplier_force_delete_cleans_up_images_and_products()
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $logo = UploadedFile::fake()->image('logo.jpg');
        $cover = UploadedFile::fake()->image('cover.jpg');
        $supplier = app(SupplierService::class)->createSupplier(
            Supplier::factory()->make()->toArray(),
            $logo,
            $cover
        );

        $product = Product::factory()->create(['supplier_id' => $supplier->id]);

        // Soft delete first
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/suppliers/{$supplier->id}", ['confirm' => true]);

        // Force delete
        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/suppliers/{$supplier->id}/force", ['confirm' => true]);

        $response->assertStatus(200);

        $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
        $this->assertDatabaseMissing('products', ['id' => $product->id]);

        Storage::disk('public')->assertMissing($supplier->logo);
        Storage::disk('public')->assertMissing($supplier->cover);
    }

    public function test_supplier_hide_and_show()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $product = Product::factory()->create(['supplier_id' => $supplier->id, 'is_visible' => true]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/suppliers/{$supplier->id}/hide");
        $response->assertStatus(200);

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'is_visible' => false]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_visible' => false]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/suppliers/{$supplier->id}/show");
        $response->assertStatus(200);

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'is_visible' => true]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_visible' => true]);
    }

    public function test_supplier_verify_and_unverify()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $supplier = Supplier::factory()->create(['is_verified' => false]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/suppliers/{$supplier->id}/verify");
        $response->assertStatus(200)->assertJsonPath('data.is_verified', true);
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'is_verified' => true]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson("/api/v1/admin/suppliers/{$supplier->id}/unverify");
        $response->assertStatus(200)->assertJsonPath('data.is_verified', false);
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'is_verified' => false]);
    }

    public function test_supplier_parent_categories_count()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        $supplier = Supplier::factory()->create();

        $parentA = Category::factory()->create();
        $childA1 = Category::factory()->create(['parent_id' => $parentA->id]);
        $childA2 = Category::factory()->create(['parent_id' => $parentA->id]);

        $parentB = Category::factory()->create();

        $parentC = Category::factory()->create();
        $childC1 = Category::factory()->create(['parent_id' => $parentC->id]);

        // Products
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childA1->id]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childA2->id]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentB->id]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childC1->id]);

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->getJson("/api/v1/admin/suppliers/{$supplier->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.parent_categories_count', 3);
    }

    public function test_supplier_category_ids_filter()
    {
        Supplier::query()->forceDelete();
        Product::query()->forceDelete();
        Category::query()->forceDelete();

        $supplierA = Supplier::factory()->create(['is_visible' => true]);
        $supplierB = Supplier::factory()->create(['is_visible' => true]);
        $supplierC = Supplier::factory()->create(['is_visible' => true]);

        $parent1 = Category::factory()->create();
        $child1A = Category::factory()->create(['parent_id' => $parent1->id]);
        $child1B = Category::factory()->create(['parent_id' => $parent1->id]);

        $parent2 = Category::factory()->create();
        $child2A = Category::factory()->create(['parent_id' => $parent2->id]);

        // SupplierA has product in child1A
        Product::factory()->create(['supplier_id' => $supplierA->id, 'category_id' => $child1A->id, 'is_visible' => true]);
        // SupplierB has product in child2A
        Product::factory()->create(['supplier_id' => $supplierB->id, 'category_id' => $child2A->id, 'is_visible' => true]);
        // SupplierC has product in parent2 directly
        Product::factory()->create(['supplier_id' => $supplierC->id, 'category_id' => $parent2->id, 'is_visible' => true]);

        // Query parent1 -> should return SupplierA (because of child1A)
        $response = $this->getJson("/api/v1/public/suppliers?category_ids[]={$parent1->id}");
        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertEquals($supplierA->id, $response->json('data.0.id'));

        // Query child1B -> should return empty (no supplier has product in child1B)
        $response = $this->getJson("/api/v1/public/suppliers?category_ids[]={$child1B->id}");
        $response->assertStatus(200);
        $this->assertCount(0, $response->json('data'));

        // Query parent2 -> should return SupplierB and SupplierC
        $response = $this->getJson("/api/v1/public/suppliers?category_ids[]={$parent2->id}");
        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data'));
        $ids = collect($response->json('data'))->pluck('id')->toArray();
        $this->assertContains($supplierB->id, $ids);
        $this->assertContains($supplierC->id, $ids);

        // Query child1A + parent2 -> returns A, B, C
        $response = $this->getJson("/api/v1/public/suppliers?category_ids[]={$child1A->id}&category_ids[]={$parent2->id}");
        $response->assertStatus(200);
        $this->assertCount(3, $response->json('data'));
    }

    public function test_public_supplier_filters_composed()
    {
        $category1 = Category::factory()->create(['name' => 'Tech']);
        $category2 = Category::factory()->create(['name' => 'Fashion']);

        $supplier1 = Supplier::factory()->create(['name' => 'Alpha', 'manager' => 'John', 'is_visible' => true]);
        $supplier2 = Supplier::factory()->create(['name' => 'Beta', 'manager' => 'Doe', 'is_visible' => true]);
        $supplier3 = Supplier::factory()->create(['name' => 'Gamma', 'manager' => 'Smith', 'is_visible' => true]);

        // Product linking them
        Product::factory()->create(['supplier_id' => $supplier1->id, 'category_id' => $category1->id, 'is_visible' => true]);
        Product::factory()->create(['supplier_id' => $supplier2->id, 'category_id' => $category1->id, 'is_visible' => true]);
        Product::factory()->create(['supplier_id' => $supplier3->id, 'category_id' => $category2->id, 'is_visible' => true]);

        // Test combined: search=Alpha + category_ids[]=$category1->id
        $response = $this->getJson('/api/v1/public/suppliers?search=Alpha&category_ids[]='.$category1->id);
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($supplier1->id, $data[0]['id']);
    }

    public function test_suppliers_by_category_filters()
    {
        $this->skipDisabledEndpoint();

        $category = Category::factory()->create();
        $supplier1 = Supplier::factory()->create(['name' => 'Match1', 'is_visible' => true]);
        $supplier2 = Supplier::factory()->create(['name' => 'Match2', 'is_visible' => true]);
        $supplier3 = Supplier::factory()->create(['name' => 'Match3', 'is_visible' => true]);

        Product::factory()->create(['supplier_id' => $supplier1->id, 'category_id' => $category->id, 'is_visible' => true]);
        Product::factory()->create(['supplier_id' => $supplier2->id, 'category_id' => $category->id, 'is_visible' => true]);

        // This product belongs to a different category
        $otherCategory = Category::factory()->create();
        Product::factory()->create(['supplier_id' => $supplier3->id, 'category_id' => $otherCategory->id, 'is_visible' => true]);

        // Route category constraint + search filter
        $response = $this->getJson("/api/v1/public/categories/{$category->id}/suppliers?search=Match2");
        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertCount(1, $data);
        $this->assertEquals($supplier2->id, $data[0]['id']);
    }
}
