<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Public read API protection: the per-IP `public-api` budget (catalog, auth and admin routes
 * are outside it), the index `search` length and filter-array bounds, the single-query
 * Supplier `category_ids` existence check, and the reset-password throttle.
 */
class PublicApiLimitsTest extends TestCase
{
    use RefreshDatabase;

    private const RETRY_MESSAGE = 'تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.';

    private function assertThrottled(TestResponse $response): void
    {
        $response->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', self::RETRY_MESSAGE);

        $retryAfter = $response->json('errors.retry_after_seconds');
        $this->assertIsInt($retryAfter);
        $this->assertGreaterThan(0, $retryAfter);
    }

    private function adminHeaders(): array
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    /** @return array<int, int> */
    private function ids(int $count, int $from = 1): array
    {
        return range($from, $from + $count - 1);
    }

    // ------------------------------------------------------------------- public-api limiter

    public function test_the_default_budget_is_120_per_minute(): void
    {
        $this->assertSame(120, config('mr_ashraf.public_api.rate_limit_per_minute'));

        foreach (range(1, 120) as $i) {
            $this->getJson('/api/v1/public/platform/faqs')->assertOk();
        }
        $this->assertThrottled($this->getJson('/api/v1/public/platform/faqs'));
    }

    public function test_public_read_routes_share_one_budget_per_client_ip(): void
    {
        config(['mr_ashraf.public_api.rate_limit_per_minute' => 3]);
        $supplier = Supplier::factory()->create();

        $this->getJson('/api/v1/public/products')->assertOk();
        $this->getJson('/api/v1/public/categories')->assertOk();
        $this->getJson("/api/v1/public/suppliers/{$supplier->id}")->assertOk();
        $this->assertThrottled($this->getJson('/api/v1/public/notifications'));
        $this->assertThrottled($this->getJson('/api/v1/public/platform/hero'));

        // A forwarded-for header does not change the client IP (no trusted proxies).
        $this->assertThrottled($this->withHeaders(['X-Forwarded-For' => '203.0.113.9'])->getJson('/api/v1/public/products'));

        // Another client IP has its own budget.
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->getJson('/api/v1/public/products')->assertOk();
    }

    public function test_a_throttled_request_is_refused_before_route_model_binding(): void
    {
        config(['mr_ashraf.public_api.rate_limit_per_minute' => 1]);
        $this->getJson('/api/v1/public/products')->assertOk();

        // A missing Supplier would be 404 after binding; the budget answers first.
        $this->assertThrottled($this->getJson('/api/v1/public/suppliers/999999'));
    }

    public function test_catalog_auth_and_admin_routes_neither_use_nor_consume_the_public_budget(): void
    {
        config(['mr_ashraf.public_api.rate_limit_per_minute' => 1]);
        $supplier = Supplier::factory()->create();
        $headers = $this->adminHeaders();

        // Catalog routes keep only their own limits and do not count against public-api.
        foreach (range(1, 3) as $i) {
            $this->assertNotSame(429, $this->getJson("/api/v1/public/suppliers/{$supplier->id}/catalog/eligibility")->status());
        }
        $this->getJson('/api/v1/public/products')->assertOk();
        $this->assertThrottled($this->getJson('/api/v1/public/products'));

        // With the public budget exhausted, catalog, admin and auth routes still answer normally.
        $this->assertNotSame(429, $this->getJson("/api/v1/public/suppliers/{$supplier->id}/catalog")->status());
        $this->withHeaders($headers)->getJson('/api/v1/admin/products')->assertOk();
        $this->withHeaders($headers)->getJson('/api/v1/auth/me')->assertOk();
        $this->postJson('/api/v1/auth/login', ['identifier' => 'nobody@example.com', 'password' => 'wrong-password'])->assertStatus(422);
    }

