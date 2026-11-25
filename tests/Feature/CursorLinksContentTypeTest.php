<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Cursor-paginated Product collections: `links.next` must carry every pagination parameter
 * (cursor, featured_reference_time, filters, includes) whether or not the GET request is sent
 * with `Content-Type: application/json`, so following it never fails with 422.
 */
class CursorLinksContentTypeTest extends TestCase
{
    use RefreshDatabase;

    private const PER_PAGE = 2;

    private string $token;

    private Supplier $supplier;

    private Category $category;

    private Category $otherCategory;

    private Product $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        $this->supplier = Supplier::factory()->create();
        $this->category = Category::factory()->create(['image' => 'categories/a.jpg']);
        $this->otherCategory = Category::factory()->create(['image' => 'categories/b.jpg']);

        $this->base = $this->product($this->category);

        // Same Category (similar products): 5 more, two currently Featured.
        foreach (range(1, 5) as $i) {
            $this->product($this->category, $i <= 2);
        }

        // Same Supplier, other Category (supplier-other products): 5, one currently Featured.
        foreach (range(1, 5) as $i) {
            $this->product($this->otherCategory, $i === 1);
        }

        // Trashed products for the admin trash collection.
        $service = app(ProductService::class);
        foreach (range(1, 5) as $i) {
            $service->softDeleteProduct($this->product($this->otherCategory, $i === 1));
        }
    }

    private function product(Category $category, bool $featured = false): Product
    {
        $this->travel(1)->seconds();

        return Product::factory()->create([
            'supplier_id' => $this->supplier->id,
            'category_id' => $category->id,
            'featured_from' => $featured ? now()->subDay() : null,
            'featured_until' => $featured ? now()->addDays(7) : null,
        ]);
    }

    public static function headerVariants(): array
    {
        return [
            'Accept only' => [false],
            'Accept + Content-Type json' => [true],
        ];
    }

    private function send(string $uri, bool $jsonContentType, bool $admin): TestResponse
    {
        $server = ['HTTP_ACCEPT' => 'application/json'];

        if ($jsonContentType) {
            $server['CONTENT_TYPE'] = 'application/json';
        }

        if ($admin) {
            $server['HTTP_AUTHORIZATION'] = "Bearer {$this->token}";
        }

        $this->app['auth']->forgetGuards();

        return $this->call('GET', $uri, [], [], [], $server);
    }

    /**
     * Follow links.next to the end with the same headers; return every page's response.
     *
     * @return array<int, TestResponse>
     */
    private function traverse(string $uri, bool $jsonContentType, bool $admin = false): array
    {
        $pages = [];
        $next = $uri;

        while ($next !== null) {
            $response = $this->send($next, $jsonContentType, $admin);
            $response->assertOk();
            $pages[] = $response;
            $next = $response->json('links.next');

            $this->assertLessThan(20, count($pages), 'Cursor traversal did not terminate.');
        }

        return $pages;
    }

    /**
     * @param  array<int, TestResponse>  $pages
     */
    private function assertCompleteTraversal(array $pages, int $expectedTotal, array $requiredLinkParams = []): void
    {
        $this->assertGreaterThan(1, count($pages), 'Fixture must span several pages.');

        $first = $pages[0];
        $referenceTime = $first->json('meta.featured_reference_time');
        $this->assertIsInt($referenceTime);

        $ids = [];

        foreach ($pages as $index => $page) {
            // One reference time for the whole traversal.
            $this->assertSame($referenceTime, $page->json('meta.featured_reference_time'));
            $this->assertSame($expectedTotal, $page->json('meta.total_count'));
            $this->assertTrue(array_is_list($page->json('data')));

            $next = $page->json('links.next');

            if ($index < count($pages) - 1) {
                parse_str((string) parse_url($next, PHP_URL_QUERY), $query);

                $this->assertSame((string) $referenceTime, (string) ($query['featured_reference_time'] ?? null), "links.next lost featured_reference_time: {$next}");
                $this->assertNotEmpty($query['cursor'] ?? null);
                $this->assertSame((string) self::PER_PAGE, (string) ($query['limit'] ?? null));

                foreach ($requiredLinkParams as $param => $value) {
                    $this->assertSame($value, $query[$param] ?? null, "links.next lost {$param}: {$next}");
                }
            } else {
                $this->assertNull($next);
            }

            $ids = [...$ids, ...array_column($page->json('data'), 'id')];
        }

        $this->assertSame($ids, array_values(array_unique($ids)), 'A Product appeared on two pages.');
        $this->assertCount($expectedTotal, $ids);
    }

    #[DataProvider('headerVariants')]
    public function test_public_products_links_next_preserves_parameters(bool $jsonContentType): void
    {
        $uri = '/api/v1/public/products?'.http_build_query([
            'limit' => self::PER_PAGE,
            'category_ids' => [$this->category->id],
            'includes' => ['mainImage'],
        ]);

        $pages = $this->traverse($uri, $jsonContentType);

        $this->assertCompleteTraversal($pages, 6, [
            'category_ids' => [(string) $this->category->id],
            'includes' => ['mainImage'],
        ]);

        // Public order is newest first: the two (older) Featured Products do not lead.
        $this->assertSame([false, false], array_column($pages[0]->json('data'), 'is_featured'));
        $this->assertSame(
            Product::where('category_id', $this->category->id)->orderByDesc('created_at')->orderByDesc('id')->pluck('id')->all(),
            collect($pages)->flatMap(fn (TestResponse $page) => array_column($page->json('data'), 'id'))->all()
        );
    }

    #[DataProvider('headerVariants')]
    public function test_supplier_products_links_next_preserves_parameters(bool $jsonContentType): void
    {
        $pages = $this->traverse("/api/v1/public/suppliers/{$this->supplier->id}/products?limit=".self::PER_PAGE.'&search=', $jsonContentType);

        $this->assertCompleteTraversal($pages, 11);
    }

    #[DataProvider('headerVariants')]
    public function test_similar_products_links_next_preserves_parameters(bool $jsonContentType): void
    {
        $pages = $this->traverse("/api/v1/public/products/{$this->base->id}/similar-products?limit=".self::PER_PAGE, $jsonContentType);

        $this->assertCompleteTraversal($pages, 5);
    }

    #[DataProvider('headerVariants')]
    public function test_supplier_other_products_links_next_preserves_parameters(bool $jsonContentType): void
    {
        $pages = $this->traverse("/api/v1/public/products/{$this->base->id}/supplier-other-products?limit=".self::PER_PAGE, $jsonContentType);

        $this->assertCompleteTraversal($pages, 5);
    }

    #[DataProvider('headerVariants')]
    public function test_admin_products_links_next_preserves_parameters(bool $jsonContentType): void
    {
        $uri = '/api/v1/admin/products?'.http_build_query([
            'limit' => self::PER_PAGE,
            'supplier_ids' => [$this->supplier->id],
        ]);

        $pages = $this->traverse($uri, $jsonContentType, admin: true);

        $this->assertCompleteTraversal($pages, 11, ['supplier_ids' => [(string) $this->supplier->id]]);
    }

    #[DataProvider('headerVariants')]
    public function test_admin_trashed_products_links_next_preserves_parameters(bool $jsonContentType): void
    {
        $pages = $this->traverse('/api/v1/admin/products/trashed?limit='.self::PER_PAGE, $jsonContentType, admin: true);

        $this->assertCompleteTraversal($pages, 5);
        $this->assertSame(5, $pages[0]->json('meta.total_trashed'));
    }

    #[DataProvider('headerVariants')]
    public function test_client_supplied_reference_time_is_kept_in_links_next(bool $jsonContentType): void
    {
        $referenceTime = now()->timestamp - 60;

        $response = $this->send('/api/v1/public/products?limit='.self::PER_PAGE."&featured_reference_time={$referenceTime}", $jsonContentType, false)
            ->assertOk();

        $this->assertSame($referenceTime, $response->json('meta.featured_reference_time'));

        parse_str((string) parse_url($response->json('links.next'), PHP_URL_QUERY), $query);
        $this->assertSame((string) $referenceTime, $query['featured_reference_time']);
    }

    #[DataProvider('headerVariants')]
    public function test_one_shot_collections_still_expose_no_reference_time_or_links(bool $jsonContentType): void
    {
        $response = $this->send('/api/v1/public/products?paginate=0&limit=4', $jsonContentType, false)->assertOk();

        $this->assertSame(['total_count' => 11, 'filterable_count' => 11, 'count' => 4], $response->json('meta'));
        $this->assertArrayNotHasKey('links', $response->json());
    }

    public function test_cursor_without_reference_time_is_still_rejected(): void
    {
        $first = $this->send('/api/v1/public/products?limit='.self::PER_PAGE, false, false)->assertOk();
        parse_str((string) parse_url($first->json('links.next'), PHP_URL_QUERY), $query);

        $this->send('/api/v1/public/products?limit='.self::PER_PAGE.'&cursor='.$query['cursor'], true, false)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['featured_reference_time']);
    }
}
