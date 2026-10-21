<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Governorate;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\SupplierService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Product "New" (new_started_at + configured hours, qualifying-edit restart) and
 * "Featured" (persisted schedule, stable reference time) end-to-end.
 */
class ProductNewFeaturedTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $t0;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->t0 = Carbon::parse('2026-10-05 10:00:00');
        $this->travelTo($this->t0);

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function admin(string $method, string $uri, array $data = []): TestResponse
    {
        $response = $this->withHeaders($this->headers)->{strtolower($method)}($uri, $data);
        $this->app['auth']->forgetGuards();

        return $response;
    }

    /** Product created at t0 with $images images (first is primary). */
    private function product(int $images = 2, array $attributes = []): Product
    {
        $product = Product::factory()->create(array_merge(['price' => 100], $attributes));

        for ($i = 0; $i < $images; $i++) {
            Storage::disk('public')->put("product_images/{$product->id}-{$i}.jpg", 'x');
            $product->images()->create(['path' => "product_images/{$product->id}-{$i}.jpg", 'is_primary' => $i === 0]);
        }

        return $product;
    }

    private function newStartedAt(Product $product): Carbon
    {
        return Product::withTrashed()->findOrFail($product->id)->new_started_at;
    }

    private function assertNewStartedAt(Carbon $expected, Product $product): void
    {
        $this->assertSame($expected->toDateTimeString(), $this->newStartedAt($product)->toDateTimeString());
    }

    private function isNewViaApi(Product $product): bool
    {
        return $this->admin('GET', "/api/v1/admin/products/{$product->id}")->assertOk()->json('data.is_new');
    }

    // ================================================================== NEW

    public function test_product_is_new_on_create_and_stops_after_exactly_72_hours(): void
    {
        $this->assertSame(72, Product::newDurationHours());

        $product = $this->product();
        $this->assertNewStartedAt($this->t0, $product);
        $this->assertTrue($this->isNewViaApi($product));

        // Exactly at the end of the window: still New (new_started_at + 72h >= T).
        $this->travelTo($this->t0->copy()->addHours(72));
        $this->assertTrue($this->isNewViaApi($product));
        $this->assertSame([$product->id], $this->filterIds('new=1'));

        // One second later: no longer New.
        $this->travelTo($this->t0->copy()->addHours(72)->addSecond());
        $this->assertFalse($this->isNewViaApi($product));
        $this->assertSame([], $this->filterIds('new=1'));
        $this->assertSame([$product->id], $this->filterIds('new=0'));
    }

    public function test_product_created_through_the_api_starts_its_new_window_at_creation(): void
    {
        $response = $this->admin('POST', '/api/v1/admin/products', [
            'name' => 'Sofa', 'price' => 10,
            'supplier_id' => Supplier::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'images' => [['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => 1]],
        ])->assertCreated();

        $this->assertTrue($response->json('data.is_new'));
        $this->assertArrayNotHasKey('new_started_at', $response->json('data'));
        $this->assertNewStartedAt($this->t0, Product::findOrFail($response->json('data.id')));
    }

    public function test_actual_field_edit_while_new_restarts_the_window(): void
    {
        $product = $this->product();
        $edit = $this->t0->copy()->addHours(53); // Wednesday 15:00 in the approved example

        $this->travelTo($edit);
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", ['price' => 150])->assertOk();
        $this->assertNewStartedAt($edit, $product);

        // Past the original window, still New until edit + 72h (inclusive).
        $this->travelTo($edit->copy()->addHours(72));
        $this->assertTrue($this->isNewViaApi($product));
        $this->travelTo($edit->copy()->addHours(72)->addSecond());
        $this->assertFalse($this->isNewViaApi($product));
    }

    public function test_every_content_field_kind_is_qualifying(): void
    {
        $fields = [
            'name' => 'Renamed',
            'description' => 'Changed',
            'color' => 'Beige / Brown',
            'size' => '200×180 سم',
            'manufacturing_origin_country' => 'Italy',
            'size_visible' => false,
            'category_id' => fn () => Category::factory()->create()->id,
            'supplier_id' => fn () => Supplier::factory()->create()->id,
        ];

        foreach ($fields as $field => $value) {
            $product = $this->product(1);
            $edit = $this->t0->copy()->addHours(10);
            $this->travelTo($edit);

            $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", [$field => value($value)])->assertOk();
            $this->assertNewStartedAt($edit, $product);

            $this->travelTo($this->t0);
        }
    }

    public function test_same_value_patch_does_not_restart(): void
    {
        $product = $this->product(1, [
            'name' => 'Sofa', 'price' => 100, 'color' => 'Beige',
            'featured_from' => '2026-10-06T00:00:00Z', 'featured_until' => '2026-10-07T00:00:00Z',
        ]);

        $this->travelTo($this->t0->copy()->addHours(5));
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", [
            'name' => 'Sofa',
            'price' => '100.00',
            'color' => 'Beige',
            'supplier_id' => (string) $product->supplier_id,
            'category_id' => $product->category_id,
            'featured_from' => '2026-10-06T00:00:00Z',
            'featured_until' => '2026-10-07T00:00:00Z',
        ])->assertOk();

        $this->assertNewStartedAt($this->t0, $product);

        // Visibility-only intent (Hide/Show semantics) is not a content edit either.
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", ['is_visible' => false])->assertOk();
        $this->assertNewStartedAt($this->t0, $product);
    }

    public function test_edit_after_new_expired_does_not_make_it_new_again(): void
    {
        $product = $this->product();
        $this->travelTo($this->t0->copy()->addHours(96));

        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", ['price' => 999, 'featured_from' => '2026-10-09T00:00:00Z', 'featured_until' => '2026-10-20T00:00:00Z'])->assertOk();

        $this->assertNewStartedAt($this->t0, $product);
        $this->assertFalse($this->isNewViaApi($product));
    }

    public function test_delivery_change_restarts_and_delivery_no_op_does_not(): void
    {
        $areas = collect(['Cairo', 'Giza', 'Alex'])->map(fn ($name) => Governorate::create(['name' => $name])->id);
        $product = $this->product(1, ['delivery_available' => true, 'delivery_from_days' => 1, 'delivery_to_days' => 3]);
        $product->deliveryAreas()->sync([$areas[0], $areas[1]]);

        // No-op: same days and the same area set (different order).
        $this->travelTo($this->t0->copy()->addHours(2));
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", [
            'delivery_available' => true, 'delivery_from_days' => 1, 'delivery_to_days' => 3,
            'delivery_areas' => [$areas[1], $areas[0]],
        ])->assertOk();
        $this->assertNewStartedAt($this->t0, $product);

        // Area set change only.
        $areaEdit = $this->t0->copy()->addHours(4);
        $this->travelTo($areaEdit);
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", [
            'delivery_available' => true, 'delivery_from_days' => 1, 'delivery_to_days' => 3,
            'delivery_areas' => [$areas[0], $areas[2]],
        ])->assertOk();
        $this->assertNewStartedAt($areaEdit, $product);

        // Delivery days change only.
        $daysEdit = $this->t0->copy()->addHours(6);
        $this->travelTo($daysEdit);
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", ['delivery_available' => true, 'delivery_from_days' => 2, 'delivery_to_days' => 3])->assertOk();
        $this->assertNewStartedAt($daysEdit, $product);
    }

    public function test_image_mutations_while_new_restart_the_window(): void
    {
        $cases = [
            'add' => fn (Product $p) => $this->admin('POST', "/api/v1/admin/products/{$p->id}/images", ['image' => UploadedFile::fake()->image('n.jpg')])->assertCreated(),
            'delete' => fn (Product $p) => $this->admin('DELETE', "/api/v1/admin/products/{$p->id}/images/".$p->images()->where('is_primary', false)->value('id'))->assertOk(),
            'set-primary' => fn (Product $p) => $this->admin('PATCH', "/api/v1/admin/products/{$p->id}/images/".$p->images()->where('is_primary', false)->value('id').'/set-primary')->assertOk(),
            'replace-primary' => fn (Product $p) => $this->admin('POST', "/api/v1/admin/products/{$p->id}/images/change-primary", ['image' => UploadedFile::fake()->image('r.png')])->assertOk(),
        ];

        foreach ($cases as $label => $mutate) {
            $this->travelTo($this->t0);
            $product = $this->product(2);

            $edit = $this->t0->copy()->addHours(71);
            $this->travelTo($edit);
            $mutate($product);

            $this->assertSame($edit->toDateTimeString(), $this->newStartedAt($product)->toDateTimeString(), $label);
        }
    }

    public function test_image_mutations_after_new_expired_do_not_revive_new(): void
    {
        $cases = [
            'add' => fn (Product $p) => $this->admin('POST', "/api/v1/admin/products/{$p->id}/images", ['image' => UploadedFile::fake()->image('n.jpg')])->assertCreated(),
            'delete' => fn (Product $p) => $this->admin('DELETE', "/api/v1/admin/products/{$p->id}/images/".$p->images()->where('is_primary', false)->value('id'))->assertOk(),
            'set-primary' => fn (Product $p) => $this->admin('PATCH', "/api/v1/admin/products/{$p->id}/images/".$p->images()->where('is_primary', false)->value('id').'/set-primary')->assertOk(),
            'replace-primary' => fn (Product $p) => $this->admin('POST', "/api/v1/admin/products/{$p->id}/images/change-primary", ['image' => UploadedFile::fake()->image('r.png')])->assertOk(),
        ];

        foreach ($cases as $label => $mutate) {
            $this->travelTo($this->t0);
            $product = $this->product(2);

            $this->travelTo($this->t0->copy()->addHours(72)->addSecond());
            $mutate($product);

            $this->assertSame($this->t0->toDateTimeString(), $this->newStartedAt($product)->toDateTimeString(), $label);
            $this->assertFalse($this->isNewViaApi($product), $label);
        }
    }

    public function test_set_primary_on_the_current_primary_is_a_no_op(): void
    {
        $product = $this->product(2);
        $this->travelTo($this->t0->copy()->addHours(3));

        $primary = $product->images()->where('is_primary', true)->value('id');
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}/images/{$primary}/set-primary")->assertOk();

        $this->assertNewStartedAt($this->t0, $product);
    }

    public function test_product_lifecycle_actions_do_not_restart(): void
    {
        $product = $this->product();
        $service = app(ProductService::class);
        $this->travelTo($this->t0->copy()->addHours(1));

        $this->admin('POST', "/api/v1/admin/products/{$product->id}/hide")->assertOk();
        $this->assertNewStartedAt($this->t0, $product);

        $this->admin('POST', "/api/v1/admin/products/{$product->id}/show")->assertOk();
        $this->assertNewStartedAt($this->t0, $product);

        $this->admin('DELETE', "/api/v1/admin/products/{$product->id}", ['confirm' => true])->assertOk();
        $this->assertNewStartedAt($this->t0, $product);

        $this->admin('POST', "/api/v1/admin/products/{$product->id}/restore")->assertOk();
        $this->assertNewStartedAt($this->t0, $product);

        $service->hideProduct($product->fresh());
        $service->showProduct($product->fresh());
        $this->assertNewStartedAt($this->t0, $product);
    }

    public function test_supplier_and_category_cascades_do_not_restart(): void
    {
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $product = $this->product(1, ['category_id' => $child->id]);
        $supplier = $product->supplier;

        $this->travelTo($this->t0->copy()->addHours(2));

        $suppliers = app(SupplierService::class);
        $suppliers->hideSupplier($supplier);
        $suppliers->showSupplier($supplier->fresh());
        $suppliers->softDeleteSupplier($supplier->fresh());
        $suppliers->restoreSupplier(Supplier::withTrashed()->findOrFail($supplier->id));

        $categories = app(CategoryService::class);
        $categories->hideCategory($parent);
        $categories->showCategory($parent->fresh());
        $categories->hideCategory($child->fresh());
        $categories->showCategory($child->fresh());
        $categories->softDeleteCategory($parent->fresh());

        $this->assertNewStartedAt($this->t0, $product);
    }

    public function test_featured_schedule_change_restarts_same_schedule_does_not_and_cancel_does_not(): void
    {
        $product = $this->product(1, ['featured_from' => '2026-10-05T00:00:00Z', 'featured_until' => '2026-10-10T00:00:00Z']);

        $this->travelTo($this->t0->copy()->addHours(1));
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", ['featured_from' => '2026-10-05T00:00:00Z', 'featured_until' => '2026-10-10T00:00:00Z'])->assertOk();
        $this->assertNewStartedAt($this->t0, $product);

        $this->admin('POST', "/api/v1/admin/products/{$product->id}/cancel-featured")->assertOk()->assertJsonPath('data.is_featured', false);
        $this->assertNewStartedAt($this->t0, $product);

        $edit = $this->t0->copy()->addHours(2);
        $this->travelTo($edit);
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", ['featured_until' => '2026-10-12T00:00:00Z'])->assertOk()->assertJsonPath('data.is_featured', true);
        $this->assertNewStartedAt($edit, $product);
    }

    public function test_new_filter_agrees_with_is_new_and_composes_with_other_filters(): void
    {
        $category = Category::factory()->create();
        $old = $this->product(1, ['category_id' => $category->id, 'price' => 50]);
        $this->travelTo($this->t0->copy()->addHours(48));
        $fresh = $this->product(1, ['category_id' => $category->id, 'price' => 50]);
        $freshExpensive = $this->product(1, ['category_id' => $category->id, 'price' => 500]);

        // At t0 + 72h: $old is exactly at its boundary (New), then one second later it is not.
        foreach ([$this->t0->copy()->addHours(72), $this->t0->copy()->addHours(72)->addSecond()] as $at) {
            $this->travelTo($at);
            $rows = collect($this->admin('GET', '/api/v1/admin/products?limit=16&paginate=0')->json('data'));
            $newIds = $rows->where('is_new', true)->pluck('id')->sort()->values()->all();

            $filtered = collect($this->filterIds('new=1'))->sort()->values()->all();
            $this->assertSame($newIds, $filtered);
        }

        $query = "new=1&category_ids[]={$category->id}&price_ranges[0][max]=100&search=".urlencode($fresh->name);
        $this->assertSame([$fresh->id], $this->filterIds($query));
        $this->assertNotContains($freshExpensive->id, $this->filterIds('new=1&price_ranges[0][max]=100'));
    }

    private function filterIds(string $query): array
    {
        return collect($this->admin('GET', "/api/v1/admin/products?paginate=0&limit=16&{$query}")->assertOk()->json('data'))->pluck('id')->all();
    }

    public function test_migration_backfills_new_started_at_from_created_at(): void
    {
        $migration = require database_path('migrations/2026_09_29_100000_add_new_started_at_to_products_table.php');
        $migration->down();

        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();
        $row = fn (string $createdAt) => \DB::table('products')->insertGetId([
            'supplier_id' => $supplier->id, 'category_id' => $category->id, 'name' => 'Old', 'price' => 1,
            'created_at' => $createdAt, 'updated_at' => $this->t0->toDateTimeString(),
        ]);

        $old = $row('2026-09-01 08:00:00');
        $recent = $row($this->t0->copy()->subHours(10)->toDateTimeString());

        $migration->up();

        $this->assertSame('2026-09-01 08:00:00', \DB::table('products')->where('id', $old)->value('new_started_at'));
        $this->assertFalse(Product::findOrFail($old)->is_new);
        $this->assertTrue(Product::findOrFail($recent)->is_new);
    }

    // ================================================================== FEATURED

    public function test_featured_boundaries_on_show_and_collection(): void
    {
        $from = $this->t0->copy()->addHour();
        $until = $this->t0->copy()->addHours(3);
        $product = $this->product(1, ['featured_from' => $from, 'featured_until' => $until]);

        $expectations = [
            [$from->copy()->subSecond(), false],
            [$from, true],
            [$from->copy()->addHour(), true],
            [$until, true],
            [$until->copy()->addSecond(), false],
        ];

        foreach ($expectations as [$at, $expected]) {
            $this->travelTo($at);
            $this->assertSame($expected, $this->getJson("/api/v1/public/products/{$product->id}")->assertOk()->json('data.is_featured'), $at->toDateTimeString());
            $this->assertSame($expected, $this->getJson('/api/v1/public/products')->assertOk()->json('data.0.is_featured'));
            $this->assertSame($expected ? [$product->id] : [], collect($this->getJson('/api/v1/public/products?featured=1')->json('data'))->pluck('id')->all());
        }

        $this->travelTo($from->copy()->addHour());
        $product->update(['featured_cancelled_at' => now()]);
        $this->assertFalse($this->getJson("/api/v1/public/products/{$product->id}")->json('data.is_featured'));
        $this->assertSame([], $this->getJson('/api/v1/public/products?featured=1')->json('data'));
    }

    public function test_featured_filter_ordering_and_serialization_agree(): void
    {
        $featured = $this->product(1, ['featured_from' => $this->t0->copy()->subDay(), 'featured_until' => $this->t0->copy()->addDay()]);
        $this->travelTo($this->t0->copy()->addMinute());
        $plain = $this->product(1);
        $expired = $this->product(1, ['featured_from' => $this->t0->copy()->subDays(3), 'featured_until' => $this->t0->copy()->subDays(2)]);

        // Public order is newest first (same created_at => id DESC); Featured does not lead.
        $rows = collect($this->getJson('/api/v1/public/products?limit=16')->assertOk()->json('data'));
        $this->assertSame([$expired->id, $plain->id, $featured->id], $rows->pluck('id')->all());
        $this->assertSame([$featured->id], $rows->where('is_featured', true)->pluck('id')->values()->all());

        $featuredOnly = collect($this->getJson('/api/v1/public/products?featured=1&limit=16')->json('data'));
        $this->assertSame([$featured->id], $featuredOnly->pluck('id')->all());
        $this->assertTrue($featuredOnly->every(fn ($row) => $row['is_featured'] === true));

        $notFeatured = collect($this->getJson('/api/v1/public/products?featured=0&limit=16')->json('data'));
        $this->assertEqualsCanonicalizing([$plain->id, $expired->id], $notFeatured->pluck('id')->all());
        $this->assertTrue($notFeatured->every(fn ($row) => $row['is_featured'] === false));
    }

    public function test_cursor_traversal_keeps_one_reference_time_across_a_featured_boundary(): void
    {
        // Featured until t0 + 30 min; three plain Products are newer.
        $featured = $this->product(1, ['featured_from' => $this->t0->copy()->subDay(), 'featured_until' => $this->t0->copy()->addMinutes(30)]);
        foreach (range(1, 3) as $i) {
            $this->travelTo($this->t0->copy()->addSeconds($i));
            $this->product(1);
        }
        $this->travelTo($this->t0->copy()->addSeconds(5));

        // Newest first: the (oldest) Featured Product is on the last page.
        $page1 = $this->getJson('/api/v1/public/products?limit=2')->assertOk();
        $reference = $page1->json('meta.featured_reference_time');
        $this->assertIsInt($reference);
        $this->assertNotContains($featured->id, collect($page1->json('data'))->pluck('id')->all());
        $cursor = $page1->json('meta.next_cursor');
        $this->assertNotNull($cursor);

        $featuredPage1 = $this->getJson('/api/v1/public/products?featured=1&limit=1')->assertOk();
        $featuredReference = $featuredPage1->json('meta.featured_reference_time');

        // Wall clock moves past featured_until; the traversal keeps its reference.
        $this->travelTo($this->t0->copy()->addHour());

        $page2 = $this->getJson("/api/v1/public/products?limit=2&cursor={$cursor}&featured_reference_time={$reference}")->assertOk();
        $this->assertSame($reference, $page2->json('meta.featured_reference_time'));
        $allIds = array_merge(collect($page1->json('data'))->pluck('id')->all(), collect($page2->json('data'))->pluck('id')->all());
        $this->assertCount(4, array_unique($allIds));
        $row = collect($page2->json('data'))->firstWhere('id', $featured->id);
        $this->assertTrue($row['is_featured'], 'is_featured is serialized at the traversal reference time.');

        // The Featured filter keeps its set across pages at the same reference.
        $this->assertSame([$featured->id], collect($featuredPage1->json('data'))->pluck('id')->all());
        $this->getJson("/api/v1/public/products?featured=1&featured_reference_time={$featuredReference}")
            ->assertOk()->assertJsonPath('data.*.id', [$featured->id]);

        // A continuation without the reference is rejected (no silent re-evaluation).
        $this->getJson("/api/v1/public/products?limit=2&cursor={$cursor}")->assertUnprocessable()->assertJsonValidationErrors(['featured_reference_time']);

        // A fresh traversal at the new wall time sees the expired schedule.
        $this->assertSame([], $this->getJson('/api/v1/public/products?featured=1')->assertOk()->json('data'));
        $this->assertFalse(collect($this->getJson('/api/v1/public/products?limit=4')->json('data'))->contains('is_featured', true));
    }

    public function test_reference_metadata_only_on_cursor_product_collections(): void
    {
        $product = $this->product(1, ['featured_from' => $this->t0->copy()->subDay(), 'featured_until' => $this->t0->copy()->addDay()]);
        $supplierId = $product->supplier_id;

        $cursorCollections = [
            fn () => $this->getJson('/api/v1/public/products'),
            fn () => $this->getJson("/api/v1/public/suppliers/{$supplierId}/products"),
            fn () => $this->getJson("/api/v1/public/products/{$product->id}/similar-products"),
            fn () => $this->getJson("/api/v1/public/products/{$product->id}/supplier-other-products"),
            fn () => $this->admin('GET', '/api/v1/admin/products'),
            fn () => $this->admin('GET', '/api/v1/admin/products/trashed'),
        ];

        foreach ($cursorCollections as $i => $get) {
            $this->assertIsInt($get()->assertOk()->json('meta.featured_reference_time'), "collection {$i}");
        }

        // paginate=0: one-shot, no traversal metadata.
        $this->assertArrayNotHasKey('featured_reference_time', $this->getJson('/api/v1/public/products?paginate=0')->assertOk()->json('meta'));
        $this->assertArrayNotHasKey('featured_reference_time', $this->admin('GET', '/api/v1/admin/products?paginate=0')->assertOk()->json('meta'));

        // Single Show: none.
        $this->assertArrayNotHasKey('meta', $this->getJson("/api/v1/public/products/{$product->id}")->assertOk()->json());

        // Supplier / Category collections using Products internally: none, even with previews.
        foreach ([
            '/api/v1/public/suppliers?includes[]=products',
            '/api/v1/public/categories?includes[]=products',
        ] as $uri) {
            $response = $this->getJson($uri)->assertOk();
            $this->assertArrayNotHasKey('featured_reference_time', $response->json('meta'), $uri);
        }

        $supplierShow = $this->getJson("/api/v1/public/suppliers/{$supplierId}?includes[]=products")->assertOk();
        $this->assertArrayNotHasKey('meta', $supplierShow->json());
        $this->assertTrue($supplierShow->json('data.products.0.is_featured'));
    }

    public function test_reference_metadata_on_disabled_category_collections(): void
    {
        $this->skipDisabledEndpoint();

        $product = $this->product(1, ['featured_from' => $this->t0->copy()->subDay(), 'featured_until' => $this->t0->copy()->addDay()]);
        $categoryId = $product->category_id;

        // Category -> Products is a cursor Product collection: metadata returned.
        $this->assertIsInt($this->getJson("/api/v1/public/categories/{$categoryId}/products")->assertOk()->json('meta.featured_reference_time'));

        // Category -> Suppliers uses Products internally: no metadata.
        $response = $this->getJson("/api/v1/public/categories/{$categoryId}/suppliers?includes[]=products")->assertOk();
        $this->assertArrayNotHasKey('featured_reference_time', $response->json('meta'));
    }

    public function test_featured_schedule_validation(): void
    {
        $product = $this->product(1);
        $uri = "/api/v1/admin/products/{$product->id}";

        $this->admin('PATCH', $uri, ['featured_from' => '2026-10-06T00:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors(['featured']);
        $this->admin('PATCH', $uri, ['featured_from' => '2026-10-08T00:00:00Z', 'featured_until' => '2026-10-07T00:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors(['featured_until']);
        $this->admin('PATCH', $uri, ['featured_from' => 'not-a-date', 'featured_until' => '2026-10-07T00:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors(['featured_from']);

        // Equal boundaries are allowed (inclusive schedule).
        $this->admin('PATCH', $uri, ['featured_from' => '2026-10-05T10:00:00Z', 'featured_until' => '2026-10-05T10:00:00Z'])->assertOk()->assertJsonPath('data.is_featured', true);

        // Removing the schedule entirely.
        $this->admin('PATCH', $uri, ['featured_from' => null, 'featured_until' => null])->assertOk()->assertJsonPath('data.is_featured', false);
        $this->assertNull($product->fresh()->featured_from);

        // Store: pairing and chronology.
        $store = fn (array $extra) => $this->admin('POST', '/api/v1/admin/products', array_merge([
            'name' => 'S', 'price' => 1,
            'supplier_id' => Supplier::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'images' => [['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => 1]],
        ], $extra));

        $store(['featured_from' => '2026-10-06T00:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors(['featured_until']);
        $store(['featured_from' => '2026-10-08T00:00:00Z', 'featured_until' => '2026-10-07T00:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors(['featured_until']);
        $store(['featured_from' => '2026-10-05T09:00:00Z', 'featured_until' => '2026-10-06T00:00:00Z'])->assertCreated()->assertJsonPath('data.is_featured', true);
    }

    public function test_cancel_featured_contract_is_preserved(): void
    {
        $product = $this->product(1, ['featured_from' => $this->t0->copy()->subDay(), 'featured_until' => $this->t0->copy()->addDay()]);
        $uri = "/api/v1/admin/products/{$product->id}/cancel-featured";

        $this->admin('POST', $uri)->assertOk()->assertJsonPath('message', 'تم إلغاء تمييز المنتج بنجاح.')->assertJsonPath('data.is_featured', false);
        $this->admin('POST', $uri)->assertOk()->assertJsonPath('message', 'المنتج ملغى تمييزه مسبقاً.');

        $plain = $this->product(1);
        $this->admin('POST', "/api/v1/admin/products/{$plain->id}/cancel-featured")->assertUnprocessable()->assertJsonValidationErrors(['featured']);

        $this->assertNewStartedAt($this->t0, $product);
    }

    // ================================================================== Offset-aware datetimes

    private function rawSchedule(Product|int $product): array
    {
        $row = \DB::table('products')->where('id', $product instanceof Product ? $product->id : $product)->first(['featured_from', 'featured_until']);

        return [$row->featured_from, $row->featured_until];
    }

    private function storeProduct(array $schedule): TestResponse
    {
        return $this->admin('POST', '/api/v1/admin/products', array_merge([
            'name' => 'S', 'price' => 1,
            'supplier_id' => Supplier::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'images' => [['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => 1]],
        ], $schedule));
    }

    public function test_offset_aware_input_is_persisted_as_the_same_utc_instant_on_update_and_store(): void
    {
        $offset = $this->product(1);
        $zulu = $this->product(1);

        $this->admin('PATCH', "/api/v1/admin/products/{$offset->id}", ['featured_from' => '2026-10-01T10:00:00+03:00', 'featured_until' => '2026-10-01T12:00:00+03:00'])->assertOk();
        $this->admin('PATCH', "/api/v1/admin/products/{$zulu->id}", ['featured_from' => '2026-10-01T07:00:00Z', 'featured_until' => '2026-10-01T09:00:00Z'])->assertOk();

        $this->assertSame(['2026-10-01 07:00:00', '2026-10-01 09:00:00'], $this->rawSchedule($offset));
        $this->assertSame($this->rawSchedule($offset), $this->rawSchedule($zulu));

        // Store uses the same normalization.
        $stored = $this->storeProduct(['featured_from' => '2026-10-01T10:00:00+03:00', 'featured_until' => '2026-10-01T12:00:00+03:00'])->assertCreated();
        $this->assertSame(['2026-10-01 07:00:00', '2026-10-01 09:00:00'], $this->rawSchedule($stored->json('data.id')));

        // Serialized as the stored UTC instant (existing ISO-8601 Z format).
        $this->admin('GET', "/api/v1/admin/products/{$offset->id}")->assertOk()
            ->assertJsonPath('data.featured_from', '2026-10-01T07:00:00.000000Z')
            ->assertJsonPath('data.featured_until', '2026-10-01T09:00:00.000000Z');
        $stored->assertJsonPath('data.featured_from', '2026-10-01T07:00:00.000000Z');
    }

    public function test_offset_aware_featured_boundaries_evaluate_on_the_real_instant(): void
    {
        $product = $this->product(1);
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", ['featured_from' => '2026-10-01T10:00:00+03:00', 'featured_until' => '2026-10-01T07:30:00Z'])->assertOk();

        $expectations = [
            ['2026-10-01 06:59:59', false],
            ['2026-10-01 07:00:00', true],
            ['2026-10-01 07:30:00', true],
            ['2026-10-01 07:30:01', false],
            // 10:00 wall text of the +03:00 input is NOT the start: already expired by then.
            ['2026-10-01 10:00:00', false],
        ];

        foreach ($expectations as [$at, $expected]) {
            $this->travelTo(Carbon::parse($at, 'UTC'));
            $this->assertSame($expected, $this->getJson("/api/v1/public/products/{$product->id}")->assertOk()->json('data.is_featured'), $at);
            $this->assertSame($expected ? [$product->id] : [], collect($this->getJson('/api/v1/public/products?featured=1')->json('data'))->pluck('id')->all(), $at);
        }
    }

    public function test_chronological_validation_compares_instants_not_wall_clock_text(): void
    {
        $product = $this->product(1);
        $uri = "/api/v1/admin/products/{$product->id}";

        // 10:00+03:00 = 07:00Z <= 07:30Z: valid although "10:00" > "07:30" as text.
        $this->admin('PATCH', $uri, ['featured_from' => '2026-10-01T10:00:00+03:00', 'featured_until' => '2026-10-01T07:30:00Z'])->assertOk();
        $this->storeProduct(['featured_from' => '2026-10-01T10:00:00+03:00', 'featured_until' => '2026-10-01T07:30:00Z'])->assertCreated();

        // 09:00Z > 10:00+03:00 (= 07:00Z): invalid although "09:00" < "10:00" as text.
        $this->admin('PATCH', $uri, ['featured_from' => '2026-10-01T09:00:00Z', 'featured_until' => '2026-10-01T10:00:00+03:00'])->assertUnprocessable()->assertJsonValidationErrors(['featured_until']);
        $this->storeProduct(['featured_from' => '2026-10-01T09:00:00Z', 'featured_until' => '2026-10-01T10:00:00+03:00'])->assertUnprocessable()->assertJsonValidationErrors(['featured_until']);

        // Partial update compared against the persisted instant (07:00Z start).
        $this->admin('PATCH', $uri, ['featured_until' => '2026-10-01T09:59:59+03:00'])->assertUnprocessable()->assertJsonValidationErrors(['featured_until']);
        $this->admin('PATCH', $uri, ['featured_until' => '2026-10-01T10:00:00+03:00'])->assertOk();
        $this->assertSame(['2026-10-01 07:00:00', '2026-10-01 07:00:00'], $this->rawSchedule($product));
    }

    /**
     * D1: featured_from / featured_until must carry an explicit time zone (Z or offset).
     * Time-zone-naive and date-only values are ambiguous and rejected with 422 on Store and
     * Update; nothing is persisted. Explicit UTC is stored and returned unchanged (Z).
     */
    public function test_timezone_naive_and_date_only_values_are_rejected(): void
    {
        $product = $this->product(1, ['featured_from' => '2026-10-04T00:00:00Z', 'featured_until' => '2026-10-20T00:00:00Z']);
        $uri = "/api/v1/admin/products/{$product->id}";
        $before = $this->rawSchedule($product);

        $invalid = [
            'naive with space' => '2026-10-06 00:00:00',
            'naive ISO' => '2026-10-06T00:00:00',
            'naive ISO without seconds' => '2026-10-06T00:00',
            'date only' => '2026-10-06',
            'lowercase z' => '2026-10-06T00:00:00z',
            'offset hours only' => '2026-10-06T00:00:00+03',
            'impossible date' => '2026-02-30T00:00:00Z',
            'impossible hour' => '2026-10-06T24:00:00Z',
            'impossible offset' => '2026-10-06T00:00:00+24:00',
            'seven fractional digits' => '2026-10-06T00:00:00.1234567Z',
            'not a date' => 'tomorrow',
            'unix timestamp' => '1792123200',
        ];

        foreach ($invalid as $label => $value) {
            $this->admin('PATCH', $uri, ['featured_from' => $value, 'featured_until' => '2026-10-10T00:00:00Z'])
                ->assertUnprocessable()->assertJsonValidationErrors(['featured_from']);
            $this->admin('PATCH', $uri, ['featured_from' => '2026-10-06T00:00:00Z', 'featured_until' => $value])
                ->assertUnprocessable()->assertJsonValidationErrors(['featured_until']);
            $this->storeProduct(['featured_from' => $value, 'featured_until' => '2026-10-10T00:00:00Z'])
                ->assertUnprocessable()->assertJsonValidationErrors(['featured_from']);
        }

        $this->assertSame($before, $this->rawSchedule($product), 'A rejected value changes nothing.');
        $this->assertSame(1, Product::count());

        // The exact error text names the expected format.
        $this->admin('PATCH', $uri, ['featured_from' => '2026-10-06 00:00:00', 'featured_until' => '2026-10-10T00:00:00Z'])
            ->assertJsonPath('errors.featured_from.0', 'يجب أن يكون تاريخ بداية التمييز تاريخًا ووقتًا بصيغة ISO 8601 مع المنطقة الزمنية، مثل 2026-10-16T07:00:00Z أو 2026-10-16T10:00:00+03:00.');

        // Explicit UTC (and null to remove) keep working; output is ISO 8601 UTC with Z.
        $this->admin('PATCH', $uri, ['featured_from' => '2026-10-06T00:00:00Z', 'featured_until' => '2026-10-10T23:59:59Z'])->assertOk()
            ->assertJsonPath('data.featured_from', '2026-10-06T00:00:00.000000Z')
            ->assertJsonPath('data.featured_until', '2026-10-10T23:59:59.000000Z');
        $this->assertSame(['2026-10-06 00:00:00', '2026-10-10 23:59:59'], $this->rawSchedule($product));
        $this->admin('PATCH', $uri, ['featured_from' => null, 'featured_until' => null])->assertOk()->assertJsonPath('data.featured_from', null);

        $this->travelTo(Carbon::parse('2026-10-06 00:00:00', 'UTC'));
        $this->admin('PATCH', $uri, ['featured_from' => '2026-10-06T03:00:00+03:00', 'featured_until' => '2026-10-07T00:00:00Z'])->assertOk();
        $this->assertTrue($this->getJson("/api/v1/public/products/{$product->id}")->json('data.is_featured'));
    }

    // ================================================================== Reactivation after cancel

    public function test_reactivating_a_cancelled_schedule_while_new_restarts_new(): void
    {
        $schedule = ['featured_from' => '2026-10-05T00:00:00Z', 'featured_until' => '2026-10-10T00:00:00Z'];
        $product = $this->product(1, $schedule);

        $this->travelTo($this->t0->copy()->addHours(1));
        $this->admin('POST', "/api/v1/admin/products/{$product->id}/cancel-featured")->assertOk()->assertJsonPath('data.is_featured', false);
        $this->assertNotNull($product->fresh()->featured_cancelled_at);
        $this->assertNewStartedAt($this->t0, $product); // cancel-featured is not qualifying

        // Same from/until, explicitly submitted: cancelled -> active is an actual state change.
        $reactivatedAt = $this->t0->copy()->addHours(5);
        $this->travelTo($reactivatedAt);
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", $schedule)->assertOk()->assertJsonPath('data.is_featured', true);

        $this->assertNull($product->fresh()->featured_cancelled_at);
        $this->assertNewStartedAt($reactivatedAt, $product);
    }

    public function test_reactivating_after_new_expired_does_not_revive_new(): void
    {
        $schedule = ['featured_from' => '2026-10-05T00:00:00Z', 'featured_until' => '2026-10-20T00:00:00Z'];
        $product = $this->product(1, $schedule);

        $this->travelTo($this->t0->copy()->addHours(100));
        $this->admin('POST', "/api/v1/admin/products/{$product->id}/cancel-featured")->assertOk();
        $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", $schedule)->assertOk()
            ->assertJsonPath('data.is_featured', true)
            ->assertJsonPath('data.is_new', false);

        $this->assertNull($product->fresh()->featured_cancelled_at);
        $this->assertNewStartedAt($this->t0, $product);
    }

    public function test_identical_schedule_on_an_active_product_is_a_no_op_in_any_equivalent_notation(): void
    {
        $product = $this->product(1, ['featured_from' => '2026-10-05T07:00:00Z', 'featured_until' => '2026-10-10T07:00:00Z']);
        $this->travelTo($this->t0->copy()->addHours(2));

        foreach ([
            ['featured_from' => '2026-10-05T07:00:00Z', 'featured_until' => '2026-10-10T07:00:00Z'],
            ['featured_from' => '2026-10-05T07:00:00.000Z', 'featured_until' => '2026-10-10T07:00:00.000Z'],
            ['featured_from' => '2026-10-05T10:00:00+03:00', 'featured_until' => '2026-10-10T10:00:00+03:00'],
            ['featured_from' => '2026-10-05T09:00:00+0200', 'featured_until' => '2026-10-10T09:00:00+0200'],
        ] as $sameInstants) {
            $this->admin('PATCH', "/api/v1/admin/products/{$product->id}", $sameInstants)->assertOk()->assertJsonPath('data.is_featured', true);
            $this->assertNewStartedAt($this->t0, $product);
        }

        $this->assertSame(['2026-10-05 07:00:00', '2026-10-10 07:00:00'], $this->rawSchedule($product));
    }
}