    public function test_the_limiter_is_attached_to_exactly_the_public_read_routes(): void
    {
        $public = $catalog = 0;

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();
            $hasPublicBudget = in_array('throttle:public-api', $middleware, true);

            if (str_starts_with($uri, 'api/v1/public/') && str_contains($uri, '/catalog')) {
                $catalog++;
                $this->assertFalse($hasPublicBudget, "{$uri} keeps only its catalog limits");
                $this->assertCount(1, array_filter($middleware, fn ($m) => str_starts_with((string) $m, 'throttle:catalog-')), $uri);
            } elseif (str_starts_with($uri, 'api/v1/public/')) {
                $public++;
                $this->assertTrue($hasPublicBudget, "{$uri} uses the public budget");
            } else {
                $this->assertFalse($hasPublicBudget, "{$uri} is outside the public budget");
            }
        }

        $this->assertSame(4, $catalog);
        $this->assertSame(20, $public);
    }

    // ------------------------------------------------------------------ search length

    public function test_search_is_limited_to_100_characters_on_product_and_supplier_indexes(): void
    {
        $headers = $this->adminHeaders();
        // Code points, not bytes: 100 Arabic letters (200 UTF-8 bytes) still fit.
        $fits = str_repeat('ك', 100);
        $tooLong = str_repeat('ك', 101);

        foreach (['/api/v1/public/products', '/api/v1/public/suppliers'] as $uri) {
            $this->getJson($uri.'?search='.urlencode($fits))->assertOk();
            $this->getJson($uri.'?search='.urlencode($tooLong))
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonValidationErrors('search');
        }

        // The shared index requests apply it to the Admin indexes too.
        $this->withHeaders($headers)->getJson('/api/v1/admin/products?search='.urlencode($fits))->assertOk();
        $this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?search='.urlencode($tooLong))->assertStatus(422)->assertJsonValidationErrors('search');

        // The nested Product collections share ProductIndexRequest.
        $product = Product::factory()->create();
        $this->getJson("/api/v1/public/products/{$product->id}/similar-products?search=".urlencode($tooLong))
            ->assertStatus(422)->assertJsonValidationErrors('search');
    }

    public function test_category_search_is_limited_to_100_characters(): void
    {
        $headers = $this->adminHeaders();
        $parent = Category::factory()->create(['name' => 'كنب', 'image' => 'categories/p.jpg']);
        Product::factory()->create(['category_id' => $parent->id]);
        $supplierId = Product::where('category_id', $parent->id)->value('supplier_id');
        $fits = str_repeat('ك', 100);
        $tooLong = str_repeat('ك', 101);

        foreach ([
            '/api/v1/public/categories',
            "/api/v1/public/categories/{$parent->id}/children",
            "/api/v1/public/suppliers/{$supplierId}/categories",
        ] as $uri) {
            $this->getJson($uri.'?search='.urlencode($fits))->assertOk()->assertJsonPath('data', []);
            $this->getJson($uri.'?search='.urlencode($tooLong))
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
                ->assertJsonValidationErrors('search');
        }

        // Valid searches are unchanged.
        $this->assertSame([$parent->id], array_column($this->getJson('/api/v1/public/categories?search='.urlencode('كنب'))->assertOk()->json('data'), 'id'));

        // The shared request applies it to the Admin category indexes too.
        $this->withHeaders($headers)->getJson('/api/v1/admin/categories?search='.urlencode($tooLong))->assertStatus(422)->assertJsonValidationErrors('search');
        $this->withHeaders($headers)->getJson('/api/v1/admin/categories?search='.urlencode('كنب'))->assertOk();
    }

    // ------------------------------------------------------------------ filter arrays

    public function test_product_filter_arrays_accept_50_items_and_reject_51(): void
    {
        $headers = $this->adminHeaders();
        $range = ['min' => 0, 'max' => 1000];

        foreach ([
            'supplier_ids' => fn (int $n) => $this->ids($n),
            'category_ids' => fn (int $n) => $this->ids($n),
            'price_ranges' => fn (int $n) => array_fill(0, $n, $range),
        ] as $filter => $items) {
            $this->getJson('/api/v1/public/products?'.http_build_query([$filter => $items(50)]))->assertOk();

            $this->getJson('/api/v1/public/products?'.http_build_query([$filter => $items(51)]))
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonValidationErrors($filter);

            $this->withHeaders($headers)->getJson('/api/v1/admin/products?'.http_build_query([$filter => $items(51)]))
                ->assertStatus(422)->assertJsonValidationErrors($filter);
        }
    }

    public function test_supplier_category_ids_accept_50_items_and_reject_51(): void
    {
        $categories = Category::factory()->count(50)->create(['image' => 'categories/p.jpg'])->pluck('id')->all();

        $this->getJson('/api/v1/public/suppliers?'.http_build_query(['category_ids' => $categories]))->assertOk();

        $this->getJson('/api/v1/public/suppliers?'.http_build_query(['category_ids' => [...$categories, $categories[0]]]))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('category_ids');
    }

    public function test_malformed_filters_return_the_structured_422(): void
    {
        foreach ([
            '/api/v1/public/products?category_ids=5' => 'category_ids',
            '/api/v1/public/products?supplier_ids[0][x]=1' => 'supplier_ids.0',
            '/api/v1/public/products?price_ranges=cheap' => 'price_ranges',
            '/api/v1/public/products?search[]=x' => 'search',
            '/api/v1/public/suppliers?category_ids=5' => 'category_ids',
            '/api/v1/public/suppliers?category_ids[0][x]=1' => 'category_ids.0',
            '/api/v1/public/suppliers?category_ids[]=abc' => 'category_ids.0',
        ] as $uri => $key) {
            $this->getJson($uri)
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
                ->assertJsonValidationErrors($key);
        }
    }

    // ------------------------------------------------- Supplier category_ids existence check

    public function test_supplier_category_ids_existence_is_checked_with_one_query(): void
    {
        $existing = Category::factory()->count(3)->create(['image' => 'categories/p.jpg'])->pluck('id')->all();
        $trashed = Category::factory()->create(['image' => 'categories/p.jpg']);
        $trashed->delete();
        $ids = [...$existing, $trashed->id, ...$this->ids(46, 100000)];

        $validationQueries = [];
        DB::listen(function ($query) use (&$validationQueries) {
            $sql = str_replace(['"', '`'], '', $query->sql); // SQLite "x" / MariaDB `x`
            if (str_contains($sql, 'select count(*) as aggregate from categories') || str_starts_with($sql, 'select id from categories where id in')) {
                $validationQueries[] = $sql;
            }
        });

        $response = $this->getJson('/api/v1/public/suppliers?'.http_build_query(['category_ids' => $ids]))->assertStatus(422);

        $this->assertCount(1, $validationQueries, 'one query for 50 ids, not one per id');
        $this->assertStringStartsWith('select id from categories where id in', $validationQueries[0]);

        // Same semantics as exists:categories,id: existing and soft-deleted rows pass; each
        // unknown id fails under its own key (category_ids.N).
        $errors = array_keys($response->json('errors'));
        $this->assertSame(array_map(fn ($i) => "category_ids.{$i}", range(4, 49)), $errors);
    }

    public function test_an_unknown_category_id_keeps_the_exists_key_and_message(): void
    {
        $category = Category::factory()->create(['image' => 'categories/p.jpg']);

        $expected = Validator::make(
            ['category_ids' => [$category->id, 999999]],
            ['category_ids.*' => 'integer|exists:categories,id'],
        )->errors()->toArray();

        $this->getJson('/api/v1/public/suppliers?'.http_build_query(['category_ids' => [$category->id, 999999]]))
            ->assertStatus(422)
            ->assertJsonPath('errors', $expected);

        $this->getJson('/api/v1/public/suppliers?'.http_build_query(['category_ids' => [$category->id, (string) $category->id]]))->assertOk();
    }

    // ------------------------------------------------------------------ reset-password

    public function test_reset_password_is_throttled_like_the_other_auth_endpoints(): void
    {
        $payload = ['identifier' => 'nobody@example.com', 'token' => str_repeat('x', 60), 'password' => 'new-password', 'password_confirmation' => 'new-password'];

        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/auth/reset-password', $payload)->assertStatus(400);
        }
        $this->assertThrottled($this->postJson('/api/v1/auth/reset-password', $payload));

        // Per client IP.
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->postJson('/api/v1/auth/reset-password', $payload)->assertStatus(400);
    }
}
