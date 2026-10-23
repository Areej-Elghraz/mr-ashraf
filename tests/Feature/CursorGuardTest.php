<?php

namespace Tests\Feature;

use App\Exceptions\InvalidCursorException;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Shared cursor guard (PaginatesCollections): a decodable cursor must carry exactly the
 * query's ORDER BY columns with scalar values, otherwise 422 with errors.code INVALID_CURSOR.
 * Valid cursors, undecodable cursors (first page) and paginate=0 are unchanged.
 */
class CursorGuardTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Category $category;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        $this->supplier = Supplier::factory()->create(['name' => 'Sofa House', 'manager' => 'Manager']);
        $this->category = Category::factory()->create(['name' => 'Sofas', 'image' => 'categories/s.jpg']);

        foreach (range(1, 6) as $i) {
            Product::factory()->create([
                'supplier_id' => $this->supplier->id,
                'category_id' => $this->category->id,
                'name' => "Sofa {$i}",
                'created_at' => now()->subHours(10 - $i),
                'featured_from' => $i === 1 ? now()->subDay() : null,
                'featured_until' => $i === 1 ? now()->addDay() : null,
            ]);
        }
    }

    private function admin(string $uri): TestResponse
    {
        return $this->withHeaders(['Authorization' => "Bearer {$this->token}"])->getJson($uri);
    }

    private function cursor(array $parameters, bool $next = true): string
    {
        return (new Cursor($parameters, $next))->encode();
    }

    private function assertInvalidCursor(TestResponse $response): void
    {
        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
            ->assertJsonPath('errors.code', InvalidCursorException::CODE)
            ->assertJsonPath('errors.cursor', ['مؤشر الصفحة لم يعد صالحًا، ابدأ من الصفحة الأولى.']);

        $this->assertSame(['success', 'message', 'errors'], array_keys($response->json()));
    }

    private function productCursor(int $id, array $extra = []): string
    {
        $product = Product::findOrFail($id);

        return $this->cursor(['created_at' => $product->created_at->toDateTimeString(), 'id' => $product->id] + $extra);
    }

    // ---------------------------------------------------------------- Products

    public function test_cursor_generated_by_the_new_public_order_is_valid(): void
    {
        $first = $this->getJson('/api/v1/public/products?limit=2')->assertOk();
        $decoded = Cursor::fromEncoded($first->json('meta.next_cursor'))->toArray();
        unset($decoded['_pointsToNextItems']);
        $this->assertEqualsCanonicalizing(['created_at', 'id'], array_keys($decoded));

        $this->getJson($first->json('links.next'))->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_legacy_featured_first_product_cursor_is_rejected(): void
    {
        $product = Product::orderBy('id')->first();
        $legacy = $this->productCursor($product->id, ['current_featured_sort' => 1]);

        $this->assertInvalidCursor($this->getJson("/api/v1/public/products?limit=2&cursor={$legacy}&featured_reference_time=".now()->timestamp));
        $this->assertInvalidCursor($this->getJson("/api/v1/public/suppliers/{$this->supplier->id}/products?limit=2&cursor={$legacy}&featured_reference_time=".now()->timestamp));
        $this->assertInvalidCursor($this->getJson("/api/v1/public/products/{$product->id}/similar-products?limit=2&cursor={$legacy}&featured_reference_time=".now()->timestamp));
    }

    public function test_existing_new_listing_cursor_stays_valid(): void
    {
        // A cursor from the former public new=1 order (created_at, id) = the new public order.
        $page1 = $this->getJson('/api/v1/public/products?new=1&limit=2')->assertOk();
        $legacyNew = $this->productCursor(collect($page1->json('data'))->last()['id']);
        $reference = $page1->json('meta.featured_reference_time');

        $page2 = $this->getJson("/api/v1/public/products?new=1&limit=2&cursor={$legacyNew}&featured_reference_time={$reference}")->assertOk();
        $this->assertSame(
            Product::orderByDesc('created_at')->orderByDesc('id')->skip(2)->take(2)->pluck('id')->all(),
            $page2->json('data.*.id')
        );
        $this->getJson("/api/v1/public/products?limit=2&cursor={$legacyNew}&featured_reference_time={$reference}")->assertOk();
    }

    public function test_search_cursor_without_relevance_and_toggled_search_are_rejected(): void
    {
        $listing = $this->getJson('/api/v1/public/products?limit=2')->assertOk();
        $search = $this->getJson('/api/v1/public/products?search=sofa&limit=2')->assertOk();
        $reference = $listing->json('meta.featured_reference_time');

        // Old search cursor (no search_relevance) / listing cursor reused with search on.
        $this->assertInvalidCursor($this->getJson("/api/v1/public/products?search=sofa&limit=2&cursor={$listing->json('meta.next_cursor')}&featured_reference_time={$reference}"));
        // Search cursor reused with search off (extra key).
        $this->assertInvalidCursor($this->getJson("/api/v1/public/products?limit=2&cursor={$search->json('meta.next_cursor')}&featured_reference_time={$reference}"));
        // Same mode: valid.
        $this->getJson($search->json('links.next'))->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_missing_extra_and_non_scalar_keys_are_rejected(): void
    {
        $id = Product::max('id');
        $at = now()->toDateTimeString();
        $query = '/api/v1/public/products?limit=2&featured_reference_time='.now()->timestamp.'&cursor=';

        foreach ([
            ['id' => $id],
            ['created_at' => $at],
            ['created_at' => $at, 'id' => $id, 'name' => 'x'],
            ['created_at' => ['2026-01-01'], 'id' => $id],
            ['created_at' => $at, 'id' => ['nested' => 1]],
            ['created_at' => null, 'id' => $id],
            [],
        ] as $parameters) {
            $this->assertInvalidCursor($this->getJson($query.$this->cursor($parameters)));
        }

        // Backward cursors are checked the same way.
        $this->assertInvalidCursor($this->getJson($query.$this->cursor(['id' => $id], false)));
    }

    public function test_undecodable_cursor_and_one_shot_mode_are_unchanged(): void
    {
        $reference = now()->timestamp;

        $this->getJson("/api/v1/public/products?limit=2&cursor=not-a-cursor&featured_reference_time={$reference}")
            ->assertOk()->assertJsonPath('data.*.id', $this->getJson('/api/v1/public/products?limit=2')->json('data.*.id'));

        $bad = $this->cursor(['id' => 1]);
        $this->getJson("/api/v1/public/products?paginate=0&limit=2&cursor={$bad}&featured_reference_time={$reference}")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_ordinary_validation_errors_carry_no_code(): void
    {
        $page1 = $this->getJson('/api/v1/public/products?limit=2')->assertOk();

        foreach ([
            ['/api/v1/public/products?limit=abc', 'limit'],
            ['/api/v1/public/products?featured=maybe', 'featured'],
            ["/api/v1/public/products?limit=2&cursor={$page1->json('meta.next_cursor')}", 'featured_reference_time'],
            ['/api/v1/public/suppliers?verified=maybe', 'verified'],
            ['/api/v1/public/categories?limit=abc', 'limit'],
        ] as [$uri, $field]) {
            $this->getJson($uri)->assertStatus(422)->assertJsonValidationErrors($field)->assertJsonMissingPath('errors.code');
        }

        $this->admin('/api/v1/admin/products?limit=abc')->assertStatus(422)->assertJsonValidationErrors('limit')->assertJsonMissingPath('errors.code');
    }

    public function test_form_request_validation_takes_precedence_over_the_cursor_guard(): void
    {
        $legacyProduct = $this->productCursor(Product::orderBy('id')->value('id'), ['current_featured_sort' => 1]);

        $this->getJson("/api/v1/public/products?limit=2&featured=maybe&cursor={$legacyProduct}&featured_reference_time=".now()->timestamp)
            ->assertStatus(422)
            ->assertJsonValidationErrors('featured')
            ->assertJsonMissingValidationErrors('cursor')
            ->assertJsonMissingPath('errors.code');

        // A legacy cursor without its featured_reference_time: the Form Request rule answers first.
        $this->getJson("/api/v1/public/products?limit=2&cursor={$legacyProduct}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('featured_reference_time')
            ->assertJsonMissingValidationErrors('cursor')
            ->assertJsonMissingPath('errors.code');

        $legacySupplier = $this->cursor(['is_verified' => 1, 'created_at' => now()->toDateTimeString(), 'id' => 1]);

        $this->getJson("/api/v1/public/suppliers?verified=maybe&cursor={$legacySupplier}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('verified')
            ->assertJsonMissingValidationErrors('cursor')
            ->assertJsonMissingPath('errors.code');

        // Once the other fields are valid, the same cursor is rejected by the guard.
        $this->assertInvalidCursor($this->getJson("/api/v1/public/suppliers?verified=1&cursor={$legacySupplier}"));
    }

    public function test_the_guard_reads_the_query_order_not_a_fixed_list(): void
    {
        // The real id: auto-increment values are not reset between tests on MariaDB.
        $sofa3 = Product::where('name', 'Sofa 3')->value('id');
        $request = Request::create('/', 'GET', ['cursor' => $this->cursor(['name' => 'Sofa 3', 'id' => $sofa3])]);
        $this->app->instance('request', $request);

        $page = Product::query()->orderBy('name')->orderBy('id')->paginateOrLimit($request);
        $this->assertSame(['Sofa 4', 'Sofa 5'], collect($page->items())->take(2)->pluck('name')->all());

        $this->expectException(InvalidCursorException::class);
        Product::query()->orderByDesc('price')->orderBy('id')->paginateOrLimit($request);
    }

    // ---------------------------------------------------------------- Suppliers / Categories

    public function test_supplier_cursors(): void
    {
        foreach (['Sofa World', 'Sofa Home', 'Other'] as $name) {
            Product::factory()->create(['supplier_id' => Supplier::factory()->create(['name' => $name])->id, 'category_id' => $this->category->id]);
        }

        $legacy = $this->cursor(['is_verified' => 1, 'created_at' => now()->toDateTimeString(), 'id' => 1]);
        $this->assertInvalidCursor($this->getJson("/api/v1/public/suppliers?cursor={$legacy}"));

        $listing = $this->getJson('/api/v1/public/suppliers?limit=1')->assertOk();
        $search = $this->getJson('/api/v1/public/suppliers?search=sofa&limit=1')->assertOk();
        $this->assertInvalidCursor($this->getJson("/api/v1/public/suppliers?search=sofa&limit=1&cursor={$listing->json('meta.next_cursor')}"));
        $this->assertInvalidCursor($this->getJson("/api/v1/public/suppliers?limit=1&cursor={$search->json('meta.next_cursor')}"));

        // Both directions on the search order.
        $ids = $search->json('data.*.id');
        $response = $search;
        while ($next = $response->json('links.next')) {
            $response = $this->getJson($next)->assertOk();
            $ids = [...$ids, ...$response->json('data.*.id')];
        }
        // Three name matches + "Other" through its Products' Category name (Sofas).
        $this->assertCount(4, array_unique($ids));
        $previous = $this->getJson('/api/v1/public/suppliers?search=sofa&limit=1&cursor='.$response->json('meta.prev_cursor'))->assertOk();
        $this->assertSame([$ids[2]], $previous->json('data.*.id'));

        $this->assertInvalidCursor($this->admin("/api/v1/admin/suppliers?cursor={$legacy}"));
        $adminPage = $this->admin('/api/v1/admin/suppliers?limit=2')->assertOk();
        $this->admin($adminPage->json('links.next'))->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_category_cursors(): void
    {
        foreach (['Sofa Beds', 'Tables'] as $name) {
            Product::factory()->create(['supplier_id' => $this->supplier->id, 'category_id' => Category::factory()->create(['name' => $name, 'image' => 'categories/x.jpg'])->id]);
        }

        $listing = $this->getJson('/api/v1/public/categories?limit=1')->assertOk();
        $search = $this->getJson('/api/v1/public/categories?search=sofa&limit=1')->assertOk();

        $this->assertInvalidCursor($this->getJson("/api/v1/public/categories?search=sofa&limit=1&cursor={$listing->json('meta.next_cursor')}"));
        $this->assertInvalidCursor($this->getJson("/api/v1/public/categories?limit=1&cursor={$search->json('meta.next_cursor')}"));
        $this->getJson($search->json('links.next'))->assertOk()->assertJsonCount(1, 'data');

        // Admin: newest first (`categories.created_at`, `categories.id` cursor keys).
        $adminPage = $this->admin('/api/v1/admin/categories?limit=2')->assertOk();
        $this->admin($adminPage->json('links.next'))->assertOk()->assertJsonCount(1, 'data');
        $this->assertInvalidCursor($this->admin('/api/v1/admin/categories?cursor='.$this->cursor(['effective_products_count' => 1, 'id' => 1])));
    }

    // ---------------------------------------------------------------- Admin / Notifications

    public function test_admin_product_and_trash_cursors(): void
    {
        $page1 = $this->admin('/api/v1/admin/products?limit=4')->assertOk();
        $page2 = $this->admin($page1->json('links.next'))->assertOk();
        $this->assertCount(6, array_unique([...$page1->json('data.*.id'), ...$page2->json('data.*.id')]));

        // A cursor of the former Admin order (Featured first) is rejected: the client restarts.
        $formerAdminCursor = $this->cursor(['current_featured_sort' => 1, 'created_at' => now()->toDateTimeString(), 'id' => 1]);
        $this->assertInvalidCursor($this->admin("/api/v1/admin/products?limit=2&cursor={$formerAdminCursor}&featured_reference_time=".now()->timestamp));
        // An Admin search cursor carries search_relevance; reused without search it is rejected.
        $search = $this->admin('/api/v1/admin/products?limit=1&search=Sofa')->assertOk();
        $this->assertNotNull($search->json('meta.next_cursor'));
        $this->assertInvalidCursor($this->admin('/api/v1/admin/products?limit=1&cursor='.$search->json('meta.next_cursor').'&featured_reference_time='.$search->json('meta.featured_reference_time')));

        foreach (Product::all() as $product) {
            app(ProductService::class)->softDeleteProduct($product);
        }
        $trash1 = $this->admin('/api/v1/admin/products/trashed?limit=4')->assertOk();
        $trash2 = $this->admin($trash1->json('links.next'))->assertOk();
        $this->assertCount(6, array_unique([...$trash1->json('data.*.id'), ...$trash2->json('data.*.id')]));

        app(SupplierService::class)->softDeleteSupplier(Supplier::factory()->create());
        app(SupplierService::class)->softDeleteSupplier($this->supplier);
        $suppliers1 = $this->admin('/api/v1/admin/suppliers/trashed?limit=1')->assertOk();
        $suppliers2 = $this->admin($suppliers1->json('links.next'))->assertOk();
        $this->assertNotSame($suppliers1->json('data.0.id'), $suppliers2->json('data.0.id'));
        $this->assertInvalidCursor($this->admin('/api/v1/admin/suppliers/trashed?cursor='.$this->cursor(['created_at' => now()->toDateTimeString(), 'id' => 1])));
    }

    public function test_notification_cursor_is_guarded(): void
    {
        $valid = $this->cursor(['platform_notifications.published_seq' => 10]);
        $this->getJson("/api/v1/public/notifications?cursor={$valid}")->assertOk()->assertJsonPath('data', []);

        $this->assertInvalidCursor($this->getJson('/api/v1/public/notifications?cursor='.$this->cursor(['id' => 10])));
    }
}
