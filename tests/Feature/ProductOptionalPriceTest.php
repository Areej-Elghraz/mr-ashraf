<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Optional Product price: NULL (and the legacy 0) mean "no announced price". The `price` key is
 * omitted from every Product response, `price_ranges` never matches it, stored values are never
 * rewritten, and every Product collection reports `meta.filterable_count` (announced prices of
 * the same filtered set) next to the unchanged `meta.total_count`.
 */
class ProductOptionalPriceTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    private Supplier $supplier;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
        $this->supplier = Supplier::factory()->create(['is_visible' => true]);
        $this->category = Category::factory()->create(['image' => 'categories/p.jpg', 'is_visible' => true]);
    }

    private function store(array $overrides = []): TestResponse
    {
        return $this->withHeaders($this->headers)->post('/api/v1/admin/products', array_merge([
            'name' => 'دولاب',
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->category->id,
            'images' => [['file' => UploadedFile::fake()->image('p.jpg'), 'is_primary' => '1']],
        ], $overrides));
    }

    private function patchProduct(Product $product, array $data, bool $multipart = false): TestResponse
    {
        $request = $this->withHeaders($this->headers);

        return $multipart
            ? $request->post("/api/v1/admin/products/{$product->id}", ['_method' => 'PATCH', ...$data])
            : $request->patchJson("/api/v1/admin/products/{$product->id}", $data);
    }

    /** A stored Product row with an exact price (bypasses the write path, like legacy data). */
    private function product(?string $price, array $attributes = []): Product
    {
        $product = Product::factory()->create($attributes + ['supplier_id' => $this->supplier->id, 'category_id' => $this->category->id, 'is_visible' => true]);
        DB::table('products')->where('id', $product->id)->update(['price' => $price]);

        return $product->fresh();
    }

    private function storedPrice(int|Product $product): ?string
    {
        $value = DB::table('products')->where('id', $product instanceof Product ? $product->id : $product)->value('price');

        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }

    /**
     * Admin item: `price` ALWAYS present with the stored value (null, 0 or the price).
     * Public item: `price` omitted unless the price is announced (> 0), then equal to it.
     */
    private function assertAdminPrice(?array $item, ?float $stored, string $where = ''): void
    {
        $this->assertNotNull($item, $where);
        $this->assertArrayHasKey('price', $item, "admin always returns price {$where}");
        $stored === null ? $this->assertNull($item['price'], $where) : $this->assertSame($stored, (float) $item['price'], $where);
        if ($stored !== null) {
            $this->assertIsNumeric($item['price'], $where);
        }
    }

    private function assertPublicPrice(?array $item, ?float $stored, string $where = ''): void
    {
        $this->assertNotNull($item, $where);
        if ($stored === null || $stored <= 0) {
            $this->assertArrayNotHasKey('price', $item, "public omits an unannounced price {$where}");
        } else {
            $this->assertEquals($stored, $item['price'], $where);
        }
    }

    /** Admin show + Admin list (raw value) and Public show + Public list (omitted unless > 0). */
    private function assertPriceEverywhere(int $id, ?float $stored): void
    {
        $admin = $this->withHeaders($this->headers);
        $this->assertAdminPrice($admin->getJson("/api/v1/admin/products/{$id}")->assertOk()->json('data'), $stored, 'admin show');
        $this->assertAdminPrice(collect($admin->getJson('/api/v1/admin/products?paginate=0&limit=16')->assertOk()->json('data'))->firstWhere('id', $id), $stored, 'admin list');
        $this->assertPublicPrice($this->getJson("/api/v1/public/products/{$id}")->assertOk()->json('data'), $stored, 'public show');
        $this->assertPublicPrice(collect($this->getJson('/api/v1/public/products?paginate=0&limit=16')->assertOk()->json('data'))->firstWhere('id', $id), $stored, 'public list');
    }

    // ------------------------------------------------------------------ Create

    public static function noPricePayloads(): array
    {
        return [
            'price omitted' => [[]],
            'price null' => [['price' => null]],
            'price empty (multipart null)' => [['price' => '']],
        ];
    }

    #[DataProvider('noPricePayloads')]
    public function test_create_without_a_price_stores_null_admin_gets_null_public_omits_it(array $payload): void
    {
        $response = $this->store($payload)->assertCreated();
        $this->assertAdminPrice($response->json('data'), null, 'admin create response');

        $id = $response->json('data.id');
        $this->assertNull($this->storedPrice($id));
        $this->assertPriceEverywhere($id, null);
    }

    public function test_create_with_a_price_stores_and_returns_it(): void
    {
        $id = $this->store(['price' => '18500.50'])->assertCreated()->assertJsonPath('data.price', 18500.5)->json('data.id');

        $this->assertSame('18500.50', $this->storedPrice($id));
        $this->assertPriceEverywhere($id, 18500.5);
    }

    public function test_zero_stays_a_valid_input_admin_gets_zero_public_omits_it(): void
    {
        $response = $this->store(['price' => '0'])->assertCreated();
        $this->assertAdminPrice($response->json('data'), 0.0, 'admin create response');
        $this->assertSame(0, $response->json('data.price'), 'JSON 0, not null and not omitted');

        $id = $response->json('data.id');
        $this->assertSame('0.00', $this->storedPrice($id), 'a 0 is stored as sent, never converted to NULL');
        $this->assertPriceEverywhere($id, 0.0);
    }

    public function test_existing_price_validation_is_unchanged(): void
    {
        $this->store(['price' => '-1'])->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->store(['price' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->store(['price' => '100000000'])->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->assertSame(0, Product::count());
    }

    // ------------------------------------------------------------------ Update

    public function test_update_without_price_keeps_the_stored_price(): void
    {
        $priced = $this->product('2500.00');
        $unpriced = $this->product(null);
        $zero = $this->product('0.00');

        foreach ([$priced, $unpriced, $zero] as $product) {
            $this->patchProduct($product, ['name' => 'اسم جديد'])->assertOk();
        }

        $this->assertSame('2500.00', $this->storedPrice($priced));
        $this->assertNull($this->storedPrice($unpriced));
        $this->assertSame('0.00', $this->storedPrice($zero), 'a legacy 0 is never rewritten');
        $this->assertPriceEverywhere($priced->id, 2500.0);
        $this->assertPriceEverywhere($unpriced->id, null);
        $this->assertPriceEverywhere($zero->id, 0.0);
    }

    public function test_update_adds_a_price_to_a_product_without_one(): void
    {
        foreach ([null, '0.00'] as $initial) {
            $product = $this->product($initial);

            $this->patchProduct($product, ['price' => 9500])->assertOk()->assertJsonPath('data.price', 9500);
            $this->assertSame('9500.00', $this->storedPrice($product));
            $this->assertPriceEverywhere($product->id, 9500.0);
        }
    }

    public static function clearPayloads(): array
    {
        return [
            'json null' => [['price' => null], false],
            'multipart empty' => [['price' => ''], true],
        ];
    }

    #[DataProvider('clearPayloads')]
    public function test_update_clears_the_price_with_null_or_an_empty_value(array $payload, bool $multipart): void
    {
        $product = $this->product('4200.00');

        $response = $this->patchProduct($product, $payload, $multipart)->assertOk();
        $this->assertAdminPrice($response->json('data'), null, 'admin update response');
        $this->assertNull($this->storedPrice($product));
        $this->assertPriceEverywhere($product->id, null);
    }

    public function test_update_price_validation_is_unchanged(): void
    {
        $product = $this->product('100.00');

        $this->patchProduct($product, ['price' => -5])->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->patchProduct($product, ['price' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->assertSame('100.00', $this->storedPrice($product));
    }

    // ------------------------------------------------------------------ Responses

    public function test_public_responses_omit_an_unannounced_price_admin_responses_return_the_stored_value(): void
    {
        $priced = $this->product('1500.00', ['created_at' => now()->subMinutes(3)]);
        $null = $this->product(null, ['created_at' => now()->subMinutes(2)]);
        $zero = $this->product('0.00', ['created_at' => now()->subMinutes(1)]);
        $stored = [$priced->id => 1500.0, $null->id => null, $zero->id => 0.0];

        $check = function (array $items, bool $isAdmin, string $where) use ($stored): void {
            $this->assertNotEmpty($items, $where);
            foreach ($items as $item) {
                $isAdmin
                    ? $this->assertAdminPrice($item, $stored[$item['id']], "{$where} #{$item['id']}")
                    : $this->assertPublicPrice($item, $stored[$item['id']], "{$where} #{$item['id']}");
            }
        };

        $admin = $this->withHeaders($this->headers);
        $check($this->getJson('/api/v1/public/products?limit=16')->assertOk()->json('data'), false, 'public index');
        $check($this->getJson('/api/v1/public/products?paginate=0')->assertOk()->json('data'), false, 'public paginate=0');
        $check($this->getJson("/api/v1/public/suppliers/{$this->supplier->id}/products")->assertOk()->json('data'), false, 'supplier products');
        $check($this->getJson("/api/v1/public/products/{$priced->id}/similar-products")->assertOk()->json('data'), false, 'similar');
        $check($this->getJson("/api/v1/public/suppliers/{$this->supplier->id}?includes[]=products")->assertOk()->json('data.products'), false, 'public supplier preview');
        $check($this->getJson("/api/v1/public/categories/{$this->category->id}?includes[]=products")->assertOk()->json('data.products'), false, 'public category preview');
        $check($admin->getJson('/api/v1/admin/products?limit=16')->assertOk()->json('data'), true, 'admin index');
        $check($admin->getJson('/api/v1/admin/products?paginate=0')->assertOk()->json('data'), true, 'admin paginate=0');
        $check($admin->getJson("/api/v1/admin/suppliers/{$this->supplier->id}?includes[]=products")->assertOk()->json('data.products'), true, 'admin supplier preview');
        $check($admin->getJson("/api/v1/admin/categories/{$this->category->id}?includes[]=products")->assertOk()->json('data.products'), true, 'admin category preview');

        // Admin write responses (hide / show) return the stored value too.
        $this->assertAdminPrice($admin->postJson("/api/v1/admin/products/{$zero->id}/hide")->assertOk()->json('data'), 0.0, 'hide response');
        $this->assertAdminPrice($admin->postJson("/api/v1/admin/products/{$null->id}/hide")->assertOk()->json('data'), null, 'hide response');

        foreach ([$priced, $null, $zero] as $product) {
            $admin->deleteJson("/api/v1/admin/products/{$product->id}", ['confirm' => true])->assertOk();
        }
        $check($admin->getJson('/api/v1/admin/products/trashed?limit=16')->assertOk()->json('data'), true, 'admin trash');
    }

    public function test_admin_json_carries_null_and_zero_literally(): void
    {
        $null = $this->product(null);
        $zero = $this->product('0.00');
        $priced = $this->product('18500.50');

        $content = $this->withHeaders($this->headers)->getJson("/api/v1/admin/products/{$null->id}")->assertOk()->getContent();
        $this->assertStringContainsString('"price":null', $content);
        $content = $this->withHeaders($this->headers)->getJson("/api/v1/admin/products/{$zero->id}")->assertOk()->getContent();
        $this->assertStringContainsString('"price":0,', $content);
        $content = $this->withHeaders($this->headers)->getJson("/api/v1/admin/products/{$priced->id}")->assertOk()->getContent();
        $this->assertStringContainsString('"price":18500.5,', $content);
    }

    public function test_a_null_or_zero_price_never_appears_as_null_or_zero_in_any_json(): void
    {
        $this->product(null);
        $this->product('0.00');

        foreach (['/api/v1/public/products?limit=16', '/api/v1/public/products?paginate=0'] as $url) {
            $content = $this->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('"price"', $content);
        }
    }

    // ------------------------------------------------------------------ Price filter

    public function test_price_ranges_never_match_a_null_or_zero_price(): void
    {
        $cheap = $this->product('500.00');
        $expensive = $this->product('20000.00');
        $this->product(null);
        $this->product('0.00');

        $ids = fn (string $query) => collect($this->getJson('/api/v1/public/products?paginate=0&'.$query)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$cheap->id, $expensive->id], $ids('price_ranges[0][min]=0'));
        $this->assertSame([$cheap->id], $ids('price_ranges[0][max]=1000'));
        $this->assertSame([$cheap->id], $ids('price_ranges[0][min]=0&price_ranges[0][max]=600'));
        $this->assertSame([$expensive->id], $ids('price_ranges[0][min]=10000'));
        $this->assertSame([$cheap->id, $expensive->id], $ids('price_ranges[0][max]=600&price_ranges[1][min]=10000'));
        $this->assertCount(4, $ids('limit=16'), 'no price filter => every product, priced or not');
    }

    // ------------------------------------------------------------------ total_count / filterable_count

    /** 3 priced + 2 NULL + 1 zero for the Supplier, plus 1 priced product of another Supplier. */
    private function mixedCatalog(): array
    {
        $other = Supplier::factory()->create(['is_visible' => true]);
        $rows = [
            ['1000.00', 'كنبة مودرن'], ['2500.00', 'كنبة كلاسيك'], ['9000.00', 'سفرة'],
            [null, 'كنبة بدون سعر'], [null, 'دولاب'], ['0.00', 'كنبة صفر'],
        ];
        $products = [];
        foreach ($rows as $i => [$price, $name]) {
            $products[] = $this->product($price, ['name' => $name, 'created_at' => now()->subMinutes(10 - $i)]);
        }
        $products[] = $this->product('700.00', ['name' => 'مكتب', 'supplier_id' => $other->id]);

        return $products;
    }

    private function counts(TestResponse $response): array
    {
        $response->assertOk();

        return [$response->json('meta.total_count'), $response->json('meta.filterable_count')];
    }

    public function test_counts_cover_the_whole_filtered_set_not_the_page(): void
    {
        $this->mixedCatalog();

        foreach (['limit=1', 'limit=3', 'limit=16', 'paginate=0&limit=2', 'paginate=0'] as $query) {
            $response = $this->getJson('/api/v1/public/products?'.$query);
            $this->assertSame([7, 4], $this->counts($response), $query);
            $this->assertSame(count($response->json('data')), $response->json('meta.count'));
        }
    }

    public function test_meta_keeps_its_shape_and_adds_filterable_count_after_total_count(): void
    {
        $this->mixedCatalog();

        $cursor = $this->getJson('/api/v1/public/products?limit=2')->assertOk();
        $this->assertSame(['path', 'per_page', 'next_cursor', 'prev_cursor', 'featured_reference_time', 'total_count', 'filterable_count', 'count'], array_keys($cursor->json('meta')));
        $this->assertSame(['first', 'last', 'prev', 'next'], array_keys($cursor->json('links')));

        $flat = $this->getJson('/api/v1/public/products?paginate=0&limit=16')->assertOk();
        $this->assertSame(['total_count' => 7, 'filterable_count' => 4, 'count' => 7], $flat->json('meta'));
    }

    public function test_counts_stay_constant_through_a_cursor_traversal(): void
    {
        $products = $this->mixedCatalog();

        $seen = [];
        $url = '/api/v1/public/products?limit=2';
        while ($url !== null) {
            $response = $this->getJson($url);
            $this->assertSame([7, 4], $this->counts($response));
            $seen = [...$seen, ...array_column($response->json('data'), 'id')];
            $url = $response->json('links.next');
        }

        $this->assertEqualsCanonicalizing(array_map(fn ($p) => $p->id, $products), $seen);
        $this->assertSame(count($seen), count(array_unique($seen)), 'no product repeated');
    }

    public function test_counts_follow_search_and_filters(): void
    {
        [$sofa1, $sofa2, , $sofaNull] = $this->mixedCatalog();
        Product::whereKey([$sofa1->id, $sofaNull->id])->update(['new_started_at' => now()->subDays(10)]);

        $this->assertSame([4, 2], $this->counts($this->getJson('/api/v1/public/products?search=كنبة')));
        $this->assertSame([6, 3], $this->counts($this->getJson("/api/v1/public/products?supplier_ids[]={$this->supplier->id}")));
        $this->assertSame([7, 4], $this->counts($this->getJson("/api/v1/public/products?category_ids[]={$this->category->id}")));
        $this->assertSame([5, 3], $this->counts($this->getJson('/api/v1/public/products?new=1')), 'new=1 excludes the two aged products');
        $this->assertSame([0, 0], $this->counts($this->getJson('/api/v1/public/products?featured=1')));

        Product::whereKey($sofa2->id)->update(['featured_from' => now()->subDay(), 'featured_until' => now()->addDay()]);
        $this->assertSame([1, 1], $this->counts($this->getJson('/api/v1/public/products?featured=1')));
    }

    public function test_with_a_price_filter_both_counts_describe_the_filtered_result(): void
    {
        $this->mixedCatalog();

        // The price filter only ever returns announced prices, so both counts are equal.
        $this->assertSame([4, 4], $this->counts($this->getJson('/api/v1/public/products?price_ranges[0][min]=0')));
        $this->assertSame([2, 2], $this->counts($this->getJson('/api/v1/public/products?price_ranges[0][max]=1000')));
        $this->assertSame([1, 1], $this->counts($this->getJson('/api/v1/public/products?search=كنبة&price_ranges[0][min]=2000')));
        $this->assertSame([0, 0], $this->counts($this->getJson('/api/v1/public/products?price_ranges[0][min]=50000')));
    }

    public function test_every_product_collection_endpoint_reports_both_counts(): void
    {
        [$p1000, , , $pNull, , $pZero] = $this->mixedCatalog();
        $otherCategory = Category::factory()->create(['image' => 'categories/o.jpg', 'is_visible' => true]);
        $this->product('300.00', ['category_id' => $otherCategory->id]);
        $this->product(null, ['category_id' => $otherCategory->id]);

        $admin = $this->withHeaders($this->headers);

        $this->assertSame([9, 5], $this->counts($this->getJson('/api/v1/public/products?limit=1')));
        $this->assertSame([8, 4], $this->counts($this->getJson("/api/v1/public/suppliers/{$this->supplier->id}/products?limit=1")));
        $this->assertSame([6, 3], $this->counts($this->getJson("/api/v1/public/products/{$p1000->id}/similar-products?limit=1")), 'same category, itself excluded');
        $this->assertSame([2, 1], $this->counts($this->getJson("/api/v1/public/products/{$p1000->id}/supplier-other-products?limit=1")));
        $this->assertSame([9, 5], $this->counts($admin->getJson('/api/v1/admin/products?limit=1')));

        foreach ([$p1000, $pNull, $pZero] as $product) {
            $admin->deleteJson("/api/v1/admin/products/{$product->id}", ['confirm' => true])->assertOk();
        }
        $trashed = $admin->getJson('/api/v1/admin/products/trashed?limit=1');
        $this->assertSame([3, 1], $this->counts($trashed));
        $this->assertSame(3, $trashed->json('meta.total_trashed'));
        $this->assertSame([6, 4], $this->counts($admin->getJson('/api/v1/admin/products?limit=1')));
        $this->assertSame([6, 4], $this->counts($this->getJson('/api/v1/public/products?paginate=0')));
    }

    public function test_admin_counts_include_hidden_products_like_total_count(): void
    {
        $this->mixedCatalog();
        $hidden = $this->product('100.00');
        $this->withHeaders($this->headers)->postJson("/api/v1/admin/products/{$hidden->id}/hide")->assertOk();

        $this->assertSame([8, 5], $this->counts($this->withHeaders($this->headers)->getJson('/api/v1/admin/products?limit=2')));
        $this->assertSame([7, 4], $this->counts($this->getJson('/api/v1/public/products?limit=2')));
    }

    public function test_the_counts_add_exactly_one_aggregate_query(): void
    {
        $this->mixedCatalog();

        DB::enableQueryLog();
        $this->getJson('/api/v1/public/products?limit=2')->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $counts = array_values(array_filter($queries, fn ($q) => str_contains(strtolower($q), 'count(distinct')));
        $this->assertCount(2, $counts, 'total_count + filterable_count, one aggregate each');
        $this->assertStringContainsString('price', $counts[1]);
    }

    public function test_validation_limits_report_the_optional_price(): void
    {
        $this->withHeaders($this->headers)->getJson('/api/v1/admin/validation-limits')->assertOk()
            ->assertJsonPath('data.product.price_required', false)
            ->assertJsonPath('data.product.price_min', 0);
    }
}
