<?php

namespace Tests\Feature;

use App\Http\Resources\PlatformStatisticResource;
use App\Mail\OtpMail;
use App\Models\About;
use App\Models\Category;
use App\Models\Governorate;
use App\Models\PlatformStatistic;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VisibilityBlock;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Normalized API response contracts (single resources, lifecycle actions, errors,
 * nested collections, paginate=0, Featured serialization, delivery areas, messages).
 */
class ResponseContractTest extends TestCase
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

    private function admin(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->withHeaders($this->headers)->json($method, $uri, $data);
    }

    private function assertEmptyErrorsObject(TestResponse $response): void
    {
        $this->assertStringContainsString('"errors":{}', $response->getContent());
    }

    /**
     * Recursively assert no raw relationship FK / pivot keys anywhere in the payload.
     */
    private function assertNoRawForeignKeys(array $payload): void
    {
        array_walk_recursive($payload, fn () => null);

        foreach ($payload as $key => $value) {
            $this->assertNotContains($key, ['supplier_id', 'category_id', 'parent_id', 'governorate_id', 'product_id', 'pivot'], "Leaked key [{$key}]");

            if (is_array($value)) {
                $this->assertNoRawForeignKeys($value);
            }
        }
    }

    // ------------------------------------------------------------------ Single resources & delete

    public function test_product_show_action_returns_the_resource_directly(): void
    {
        $product = Product::factory()->create();
        app(ProductService::class)->hideProduct($product);

        $response = $this->admin('POST', "/api/v1/admin/products/{$product->id}/show")->assertOk();

        $response->assertJsonPath('data.id', $product->id)->assertJsonPath('data.is_visible', true);
        $this->assertArrayNotHasKey('product', $response->json('data'));
    }

    public function test_soft_delete_requires_confirm_and_returns_the_deleted_resource(): void
    {
        $category = Category::factory()->create();
        $supplier = Supplier::factory()->create();
        Product::factory()->count(2)->create(['category_id' => $category->id, 'supplier_id' => $supplier->id]);
        $product = Product::factory()->create();

        $targets = [
            'products' => $product->id,
            'suppliers' => $supplier->id,
            'categories' => $category->id,
        ];

        foreach ($targets as $module => $id) {
            $this->admin('DELETE', "/api/v1/admin/{$module}/{$id}")->assertUnprocessable()->assertJsonValidationErrors(['confirm']);
            $this->admin('DELETE', "/api/v1/admin/{$module}/{$id}", ['confirm' => false])->assertUnprocessable()->assertJsonValidationErrors(['confirm']);

            $response = $this->admin('DELETE', "/api/v1/admin/{$module}/{$id}", ['confirm' => true])->assertOk();
            $response->assertJsonPath('data.id', $id);
            $this->assertNotNull($response->json('data.deleted_at'), $module);
            $this->assertNoRawForeignKeys($response->json('data'));
        }

        // Trashed-context (provenance) counts on the returned deleted Resources.
        $this->admin('DELETE', "/api/v1/admin/categories/{$category->id}", ['confirm' => true])->assertNotFound();
    }

    public function test_deleted_category_and_supplier_resources_use_trashed_counts(): void
    {
        $category = Category::factory()->create();
        $supplier = Supplier::factory()->create();
        Product::factory()->count(2)->create(['category_id' => $category->id, 'supplier_id' => $supplier->id]);

        $this->admin('DELETE', "/api/v1/admin/categories/{$category->id}", ['confirm' => true])
            ->assertOk()->assertJsonPath('data.products_count', 2);

        $otherSupplier = Supplier::factory()->create();
        Product::factory()->count(3)->create(['supplier_id' => $otherSupplier->id]);
        $this->admin('DELETE', "/api/v1/admin/suppliers/{$otherSupplier->id}", ['confirm' => true])
            ->assertOk()->assertJsonPath('data.products_count', 3);
    }

    public function test_force_delete_requires_confirm_for_all_modules(): void
    {
        foreach ([
            'products' => Product::factory()->create()->id,
            'suppliers' => Supplier::factory()->create()->id,
            'categories' => Category::factory()->create()->id,
        ] as $module => $id) {
            $this->admin('DELETE', "/api/v1/admin/{$module}/{$id}/force")->assertUnprocessable()->assertJsonValidationErrors(['confirm']);
            $this->admin('DELETE', "/api/v1/admin/{$module}/{$id}/force", ['confirm' => true])->assertOk();
        }
    }

    // ------------------------------------------------------------------ Mutations on trashed records

    public function test_normal_mutations_on_trashed_records_return_404(): void
    {
        $product = Product::factory()->create([
            'featured_from' => now()->subDay(),
            'featured_until' => now()->addDay(),
        ]);
        $image = $product->images()->create(['path' => 'product_images/a.jpg', 'is_primary' => true]);
        $secondary = $product->images()->create(['path' => 'product_images/b.jpg', 'is_primary' => false]);
        app(ProductService::class)->softDeleteProduct($product);

        $p = "/api/v1/admin/products/{$product->id}";
        $this->admin('PUT', $p, ['name' => 'X'])->assertNotFound();
        $this->admin('POST', "{$p}/hide")->assertNotFound();
        $this->admin('POST', "{$p}/show")->assertNotFound();
        $this->admin('DELETE', $p, ['confirm' => true])->assertNotFound();
        $this->admin('POST', "{$p}/cancel-featured")->assertNotFound();
        $this->withHeaders($this->headers)->post("{$p}/images", ['image' => UploadedFile::fake()->image('n.jpg')])->assertNotFound();
        $this->admin('DELETE', "{$p}/images/{$secondary->id}")->assertNotFound();
        $this->admin('PATCH', "{$p}/images/{$secondary->id}/set-primary")->assertNotFound();
        $this->withHeaders($this->headers)->post("{$p}/images/change-primary", ['image' => UploadedFile::fake()->image('c.jpg')])->assertNotFound();
        $this->assertTrue($image->fresh()->is_primary);

        $supplier = Supplier::factory()->create();
        app(SupplierService::class)->softDeleteSupplier($supplier);
        $s = "/api/v1/admin/suppliers/{$supplier->id}";
        $this->admin('PUT', $s, ['name' => 'X'])->assertNotFound();
        foreach (['hide', 'show', 'verify', 'unverify'] as $action) {
            $this->admin('POST', "{$s}/{$action}")->assertNotFound();
        }
        $this->admin('DELETE', $s, ['confirm' => true])->assertNotFound();

        $category = Category::factory()->create(['image' => 'categories/c.jpg']);
        app(CategoryService::class)->softDeleteCategory($category);
        $c = "/api/v1/admin/categories/{$category->id}";
        $this->admin('PUT', $c, ['name' => 'X'])->assertNotFound();
        $this->admin('POST', "{$c}/hide")->assertNotFound();
        $this->admin('POST', "{$c}/show")->assertNotFound();
        $this->admin('DELETE', $c, ['confirm' => true])->assertNotFound();

        // Still valid for trashed records.
        $this->assertContains($product->id, collect($this->admin('GET', '/api/v1/admin/products/trashed?paginate=0&limit=16')->assertOk()->json('data'))->pluck('id'));
        $this->admin('GET', "{$p}/delete-impact")->assertOk();
        $this->admin('POST', "{$p}/restore")->assertOk();
        $this->admin('POST', "{$s}/restore")->assertOk();
        $this->admin('DELETE', "{$c}/force", ['confirm' => true])->assertOk();
    }

    // ------------------------------------------------------------------ Show with external blockers

    public function test_show_action_with_external_blockers_returns_409_and_keeps_causes(): void
    {
        // Product: own + Supplier cause.
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create(['supplier_id' => $supplier->id]);
        app(ProductService::class)->hideProduct($product);
        app(SupplierService::class)->hideSupplier($supplier);

        $response = $this->admin('POST', "/api/v1/admin/products/{$product->id}/show")->assertStatus(409);
        $response->assertJsonPath('errors.blocking_dependencies', ['supplier']);
        $this->assertSame(2, VisibilityBlock::where('blockable_type', 'product')->where('blockable_id', $product->id)->count());

        // Category (Child): own + Parent cause.
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        app(CategoryService::class)->hideCategory($child);
        app(CategoryService::class)->hideCategory($parent);

        $this->admin('POST', "/api/v1/admin/categories/{$child->id}/show")
            ->assertStatus(409)
            ->assertJsonPath('errors.blocking_dependencies', ['parent_category']);
        $this->assertSame(2, VisibilityBlock::where('blockable_type', 'category')->where('blockable_id', $child->id)->count());

        // Supplier: the domain gives Suppliers no external visibility source today, so the
        // shared guard is exercised with a directly created external cause.
        $blockedSupplier = Supplier::factory()->create();
        app(SupplierService::class)->hideSupplier($blockedSupplier);
        VisibilityBlock::create(['blockable_type' => 'supplier', 'blockable_id' => $blockedSupplier->id, 'source_type' => 'category', 'source_id' => $parent->id]);

        $this->admin('POST', "/api/v1/admin/suppliers/{$blockedSupplier->id}/show")
            ->assertStatus(409)
            ->assertJsonStructure(['errors' => ['blocking_dependencies']]);
        $this->assertSame(2, VisibilityBlock::where('blockable_type', 'supplier')->where('blockable_id', $blockedSupplier->id)->count());

        // Without external causes Show still succeeds (Resource directly).
        $free = Supplier::factory()->create();
        app(SupplierService::class)->hideSupplier($free);
        $this->admin('POST', "/api/v1/admin/suppliers/{$free->id}/show")->assertOk()->assertJsonPath('data.is_visible', true);
    }

    // ------------------------------------------------------------------ Collections & nested parents

    public function test_paginate_zero_has_no_links_for_canonical_and_nested_collections(): void
    {
        $category = Category::factory()->create();
        $supplier = Supplier::factory()->create();
        Product::factory()->create(['category_id' => $category->id, 'supplier_id' => $supplier->id]);
        $emptySupplier = Supplier::factory()->create();

        foreach ([
            '/api/v1/public/suppliers?paginate=0',
            '/api/v1/public/categories?paginate=0',
            '/api/v1/public/products?paginate=0',
            "/api/v1/public/suppliers/{$supplier->id}/categories?paginate=0",
        ] as $uri) {
            $this->assertOneShotCollection($this->getJson($uri)->assertOk(), $uri);
        }

        $empty = $this->getJson("/api/v1/public/suppliers/{$emptySupplier->id}/categories?paginate=0")->assertOk();
        $this->assertSame([], $empty->json('data'));
        $empty->assertJsonPath('meta.count', 0)->assertJsonPath('meta.total_count', 0);

        // Paginated nested endpoint keeps top-level links.
        $this->assertArrayHasKey('links', $this->getJson("/api/v1/public/suppliers/{$supplier->id}/categories")->json());
    }

    public function test_paginate_zero_has_no_links_for_category_suppliers_collection(): void
    {
        $this->skipDisabledEndpoint();

        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id]);
        $emptyCategory = Category::factory()->create();

        $uri = "/api/v1/public/categories/{$category->id}/suppliers?paginate=0";
        $this->assertOneShotCollection($this->getJson($uri)->assertOk(), $uri);

        $empty = $this->getJson("/api/v1/public/categories/{$emptyCategory->id}/suppliers?paginate=0")->assertOk();
        $this->assertSame([], $empty->json('data'));
        $empty->assertJsonPath('meta.count', 0)->assertJsonPath('meta.total_count', 0);

        $this->assertArrayHasKey('links', $this->getJson("/api/v1/public/categories/{$category->id}/suppliers")->json());
    }

    private function assertOneShotCollection(TestResponse $response, string $uri): void
    {
        $this->assertArrayNotHasKey('links', $response->json(), $uri);
        $this->assertIsArray($response->json('data'));
        $this->assertSame(count($response->json('data')), $response->json('meta.count'), $uri);
        $this->assertArrayNotHasKey('featured_reference_time', $response->json('meta'), $uri);
    }

    public function test_nested_collections_return_404_for_unavailable_parents(): void
    {
        $hiddenSupplier = Supplier::factory()->create();
        app(SupplierService::class)->hideSupplier($hiddenSupplier);
        $hiddenCategory = Category::factory()->create();
        app(CategoryService::class)->hideCategory($hiddenCategory);
        $hiddenProduct = Product::factory()->create();
        app(ProductService::class)->hideProduct($hiddenProduct);

        $missing = 999999;
        foreach ([
            "suppliers/{$missing}/products", "suppliers/{$hiddenSupplier->id}/products",
            "suppliers/{$missing}/categories", "suppliers/{$hiddenSupplier->id}/categories",
            "categories/{$missing}/children", "categories/{$hiddenCategory->id}/children",
            "products/{$missing}/similar-products", "products/{$hiddenProduct->id}/similar-products",
            "products/{$missing}/supplier-other-products", "products/{$hiddenProduct->id}/supplier-other-products",
        ] as $path) {
            $response = $this->getJson("/api/v1/public/{$path}")->assertNotFound();
            $this->assertEmptyErrorsObject($response);
        }

        // Eligible parents with no matching items: 200 with [].
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();
        // Non-empty Parent (direct Product) without Children.
        Product::factory()->create(['category_id' => $category->id]);
        $lonely = Product::factory()->create();

        foreach ([
            "suppliers/{$supplier->id}/products", "suppliers/{$supplier->id}/categories",
            "categories/{$category->id}/children",
            "products/{$lonely->id}/similar-products", "products/{$lonely->id}/supplier-other-products",
        ] as $path) {
            $this->getJson("/api/v1/public/{$path}")->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.count', 0);
        }
    }

    public function test_category_nested_collections_return_404_for_unavailable_parents(): void
    {
        $this->skipDisabledEndpoint();

        $hiddenCategory = Category::factory()->create();
        app(CategoryService::class)->hideCategory($hiddenCategory);

        $missing = 999999;
        foreach ([
            "categories/{$missing}/products", "categories/{$hiddenCategory->id}/products",
            "categories/{$missing}/suppliers", "categories/{$hiddenCategory->id}/suppliers",
        ] as $path) {
            $response = $this->getJson("/api/v1/public/{$path}")->assertNotFound();
            $this->assertEmptyErrorsObject($response);
        }

        $category = Category::factory()->create();
        foreach (["categories/{$category->id}/products", "categories/{$category->id}/suppliers"] as $path) {
            $this->getJson("/api/v1/public/{$path}")->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.count', 0);
        }
    }

    // ------------------------------------------------------------------ Featured reference time

    public function test_is_featured_uses_the_traversal_reference_time(): void
    {
        $referenceTime = now()->subHour();

        // Featured at the reference instant, but no longer featured "now".
        $wasFeatured = Product::factory()->create([
            'created_at' => now()->subDays(20),
            'featured_from' => now()->subHours(2),
            'featured_until' => now()->subMinutes(30),
        ]);
        $newer = Product::factory()->create();

        // Public order is newest first; is_featured is serialized at the reference instant.
        $response = $this->getJson('/api/v1/public/products?featured_reference_time='.$referenceTime->timestamp)->assertOk();
        $response->assertJsonPath('meta.featured_reference_time', $referenceTime->timestamp)
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.is_featured', false)
            ->assertJsonPath('data.1.id', $wasFeatured->id)
            ->assertJsonPath('data.1.is_featured', true);

        // The Featured filter uses the same reference instant.
        $this->getJson('/api/v1/public/products?featured=1&featured_reference_time='.$referenceTime->timestamp)
            ->assertOk()->assertJsonPath('data.*.id', [$wasFeatured->id]);

        // Fresh traversal (reference = now): not featured.
        $fresh = collect($this->getJson('/api/v1/public/products')->json('data'))->firstWhere('id', $wasFeatured->id);
        $this->assertFalse($fresh['is_featured']);

        // Single Show evaluates the current state.
        $this->getJson("/api/v1/public/products/{$wasFeatured->id}")->assertJsonPath('data.is_featured', false);
    }

    // ------------------------------------------------------------------ Delivery / FK leakage

    public function test_delivery_areas_expose_only_id_and_name_and_no_raw_foreign_keys(): void
    {
        $governorates = collect(['Cairo', 'Giza'])->map(fn ($name) => Governorate::create(['name' => $name]));
        $product = Product::factory()->create(['delivery_available' => true, 'delivery_from_days' => 1, 'delivery_to_days' => 3]);
        $product->deliveryAreas()->sync($governorates->pluck('id'));

        $data = $this->admin('GET', "/api/v1/admin/products/{$product->id}?includes[]=deliveryAreas&includes[]=supplier&includes[]=category")
            ->assertOk()->json('data');

        $this->assertCount(2, $data['delivery']['areas']);
        foreach ($data['delivery']['areas'] as $area) {
            $this->assertSame(['id', 'name'], array_keys($area));
        }
        $this->assertNoRawForeignKeys($data);

        $unavailable = Product::factory()->create(['delivery_available' => false]);
        $this->admin('GET', "/api/v1/admin/products/{$unavailable->id}?includes[]=deliveryAreas")
            ->assertJsonPath('data.delivery.areas', [])
            ->assertJsonPath('data.delivery.period', null);
    }

    // ------------------------------------------------------------------ Errors

    public function test_error_responses_use_an_empty_errors_object(): void
    {
        Mail::fake();

        // 401 global.
        $this->assertEmptyErrorsObject($this->getJson('/api/v1/admin/categories')->assertUnauthorized());

        // 403 global (refresh-only token on an access route).
        $refresh = User::factory()->create()->createToken('r', ['refresh'])->plainTextToken;
        $this->assertEmptyErrorsObject($this->withHeaders(['Authorization' => "Bearer {$refresh}"])->getJson('/api/v1/admin/categories')->assertForbidden());
        $this->app['auth']->forgetGuards(); // the resolved refresh-token user must not leak into later requests

        // 404 manual (public ineligible Category).
        $hidden = Category::factory()->create();
        app(CategoryService::class)->hideCategory($hidden);
        $this->assertEmptyErrorsObject($this->getJson("/api/v1/public/categories/{$hidden->id}")->assertNotFound());

        // 409 global conflict.
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        app(CategoryService::class)->softDeleteCategory($parent);
        $this->assertEmptyErrorsObject($this->admin('POST', "/api/v1/admin/categories/{$child->id}/restore")->assertStatus(409));

        // 429 manual (OTP cooldown), in Arabic.
        $user = User::factory()->create(['email' => 'otp@example.com']);
        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => $user->email])->assertOk();
        $cooldown = $this->postJson('/api/v1/auth/forgot-password', ['identifier' => $user->email])->assertStatus(429);
        // The only content of a 429's errors object is the actual remaining wait.
        $this->assertSame(['retry_after_seconds'], array_keys($cooldown->json('errors')));
        $this->assertIsInt($cooldown->json('errors.retry_after_seconds'));
        $this->assertStringNotContainsString('Please wait', $cooldown->json('message'));
        Mail::assertSent(OtpMail::class);
    }

    public function test_change_primary_without_primary_image_returns_404(): void
    {
        $product = Product::factory()->create();

        $response = $this->withHeaders($this->headers)
            ->post("/api/v1/admin/products/{$product->id}/images/change-primary", ['image' => UploadedFile::fake()->image('c.jpg')])
            ->assertNotFound();

        $this->assertEmptyErrorsObject($response);
    }

    // ------------------------------------------------------------------ Arabic messages

    public function test_validation_messages_do_not_leak_raw_english_field_names(): void
    {
        $product = $this->admin('POST', '/api/v1/admin/products', [])->assertUnprocessable();
        $supplier = $this->admin('POST', '/api/v1/admin/suppliers', [])->assertUnprocessable();
        $limits = $this->getJson('/api/v1/public/suppliers?limit=17&products_limit=17&categories_limit=0&search[]=x')->assertUnprocessable();

        $messages = collect([$product, $supplier, $limits])->flatMap(fn ($response) => collect($response->json('errors'))->flatten())->implode(' | ');

        foreach (['supplier_id', 'category_id', 'price', 'images', 'logo', 'cover', 'manager', 'limit', 'products_limit', 'categories_limit', 'search'] as $field) {
            $this->assertStringNotContainsString($field, $messages, "Raw field name [{$field}] leaked");
        }

        // Deleted-Parent assignment message is Arabic.
        $deletedParent = Category::factory()->create(['deleted_at' => now()]);
        $child = Category::factory()->create(['parent_id' => $deletedParent->id]);
        $response = $this->withHeaders($this->headers)->post('/api/v1/admin/products', [
            'name' => 'P', 'price' => 1,
            'supplier_id' => Supplier::factory()->create()->id,
            'category_id' => $child->id,
            'images' => [['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => true]],
        ])->assertUnprocessable();
        $this->assertStringNotContainsString('Cannot assign', implode(' ', $response->json('errors.category_id')));
    }

    // ------------------------------------------------------------------ Platform statistics

    public function test_platform_statistics_values_preserved_and_resource_is_query_free(): void
    {
        About::create(['experience_start_year' => now()->year - 7]);
        Product::factory()->count(2)->create();

        $this->getJson('/api/v1/public/platform/statistics')
            ->assertOk()
            ->assertJsonPath('data.years_of_experience', 7)
            ->assertJsonPath('data.products_count', 2)
            ->assertJsonPath('data.categories_count', 2)
            ->assertJsonPath('data.suppliers_count', 2);

        $prepared = PlatformStatistic::snapshot();

        DB::flushQueryLog();
        DB::enableQueryLog();
        (new PlatformStatisticResource($prepared))->toArray(request());
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(0, $queries);
    }

    // ------------------------------------------------------------------ Collection contract regression

    public function test_collection_contracts_remain_arrays_with_top_level_meta_and_links(): void
    {
        Product::factory()->count(5)->create();

        foreach ([
            '/api/v1/admin/products', '/api/v1/admin/suppliers', '/api/v1/admin/categories',
            '/api/v1/admin/products/trashed', '/api/v1/admin/suppliers/trashed', '/api/v1/admin/categories/trashed',
        ] as $uri) {
            $json = $this->admin('GET', $uri)->assertOk()->json();

            $this->assertTrue(array_is_list($json['data']), $uri);
            $this->assertArrayHasKey('links', $json, $uri);
            $this->assertArrayHasKey('total_count', $json['meta'], $uri);
            $this->assertSame(count($json['data']), $json['meta']['count'], $uri);
            if (str_contains($uri, 'trashed')) {
                $this->assertArrayHasKey('total_trashed', $json['meta'], $uri);
            }
        }
    }
}
