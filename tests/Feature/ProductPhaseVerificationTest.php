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
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductPhaseVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    protected function asAdmin()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin', ['access'])->plainTextToken;

        return $this->withHeaders(['Authorization' => "Bearer $token"]);
    }

    // 2. Featured Reference Time Applies to Normal Featured-First Listing
    public function test_featured_reference_time_is_reused_and_preserved()
    {
        // First request to get the initial reference time
        $response = $this->getJson('/api/v1/public/products');
        $response->assertStatus(200);
        $referenceTime = $response->json('meta.featured_reference_time');
        $this->assertNotNull($referenceTime);

        // Make another request passing it back
        $response2 = $this->getJson('/api/v1/public/products?featured_reference_time='.$referenceTime);
        $response2->assertStatus(200);
        $this->assertEquals($referenceTime, $response2->json('meta.featured_reference_time'));
    }

    // 4. Verify Product Delete Impact
    public function test_product_delete_impact()
    {
        $product = Product::factory()->create();
        ProductImage::create([
            'product_id' => $product->id,
            'path' => 'test.jpg',
            'is_primary' => true,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'path' => 'test2.jpg',
            'is_primary' => false,
        ]);

        $response = $this->asAdmin()->getJson('/api/v1/admin/products/'.$product->id.'/delete-impact');

        $response->assertStatus(200)
            ->assertJsonPath('data.products_count', 1)
            ->assertJsonPath('data.product_images_count', 2);
    }

    // 5. Product Image Tests
    public function test_product_image_constraints()
    {
        Storage::fake('public');
        $product = Product::factory()->create();

        // 0 images -> rejected is tested in ProductService / API validation implicitly
        // Add 1 image -> succeeds, becomes primary
        $file = UploadedFile::fake()->image('test1.jpg');
        $response = $this->asAdmin()->postJson('/api/v1/admin/products/'.$product->id.'/images', [
            'image' => $file,
        ]);
        $response->assertStatus(201);
        $this->assertEquals(1, $product->images()->count());
        $this->assertTrue($product->images()->first()->is_primary);

        // Add 6 more images (maximum 7)
        $this->asAdmin()->postJson('/api/v1/admin/products/'.$product->id.'/images', ['image' => UploadedFile::fake()->image('test2.jpg')]);
        $this->asAdmin()->postJson('/api/v1/admin/products/'.$product->id.'/images', ['image' => UploadedFile::fake()->image('test3.jpg')]);
        $image4 = $this->asAdmin()->postJson('/api/v1/admin/products/'.$product->id.'/images', ['image' => UploadedFile::fake()->image('test4.jpg')])->json('data.images.3');
        foreach ([5, 6, 7] as $n) {
            $this->asAdmin()->postJson('/api/v1/admin/products/'.$product->id.'/images', ['image' => UploadedFile::fake()->image("test{$n}.jpg")])->assertCreated();
        }

        $this->assertEquals(7, $product->images()->count());

        // Add 8th image -> rejected
        $response = $this->asAdmin()->postJson('/api/v1/admin/products/'.$product->id.'/images', ['image' => UploadedFile::fake()->image('test8.jpg')]);
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        // Set another image primary -> succeeds
        $this->asAdmin()->patchJson('/api/v1/admin/products/'.$product->id.'/images/'.$image4['id'].'/set-primary')
            ->assertStatus(200);
        $this->assertEquals(1, $product->images()->where('is_primary', true)->count());
        $this->assertTrue($product->images()->find($image4['id'])->is_primary);

        // Delete primary -> rejected
        $this->asAdmin()->deleteJson('/api/v1/admin/products/'.$product->id.'/images/'.$image4['id'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        // Delete non-primary -> succeeds
        $nonPrimary = $product->images()->where('is_primary', false)->first();
        $this->asAdmin()->deleteJson('/api/v1/admin/products/'.$product->id.'/images/'.$nonPrimary->id)
            ->assertStatus(200);
        $this->assertEquals(6, $product->images()->count());

        // Image from another product -> fails
        $product2 = Product::factory()->create();
        $this->asAdmin()->deleteJson('/api/v1/admin/products/'.$product2->id.'/images/'.$image4['id'])
            ->assertStatus(404);

        // Product has exactly one remaining image -> DELETE that image -> rejected -> DB remains -> physical file remains
        // Let's delete all but one
        $remainingImages = $product->images()->get();
        foreach ($remainingImages as $index => $img) {
            if ($index > 0) {
                $img->delete();
            }
        }
        $this->assertEquals(1, $product->images()->count());
        $lastImage = $product->images()->first();

        $this->asAdmin()->deleteJson('/api/v1/admin/products/'.$product->id.'/images/'.$lastImage->id)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        $this->assertDatabaseHas('product_images', ['id' => $lastImage->id]);
        Storage::disk('public')->assertExists($lastImage->path);
    }

    // 6. Featured Lifecycle Tests
    public function test_featured_lifecycle()
    {
        // Scheduled -> cancel succeeds
        $product = Product::factory()->create([
            'featured_from' => now()->addDays(1),
            'featured_until' => now()->addDays(5),
            'featured_cancelled_at' => null,
        ]);
        $this->asAdmin()->postJson('/api/v1/admin/products/'.$product->id.'/cancel-featured')
            ->assertStatus(200);
        $this->assertNotNull($product->fresh()->featured_cancelled_at);

        // Already cancelled -> idempotent success
        $this->asAdmin()->postJson('/api/v1/admin/products/'.$product->id.'/cancel-featured')
            ->assertStatus(200);

        // Expired -> 422
        $expired = Product::factory()->create([
            'featured_from' => now()->subDays(5),
            'featured_until' => now()->subDays(1),
            'featured_cancelled_at' => null,
        ]);
        $this->asAdmin()->postJson('/api/v1/admin/products/'.$expired->id.'/cancel-featured')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['featured']);

        // No schedule -> 422
        $noSchedule = Product::factory()->create([
            'featured_from' => null,
            'featured_until' => null,
        ]);
        $this->asAdmin()->postJson('/api/v1/admin/products/'.$noSchedule->id.'/cancel-featured')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['featured']);

        // Reschedule clears cancellation
        $this->asAdmin()->putJson('/api/v1/admin/products/'.$product->id, [
            'featured_from' => now()->addDays(2)->toIso8601ZuluString(),
            'featured_until' => now()->addDays(10)->toIso8601ZuluString(),
            'name' => 'updated',
            'price' => 10,
            'category_id' => $product->category_id,
            'supplier_id' => $product->supplier_id,
            'color' => 'Red',
            'is_visible' => true,
        ])->assertStatus(200);
        $this->assertNull($product->fresh()->featured_cancelled_at);

        // Cancelled Product excluded from current Featured
        $cancelledProduct = Product::factory()->create([
            'featured_from' => now()->subDay(),
            'featured_until' => now()->addDays(5),
            'featured_cancelled_at' => now()->subHour(),
            'is_visible' => true,
        ]);
        $response = $this->getJson('/api/v1/public/products?featured=1');
        $this->assertFalse(collect($response->json('data'))->contains('id', $cancelledProduct->id));
    }

    // 7. Visibility Provenance Tests
    public function test_visibility_provenance()
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $parentCategory = Category::factory()->create(['is_visible' => true, 'parent_id' => null]);
        $childCategory = Category::factory()->create(['is_visible' => true, 'parent_id' => $parentCategory->id]);

        $product = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => $childCategory->id,
            'is_visible' => true,
        ]);

        // Initially no visibility blocks
        $this->assertEquals(0, VisibilityBlock::where('blockable_type', Product::class)->where('blockable_id', $product->id)->count());

        // Hide Supplier -> 1 block from supplier
        app(SupplierService::class)->updateSupplier($supplier, ['is_visible' => false]);
        $blocks = VisibilityBlock::where('blockable_type', (new Product)->getMorphClass())->where('blockable_id', $product->id)->get();
        $this->assertCount(1, $blocks);
        $this->assertEquals($supplier->getMorphClass(), $blocks->first()->source_type);

        // Hide Parent -> 1 block from parent (so now 2 total)
        app(CategoryService::class)->updateCategory($parentCategory, ['is_visible' => false]);
        $blocks = VisibilityBlock::where('blockable_type', (new Product)->getMorphClass())->where('blockable_id', $product->id)->get();
        $this->assertCount(2, $blocks);

        // Hide Child -> 1 block from child
        app(CategoryService::class)->updateCategory($childCategory, ['is_visible' => false]);
        $blocks = VisibilityBlock::where('blockable_type', (new Product)->getMorphClass())->where('blockable_id', $product->id)->get();
        $this->assertCount(3, $blocks);

        // Hide Product itself -> 1 block from product itself
        app(ProductService::class)->updateProduct($product, ['is_visible' => false]);
        $blocks = VisibilityBlock::where('blockable_type', (new Product)->getMorphClass())->where('blockable_id', $product->id)->get();
        $this->assertCount(4, $blocks);

        $sources = $blocks->pluck('source_type')->toArray();
        $this->assertContains($supplier->getMorphClass(), $sources);
        $this->assertContains($parentCategory->getMorphClass(), $sources);
        $this->assertContains($product->getMorphClass(), $sources);
    }

    // 7.1 No Deletion Inheritance
    public function test_no_deletion_inheritance()
    {
        $supplier = Supplier::factory()->create(['is_visible' => false]);
        $category = Category::factory()->create(['is_visible' => false]);

        $product = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'is_visible' => true,
        ]);

        $this->assertEquals(0, DeletionBlock::where('blockable_type', (new Product)->getMorphClass())->where('blockable_id', $product->id)->count());
    }

    // 8. Deleted-Relation Tests
    public function test_deleted_relations()
    {
        $supplier = Supplier::factory()->create();
        $supplier->delete(); // soft delete
        $category = Category::factory()->create();
        $image = UploadedFile::fake()->image('test.jpg');

        // Soft-deleted supplier -> Product Create rejected
        $this->asAdmin()->postJson('/api/v1/admin/products', [
            'name' => 'Test', 'price' => 10, 'supplier_id' => $supplier->id, 'category_id' => $category->id, 'images' => [['file' => $image, 'is_primary' => true]],
        ])->assertStatus(422)->assertJsonValidationErrors(['supplier_id']);

        // Soft-deleted category -> rejected
        $supplier = Supplier::factory()->create();
        $category->delete(); // soft delete
        $this->asAdmin()->postJson('/api/v1/admin/products', [
            'name' => 'Test', 'price' => 10, 'supplier_id' => $supplier->id, 'category_id' => $category->id, 'images' => [['file' => $image, 'is_primary' => true]],
        ])->assertStatus(422)->assertJsonValidationErrors(['category_id']);

        // Child with soft-deleted Parent -> rejected
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $parent->delete();
        $this->asAdmin()->postJson('/api/v1/admin/products', [
            'name' => 'Test', 'price' => 10, 'supplier_id' => $supplier->id, 'category_id' => $child->id, 'images' => [['file' => $image, 'is_primary' => true]],
        ])->assertStatus(422)->assertJsonValidationErrors(['category_id']);

        // Real Parent Category with parent_id=null -> valid
        $parent = Category::factory()->create();
        $validProduct = $this->asAdmin()->postJson('/api/v1/admin/products', [
            'name' => 'Test', 'price' => 10, 'supplier_id' => $supplier->id, 'category_id' => $parent->id, 'images' => [['file' => $image, 'is_primary' => true]],
        ])->json('data');

        // UPDATE tests
        $softDeletedSupplier = Supplier::factory()->create(['deleted_at' => now()]);
        $softDeletedCategory = Category::factory()->create(['deleted_at' => now()]);

        $parentForChild = Category::factory()->create();
        $childWithSoftDeletedParent = Category::factory()->create(['parent_id' => $parentForChild->id]);
        $parentForChild->delete();

        // Update to soft-deleted Supplier -> rejected
        $this->asAdmin()->putJson('/api/v1/admin/products/'.$validProduct['id'], [
            'supplier_id' => $softDeletedSupplier->id,
            'category_id' => $parent->id,
            'name' => 'Updated', 'price' => 15, 'color' => 'Red',
        ])->assertStatus(422)->assertJsonValidationErrors(['supplier_id']);

        // Update to soft-deleted Category -> rejected
        $this->asAdmin()->putJson('/api/v1/admin/products/'.$validProduct['id'], [
            'supplier_id' => $supplier->id,
            'category_id' => $softDeletedCategory->id,
            'name' => 'Updated', 'price' => 15, 'color' => 'Red',
        ])->assertStatus(422)->assertJsonValidationErrors(['category_id']);

        // Update to Child with soft-deleted Parent -> rejected
        $this->asAdmin()->putJson('/api/v1/admin/products/'.$validProduct['id'], [
            'supplier_id' => $supplier->id,
            'category_id' => $childWithSoftDeletedParent->id,
            'name' => 'Updated', 'price' => 15, 'color' => 'Red',
        ])->assertStatus(422)->assertJsonValidationErrors(['category_id']);

        // Update to valid active Parent/Child relationship -> succeeds
        $activeParent = Category::factory()->create();
        $activeChild = Category::factory()->create(['parent_id' => $activeParent->id]);

        $this->asAdmin()->putJson('/api/v1/admin/products/'.$validProduct['id'], [
            'supplier_id' => $supplier->id,
            'category_id' => $activeChild->id,
            'name' => 'Updated Valid', 'price' => 20, 'color' => 'Blue',
        ])->assertStatus(200);
    }

    // 9. Category Suppliers Semantics
    public function test_category_suppliers_semantics()
    {
        $this->skipDisabledEndpoint();

        $parentCategory = Category::factory()->create(['parent_id' => null, 'is_visible' => true]);
        $childCategory = Category::factory()->create(['parent_id' => $parentCategory->id, 'is_visible' => true]);

        $supplier1 = Supplier::factory()->create(['is_visible' => true]); // Eligible
        $supplier2 = Supplier::factory()->create(['is_visible' => true]); // Ineligible (product hidden)

        Product::factory()->create([
            'supplier_id' => $supplier1->id,
            'category_id' => $childCategory->id,
            'is_visible' => true,
        ]);

        Product::factory()->create([
            'supplier_id' => $supplier2->id,
            'category_id' => $childCategory->id,
            'is_visible' => false,
        ]);

        // Requesting parent category should return supplier1 only because it belongs to child, and product is publicly eligible
        $response = $this->getJson("/api/v1/public/categories/{$parentCategory->id}/suppliers");
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($supplier1->id, $data[0]['id']);

        // Deduplication test
        Product::factory()->create([
            'supplier_id' => $supplier1->id,
            'category_id' => $childCategory->id,
            'is_visible' => true,
        ]);
        $response = $this->getJson("/api/v1/public/categories/{$parentCategory->id}/suppliers");
        $this->assertCount(1, $response->json('data')); // Should still be 1 (deduplicated)
    }

    // 10. Nested Endpoints
    public function test_nested_endpoints_products()
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $parentCat = Category::factory()->create(['is_visible' => true, 'parent_id' => null]);
        $childCat = Category::factory()->create(['is_visible' => true, 'parent_id' => $parentCat->id]);

        $validProduct = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childCat->id, 'is_visible' => true]);
        $hiddenProduct = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childCat->id, 'is_visible' => false]);
        $deletedProduct = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childCat->id, 'is_visible' => true, 'deleted_at' => now()]);

        // GET /suppliers/{supplier}/products
        $response = $this->getJson("/api/v1/public/suppliers/{$supplier->id}/products");
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($validProduct->id, $data[0]['id']);
        $this->assertArrayHasKey('next_cursor', $response->json('meta')); // cursor pagination used
    }

    // 10. Nested Endpoints — Category -> Products
    public function test_nested_category_products_endpoint()
    {
        $this->skipDisabledEndpoint();

        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $parentCat = Category::factory()->create(['is_visible' => true, 'parent_id' => null]);
        $childCat = Category::factory()->create(['is_visible' => true, 'parent_id' => $parentCat->id]);

        $validProduct = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childCat->id, 'is_visible' => true]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childCat->id, 'is_visible' => false]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $childCat->id, 'is_visible' => true, 'deleted_at' => now()]);

        // GET /categories/{category}/products (Child)
        $response = $this->getJson("/api/v1/public/categories/{$childCat->id}/products");
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($validProduct->id, $data[0]['id']);

        // GET /categories/{category}/products (Parent) - should include child's products
        $response = $this->getJson("/api/v1/public/categories/{$parentCat->id}/products");
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($validProduct->id, $data[0]['id']);
    }

    // 10.1 Similar and Supplier-Other Products
    public function test_similar_and_supplier_other_products()
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $supplier2 = Supplier::factory()->create(['is_visible' => true]);
        $category = Category::factory()->create(['is_visible' => true]);
        $category2 = Category::factory()->create(['is_visible' => true]);

        $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'is_visible' => true]);

        // Similar product (same category, different product)
        $similar = Product::factory()->create(['supplier_id' => $supplier2->id, 'category_id' => $category->id, 'is_visible' => true]);
        // Hidden similar product
        $hiddenSimilar = Product::factory()->create(['supplier_id' => $supplier2->id, 'category_id' => $category->id, 'is_visible' => false]);

        // Supplier other product (same supplier, different category)
        $other = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category2->id, 'is_visible' => true]);

        // Test similar-products
        $response = $this->getJson("/api/v1/public/products/{$product->id}/similar-products");
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($similar->id, $data[0]['id']);

        // Test supplier-other-products
        $response = $this->getJson("/api/v1/public/products/{$product->id}/supplier-other-products");
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($other->id, $data[0]['id']);
    }

    // 11. Search/Filter Composition Tests
    public function test_search_and_filter_composition()
    {
        $supplier1 = Supplier::factory()->create(['name' => 'Supplier Alpha', 'manager' => 'John Doe', 'is_visible' => true]);
        $supplier2 = Supplier::factory()->create(['name' => 'Supplier Beta', 'manager' => 'Jane Smith', 'is_visible' => true]);

        $parentCat = Category::factory()->create(['name' => 'Electronics Parent', 'is_visible' => true]);
        $childCat1 = Category::factory()->create(['name' => 'Laptops Child', 'parent_id' => $parentCat->id, 'is_visible' => true]);

        $p1 = Product::factory()->create([
            'name' => 'Gaming Laptop X', 'price' => 1500, 'supplier_id' => $supplier1->id, 'category_id' => $childCat1->id, 'is_visible' => true,
        ]);
        $p2 = Product::factory()->create([
            'name' => 'Office Laptop Y', 'price' => 500, 'supplier_id' => $supplier2->id, 'category_id' => $childCat1->id, 'is_visible' => true,
        ]);

        // Product search
        // Product name
        $this->assertCount(1, $this->getJson('/api/v1/public/products?search=Gaming')->json('data'));
        // Supplier name
        $this->assertCount(1, $this->getJson('/api/v1/public/products?search=Alpha')->json('data'));
        // Supplier manager
        $this->assertCount(1, $this->getJson('/api/v1/public/products?search=Jane')->json('data'));
        // Category name
        $this->assertCount(2, $this->getJson('/api/v1/public/products?search=Laptops')->json('data'));
        // Parent category name
        $this->assertCount(2, $this->getJson('/api/v1/public/products?search=Electronics')->json('data'));

        // Description excluded test
        $p3 = Product::factory()->create([
            'name' => 'Hidden Gem', 'description' => 'Super Secret Keyword', 'price' => 500, 'supplier_id' => $supplier2->id, 'category_id' => $childCat1->id, 'is_visible' => true,
        ]);
        $this->assertCount(0, $this->getJson('/api/v1/public/products?search=Secret')->json('data'));

        // Mixed Parent/Child category_ids[] + price ranges + multiple supplier_ids
        $response = $this->json('GET', '/api/v1/public/products', [
            'category_ids' => [$parentCat->id, $childCat1->id],
            'supplier_ids' => [$supplier1->id, $supplier2->id],
            'price_ranges' => [
                ['min' => 1000, 'max' => 2000], // should match p1
                ['min' => 400, 'max' => 600],    // should match p2 and p3
            ],
        ]);
        $response->assertStatus(200);
        $this->assertCount(3, $response->json('data'));

        // Min only
        $response = $this->json('GET', '/api/v1/public/products', [
            'price_ranges' => [['min' => 1000]],
        ]);
        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data')); // matches p1

        // Max only
        $response = $this->json('GET', '/api/v1/public/products', [
            'price_ranges' => [['min' => 0, 'max' => 600]],
        ]);
        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data')); // matches p2 and p3

        // Supplier Search - category-derived matching through publiclyEligible
        $response = $this->getJson('/api/v1/public/suppliers?search=Laptops');
        $this->assertCount(2, $response->json('data')); // both suppliers supply Laptops
    }

    // 12. Supplier Search Semantics
    public function test_supplier_search_semantics()
    {
        $supplier = Supplier::factory()->create(['name' => 'Unique Searchable Supplier', 'is_visible' => true, 'is_verified' => true]);
        $category = Category::factory()->create(['name' => 'Searchable Category Token', 'is_visible' => true]);

        // Scenario 1: Hidden but active product
        $hiddenProduct = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'is_visible' => false,
        ]);

        // Public search -> supplier shouldn't match because product is hidden (not publiclyEligible)
        $this->assertCount(0, $this->getJson('/api/v1/public/suppliers?search=Token')->json('data'));

        // Admin search -> supplier should match because product is active (despite being hidden)
        $this->assertCount(1, $this->asAdmin()->getJson('/api/v1/admin/suppliers?search=Token')->json('data'));

        // Scenario 2: Soft deleted product
        $hiddenProduct->delete();

        // Admin search -> supplier shouldn't match anymore because product is soft deleted
        $this->assertCount(0, $this->asAdmin()->getJson('/api/v1/admin/suppliers?search=Token')->json('data'));
    }

    // 13. Category Hierarchical Search Tests
    public function test_category_hierarchical_search()
    {
        // Setup data
        // A. Parent Name Match
        $livingRoom = Category::factory()->create(['name' => 'Living Room', 'is_visible' => true, 'parent_id' => null]);
        $sofas = Category::factory()->create(['name' => 'Sofas', 'is_visible' => true, 'parent_id' => $livingRoom->id]);
        $tables = Category::factory()->create(['name' => 'Tables', 'is_visible' => true, 'parent_id' => $livingRoom->id]);

        // C. Multiple Matching Children
        $sharedParent = Category::factory()->create(['name' => 'Shared Parent', 'is_visible' => true, 'parent_id' => null]);
        $childA = Category::factory()->create(['name' => 'Matching Child A', 'is_visible' => true, 'parent_id' => $sharedParent->id]);
        $childB = Category::factory()->create(['name' => 'Matching Child B', 'is_visible' => true, 'parent_id' => $sharedParent->id]);

        // D. Mixed Parent / Child Match
        $parentA = Category::factory()->create(['name' => 'MixedTerm Parent A', 'is_visible' => true, 'parent_id' => null]);
        $normalChildA = Category::factory()->create(['name' => 'Normal Child', 'is_visible' => true, 'parent_id' => $parentA->id]);

        $parentB = Category::factory()->create(['name' => 'Another Parent B', 'is_visible' => true, 'parent_id' => null]);
        $childB1 = Category::factory()->create(['name' => 'MixedTerm Child B1', 'is_visible' => true, 'parent_id' => $parentB->id]);
        foreach ([$sofas, $tables, $childA, $childB, $normalChildA, $childB1] as $child) {
            Product::factory()->create(['category_id' => $child->id]);
        }

        // Test A: Parent Name Match
        $responseA = $this->getJson('/api/v1/public/categories?search=Living+Room&parent_only=1&includes[]=children');
        $dataA = collect($responseA->json('data'));

        $this->assertTrue($dataA->contains('id', $livingRoom->id));
        $livingRoomResult = $dataA->firstWhere('id', $livingRoom->id);
        $this->assertCount(2, $livingRoomResult['children']);

        // Test B: Child Name Match
        $responseB = $this->getJson('/api/v1/public/categories?search=Sofas&parent_only=1&includes[]=children');
        $dataB = collect($responseB->json('data'));

        $this->assertTrue($dataB->contains('id', $livingRoom->id));
        $livingRoomResultB = $dataB->firstWhere('id', $livingRoom->id);
        $childrenIds = collect($livingRoomResultB['children'])->pluck('id');
        $this->assertTrue($childrenIds->contains($sofas->id));
        $this->assertFalse($dataB->contains('id', $sofas->id));

        // Test C: Multiple Matching Children
        $responseC = $this->getJson('/api/v1/public/categories?search=Matching&parent_only=1&includes[]=children');
        $dataC = collect($responseC->json('data'));

        $this->assertCount(1, $dataC->where('id', $sharedParent->id));
        $sharedParentResult = $dataC->firstWhere('id', $sharedParent->id);
        $sharedChildrenIds = collect($sharedParentResult['children'])->pluck('id');
        $this->assertTrue($sharedChildrenIds->contains($childA->id));
        $this->assertTrue($sharedChildrenIds->contains($childB->id));

        // Test D: Mixed Parent Direct Match + Child Match Under Another Parent
        $responseD = $this->getJson('/api/v1/public/categories?search=MixedTerm&parent_only=1&includes[]=children');
        $dataD = collect($responseD->json('data'));

        $this->assertCount(1, $dataD->where('id', $parentA->id));
        $parentAResult = $dataD->firstWhere('id', $parentA->id);
        $this->assertTrue(collect($parentAResult['children'])->pluck('id')->contains($normalChildA->id));

        $this->assertCount(1, $dataD->where('id', $parentB->id));
        $parentBResult = $dataD->firstWhere('id', $parentB->id);
        $this->assertTrue(collect($parentBResult['children'])->pluck('id')->contains($childB1->id));
        $this->assertFalse($dataD->contains('id', $childB1->id));
    }

    public function test_product_show_dependency_aware_response()
    {
        $admin = User::factory()->create();

        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $category = Category::factory()->create(['is_visible' => true]);
        $product = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'is_visible' => true,
        ]);

        $lifecycle = app(LifecycleService::class);
        $lifecycle->hide($product, [$product]);
        $lifecycle->hide($supplier, [$product]);
        $lifecycle->hide($category, [$product]);

        Sanctum::actingAs($admin, ['access']);

        $response = $this->postJson("/api/v1/admin/products/{$product->id}/show");

        $response->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.blocking_dependencies', ['supplier', 'category']);

        $message = $response->json('message');
        $this->assertStringContainsString('لا يمكن إظهار المنتج قبل إظهار', $message);
        $this->assertStringContainsString('المورد', $message);
        $this->assertStringContainsString('التصنيف', $message);

        // Verify Product self block still exists
        $this->assertDatabaseHas('visibility_blocks', [
            'blockable_type' => $product->getMorphClass(),
            'blockable_id' => $product->id,
            'source_type' => $product->getMorphClass(),
            'source_id' => $product->id,
        ]);

        // Show supplier and category
        $lifecycle->show($supplier, [$product]);
        $lifecycle->show($category, [$product]);

        $this->assertDatabaseHas('visibility_blocks', [
            'blockable_type' => $product->getMorphClass(),
            'blockable_id' => $product->id,
            'source_type' => $product->getMorphClass(),
            'source_id' => $product->id,
        ]);

        // Show product again should work now
        $response = $this->postJson("/api/v1/admin/products/{$product->id}/show");
        $response->assertStatus(200);
        $this->assertDatabaseMissing('visibility_blocks', [
            'blockable_type' => $product->getMorphClass(),
            'blockable_id' => $product->id,
            'source_type' => $product->getMorphClass(),
            'source_id' => $product->id,
        ]);
    }

    public function test_featured_cursor_pagination_reuses_reference_time()
    {
        // 1. Create older featured product
        $oldFeatured = Product::factory()->create([
            'is_visible' => true,
            'featured_from' => now()->subDays(10),
            'featured_until' => now()->addDays(10),
        ]);

        // 2. Create newer featured product
        $newFeatured = Product::factory()->create([
            'is_visible' => true,
            'featured_from' => now()->subDays(5),
            'featured_until' => now()->addDays(15),
        ]);

        // 3. Create non-featured product
        $nonFeatured = Product::factory()->create([
            'is_visible' => true,
            'featured_from' => null,
            'featured_until' => null,
        ]);

        // Fetch page 1 (limit 1)
        $response1 = $this->getJson('/api/v1/public/products?featured=1&limit=1');
        $response1->assertStatus(200);

        $data1 = $response1->json('data');
        $this->assertCount(1, $data1);

        $referenceTime = $response1->json('meta.featured_reference_time');
        $this->assertNotNull($referenceTime);

        $nextCursor = $response1->json('meta.next_cursor');
        $this->assertNotNull($nextCursor);

        // Fetch page 2 using cursor and the exact reference time
        $response2 = $this->getJson("/api/v1/public/products?featured=1&limit=1&cursor={$nextCursor}&featured_reference_time={$referenceTime}");
        $response2->assertStatus(200);

        $data2 = $response2->json('data');
        $this->assertNotEmpty($data2);

        // The reference time should remain unchanged in meta
        $this->assertEquals($referenceTime, $response2->json('meta.featured_reference_time'));
    }

    public function test_admin_product_cursor()
    {
        $admin = User::factory()->create();
        Sanctum::actingAs($admin, ['access']);

        Product::factory()->count(5)->create(['featured_from' => now()->subDay(), 'featured_until' => now()->addDay()]);

        $response1 = $this->getJson('/api/v1/admin/products?featured=1&limit=2');
        $response1->assertStatus(200);

        $referenceTime = $response1->json('meta.featured_reference_time');
        $this->assertNotNull($referenceTime, 'featured_reference_time must be returned in metadata');

        $nextCursor = $response1->json('meta.next_cursor');
        $this->assertNotNull($nextCursor);

        $response2 = $this->getJson("/api/v1/admin/products?featured=1&limit=2&cursor={$nextCursor}&featured_reference_time={$referenceTime}");
        $response2->assertStatus(200);
    }

    public function test_admin_trashed_product_cursor()
    {
        $admin = User::factory()->create();
        Sanctum::actingAs($admin, ['access']);

        Product::factory()->count(5)->create(['deleted_at' => now(), 'featured_from' => now()->subDay(), 'featured_until' => now()->addDay()]);

        $response1 = $this->getJson('/api/v1/admin/products/trashed?featured=1&limit=2');
        $response1->assertStatus(200);

        $referenceTime = $response1->json('meta.featured_reference_time');
        $this->assertNotNull($referenceTime, 'featured_reference_time must be returned in metadata');

        $nextCursor = $response1->json('meta.next_cursor');
        $this->assertNotNull($nextCursor);

        $response2 = $this->getJson("/api/v1/admin/products/trashed?featured=1&limit=2&cursor={$nextCursor}&featured_reference_time={$referenceTime}");
        if ($response2->status() !== 200) {
            dump($response2->json());
        }
        $response2->assertStatus(200);
    }
}
