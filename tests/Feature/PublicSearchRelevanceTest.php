<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Public search orders the rows the existing filter matches by relevance, then by the
 * entity's own order; matching itself (membership, literal wildcards) is unchanged.
 *
 * Products:   exact name > name prefix > name contains > Category > Parent > Supplier name > manager,
 *             then created_at DESC, id DESC.
 * Suppliers:  exact name > prefix > contains > manager > Category names via Products,
 *             then products_count DESC, created_at DESC, id DESC.
 * Categories: exact name > prefix > contains > Parent / Child name,
 *             then effective_products_count DESC, id DESC.
 */
class PublicSearchRelevanceTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Product> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
    }

    private function ids(string $uri): array
    {
        return collect($this->getJson($uri)->assertOk()->json('data'))->pluck('id')->all();
    }

    private function traverse(string $uri): array
    {
        $response = $this->getJson($uri)->assertOk();
        $ids = $response->json('data.*.id');

        while ($next = $response->json('links.next')) {
            $response = $this->getJson($next)->assertOk();
            $ids = [...$ids, ...$response->json('data.*.id')];
        }

        return $ids;
    }

    private function backward(TestResponse $last, string $uri): array
    {
        $ids = [];
        $response = $last;

        while ($previous = $response->json('meta.prev_cursor')) {
            $response = $this->getJson("{$uri}&cursor={$previous}")->assertOk();
            $ids = [...$response->json('data.*.id'), ...$ids];
        }

        return $ids;
    }

    // ---------------------------------------------------------------- Products

    /**
     * Each tier's Product is OLDER than the next tier's, so newest-first would invert the order.
     */
    private function productFixture(): Supplier
    {
        $neutralSupplier = Supplier::factory()->create(['name' => 'Neutral Store', 'manager' => 'Neutral Manager']);
        $neutral = Category::factory()->create(['name' => 'Tables', 'image' => 'categories/t.jpg']);
        $sofaSets = Category::factory()->create(['name' => 'Sofa Sets', 'image' => 'categories/s.jpg']);
        $sofaWorld = Category::factory()->create(['name' => 'Sofa World', 'image' => 'categories/w.jpg']);
        $modern = Category::factory()->create(['name' => 'Modern', 'parent_id' => $sofaWorld->id]);
        $sofaHouse = Supplier::factory()->create(['name' => 'Sofa House', 'manager' => 'Neutral Person']);
        $managed = Supplier::factory()->create(['name' => 'Delta Co', 'manager' => 'Mr Sofa']);

        $hours = 0;
        $make = function (string $key, string $name, Category $category, Supplier $supplier, array $attributes = []) use (&$hours) {
            $at = now()->subHours(100 - $hours++);
            $this->p[$key] = Product::factory()->create([
                'name' => $name,
                'category_id' => $category->id,
                'supplier_id' => $supplier->id,
                'created_at' => $at,
                'new_started_at' => $at,
            ] + $attributes);
        };

        $make('exact', 'Sofa', $neutral, $neutralSupplier);
        $make('prefix', 'Sofa Bed', $neutral, $neutralSupplier, ['featured_from' => now()->subDay(), 'featured_until' => now()->addDay()]);
        $make('containsOld', 'Corner sofa', $neutral, $neutralSupplier);
        $make('containsNew', 'Big sofa table', $neutral, $neutralSupplier);
        $make('category', 'Alpha', $sofaSets, $neutralSupplier);
        $make('parent', 'Beta', $modern, $neutralSupplier);
        $make('supplier', 'Gamma', $neutral, $sofaHouse);
        $make('manager', 'Epsilon', $neutral, $managed);
        $make('none', 'Chair', $neutral, $neutralSupplier);

        return $neutralSupplier;
    }

    private function productOrder(): array
    {
        return array_map(fn ($key) => $this->p[$key]->id, ['exact', 'prefix', 'containsNew', 'containsOld', 'category', 'parent', 'supplier', 'manager']);
    }

    public function test_product_search_ranks_name_tiers_then_related_fields(): void
    {
        $this->productFixture();

        $response = $this->getJson('/api/v1/public/products?search=sofa&limit=16')->assertOk();
        $this->assertSame($this->productOrder(), $response->json('data.*.id'));
        $response->assertJsonPath('meta.total_count', 8)->assertJsonMissingPath('data.0.search_relevance');

        $this->assertSame($this->productOrder(), $this->ids('/api/v1/public/products?search=sofa&paginate=0&limit=16'));

        // Without a term: newest first (the reverse of creation in this fixture).
        $this->assertSame($this->p['none']->id, $this->ids('/api/v1/public/products?limit=16')[0]);
        $this->assertSame($this->p['none']->id, $this->ids('/api/v1/public/products?search=&limit=16')[0]);
    }

    public function test_product_search_membership_is_the_existing_filter(): void
    {
        $this->productFixture();
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        // Same filter in Admin (featured-first order there): the same set, unchanged order rules.
        $admin = collect($this->withHeaders(['Authorization' => "Bearer {$token}"])
            ->getJson('/api/v1/admin/products?search=sofa&limit=16')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing($this->productOrder(), $admin);
        $this->assertSame($this->p['prefix']->id, $admin[0], 'Admin search keeps currently Featured first.');
    }

    public function test_equal_product_relevance_breaks_ties_by_created_at_then_id(): void
    {
        $this->productFixture();
        $this->p['containsOld']->forceFill(['created_at' => $this->p['containsNew']->created_at])->save();

        $ids = $this->ids('/api/v1/public/products?search=sofa&limit=16');
        $higherId = max($this->p['containsOld']->id, $this->p['containsNew']->id);

        $this->assertSame($higherId, $ids[2]);
        $this->assertSame([$this->p['exact']->id, $this->p['prefix']->id], array_slice($ids, 0, 2));
    }

    public function test_product_search_composes_with_filters_and_nested_listings(): void
    {
        $neutralSupplier = $this->productFixture();

        $this->assertSame([$this->p['prefix']->id], $this->ids('/api/v1/public/products?search=sofa&featured=1'));
        $this->assertSame(
            array_values(array_diff($this->productOrder(), [$this->p['prefix']->id])),
            $this->ids('/api/v1/public/products?search=sofa&featured=0&limit=16')
        );

        // Supplier products: the same ranking inside one Supplier.
        $this->assertSame(
            array_map(fn ($key) => $this->p[$key]->id, ['exact', 'prefix', 'containsNew', 'containsOld', 'category', 'parent']),
            $this->ids("/api/v1/public/suppliers/{$neutralSupplier->id}/products?search=sofa&limit=16")
        );
        $this->assertSame(
            array_map(fn ($key) => $this->p[$key]->id, ['exact', 'prefix', 'containsNew', 'containsOld', 'category', 'parent']),
            $this->ids("/api/v1/public/products?search=sofa&supplier_ids[]={$neutralSupplier->id}&limit=16")
        );

        $tables = $this->p['exact']->category_id;
        $this->assertSame(
            array_map(fn ($key) => $this->p[$key]->id, ['exact', 'prefix', 'containsNew', 'containsOld', 'supplier', 'manager']),
            $this->ids("/api/v1/public/products?search=sofa&category_ids[]={$tables}&limit=16")
        );

        // new=1 keeps its eligibility (72 h on new_started_at): back in time so that only the
        // products created up to 96 h before the fixture's "now" are New.
        $this->travelTo(now()->subMinutes(24 * 60 + 30));
        $this->assertSame(
            array_map(fn ($key) => $this->p[$key]->id, ['category', 'parent', 'supplier', 'manager']),
            $this->ids('/api/v1/public/products?search=sofa&new=1&limit=16')
        );
    }

    public function test_product_search_cursor_traversal_matches_the_one_shot_order(): void
    {
        $this->productFixture();

        $this->assertSame($this->productOrder(), $this->traverse('/api/v1/public/products?search=sofa&limit=3'));

        $first = $this->getJson('/api/v1/public/products?search=sofa&limit=3')->assertOk();
        $reference = $first->json('meta.featured_reference_time');
        $second = $this->getJson($first->json('links.next'))->assertOk();
        $third = $this->getJson($second->json('links.next'))->assertOk();

        $this->assertSame(
            array_slice($this->productOrder(), 0, 6),
            $this->backward($third, "/api/v1/public/products?search=sofa&limit=3&featured_reference_time={$reference}")
        );
    }

    public function test_product_search_treats_wildcards_and_the_escape_character_literally(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Plain Store', 'manager' => 'Plain Manager']);
        $category = Category::factory()->create(['name' => 'Misc', 'image' => 'categories/m.jpg']);
        $names = ['100%', '100% Sofa', 'Top 100% deal', '100 Sofa', 'a_b', 'a_b c', 'axb', 'x!y', 'x!', 'xy'];
        $products = [];

        foreach ($names as $i => $name) {
            $products[$name] = Product::factory()->create([
                'name' => $name, 'supplier_id' => $supplier->id, 'category_id' => $category->id, 'created_at' => now()->subMinutes(100 - $i),
            ])->id;
        }

        $this->assertSame([$products['100%'], $products['100% Sofa'], $products['Top 100% deal']], $this->ids('/api/v1/public/products?search='.urlencode('100%')));
        $this->assertSame([$products['a_b'], $products['a_b c']], $this->ids('/api/v1/public/products?search=a_b'));
        $this->assertSame([$products['x!'], $products['x!y']], $this->ids('/api/v1/public/products?search='.urlencode('x!')));
    }

    // ---------------------------------------------------------------- Suppliers

    /** @return array<string, Supplier> */
    private function supplierFixture(): array
    {
        $plain = Category::factory()->create(['name' => 'Plain', 'image' => 'categories/p.jpg']);
        $nileCollection = Category::factory()->create(['name' => 'Nile Collection', 'image' => 'categories/n.jpg']);
        $s = [];
        $minutes = 0;

        foreach ([
            'exact' => ['Nile', 'Manager A', 1],
            'prefix' => ['Nile Home', 'Manager B', 1],
            'containsFew' => ['Blue Nile', 'Manager C', 1],
            'containsMany' => ['Red Nile', 'Manager D', 3],
            'manager' => ['Delta Co', 'Nile Ahmed', 1],
            'category' => ['Omega', 'Manager E', 0],
            'none' => ['Zeta', 'Manager F', 1],
        ] as $key => [$name, $manager, $productCount]) {
            $s[$key] = Supplier::factory()->create(['name' => $name, 'manager' => $manager, 'created_at' => now()->subMinutes(100 - $minutes++)]);
            Product::factory()->count($productCount)->create(['supplier_id' => $s[$key]->id, 'category_id' => $plain->id, 'name' => 'Item']);
        }

        Product::factory()->create(['supplier_id' => $s['category']->id, 'category_id' => $nileCollection->id, 'name' => 'Item']);

        return $s;
    }

    public function test_supplier_search_ranks_name_tiers_manager_then_category_matches(): void
    {
        $s = $this->supplierFixture();
        $expected = array_map(fn ($key) => $s[$key]->id, ['exact', 'prefix', 'containsMany', 'containsFew', 'manager', 'category']);

        $response = $this->getJson('/api/v1/public/suppliers?search=nile&limit=16')->assertOk();
        $this->assertSame($expected, $response->json('data.*.id'));
        $response->assertJsonPath('meta.total_count', 6)->assertJsonMissingPath('data.0.search_relevance');

        $this->assertSame($expected, $this->ids('/api/v1/public/suppliers?search=nile&paginate=0&limit=16'));
        $this->assertSame($expected, $this->traverse('/api/v1/public/suppliers?search=nile&limit=2'));

        // No term: the existing count-based order.
        $this->assertSame($s['containsMany']->id, $this->ids('/api/v1/public/suppliers?limit=16')[0]);
    }

    public function test_equal_supplier_relevance_falls_back_to_count_then_created_at_then_id(): void
    {
        $s = $this->supplierFixture();
        $twin = Supplier::factory()->create(['name' => 'Green Nile', 'manager' => 'Manager G', 'created_at' => $s['containsFew']->created_at]);
        Product::factory()->create(['supplier_id' => $twin->id, 'category_id' => Product::first()->category_id, 'name' => 'Item']);

        $ids = $this->ids('/api/v1/public/suppliers?search=nile&limit=16');

        // contains tier: 3 products first, then equal count + equal created_at => id DESC.
        $this->assertSame([$s['containsMany']->id, $twin->id, $s['containsFew']->id], array_slice($ids, 2, 3));
    }

    public function test_supplier_search_composes_with_filters(): void
    {
        $s = $this->supplierFixture();
        $s['prefix']->forceFill(['is_verified' => false])->save();

        $this->assertSame(
            array_map(fn ($key) => $s[$key]->id, ['exact', 'containsMany', 'containsFew', 'manager', 'category']),
            $this->ids('/api/v1/public/suppliers?search=nile&verified=1&limit=16')
        );

        $nileCollection = Category::where('name', 'Nile Collection')->value('id');
        $this->assertSame([$s['category']->id], $this->ids("/api/v1/public/suppliers?search=nile&category_ids[]={$nileCollection}"));
    }

    /**
     * Category -> Suppliers: GET /public/categories/{id}/suppliers is disabled (404); its
     * documented replacement is /public/suppliers?category_ids[]={id}.
     */
    public function test_category_suppliers_search_ranks_by_relevance(): void
    {
        $s = $this->supplierFixture();
        $plain = Category::where('name', 'Plain')->value('id');
        $nileCollection = Category::where('name', 'Nile Collection')->value('id');
        $this->getJson("/api/v1/public/categories/{$plain}/suppliers?search=nile")->assertNotFound();
        $uri = "/api/v1/public/suppliers?category_ids[]={$plain}&search=nile";

        // Omega matches only through a Product outside this Category, so it is not a member here.
        $expected = array_map(fn ($key) => $s[$key]->id, ['exact', 'prefix', 'containsMany', 'containsFew', 'manager']);

        $response = $this->getJson("{$uri}&limit=16")->assertOk();
        $this->assertSame($expected, $response->json('data.*.id'));
        $response->assertJsonPath('meta.total_count', 5)->assertJsonMissingPath('data.0.search_relevance');

        $this->assertSame($expected, $this->ids("{$uri}&paginate=0&limit=16"));
        $this->assertSame($expected, $this->traverse("{$uri}&limit=2"));

        $last = $this->getJson("{$uri}&limit=2")->assertOk();
        while ($last->json('meta.next_cursor')) {
            $last = $this->getJson("{$uri}&limit=2&cursor={$last->json('meta.next_cursor')}")->assertOk();
        }
        $this->assertSame(array_slice($expected, 0, 4), $this->backward($last, "{$uri}&limit=2"));

        $this->assertSame([$s['category']->id], $this->ids("/api/v1/public/suppliers?category_ids[]={$nileCollection}&search=nile"));

        // No term: the existing count-based order.
        $this->assertSame($s['containsMany']->id, $this->ids("/api/v1/public/suppliers?category_ids[]={$plain}&limit=16")[0]);
    }

    // ---------------------------------------------------------------- Edge terms

    public function test_product_search_zero_is_an_active_term(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Plain Store', 'manager' => 'Plain Manager']);
        $category = Category::factory()->create(['name' => 'Tables', 'image' => 'categories/t.jpg']);
        $products = [];

        // Oldest first, so newest-first would invert the relevance order.
        foreach (['0', '0 Series', 'Model 0', 'Chair'] as $i => $name) {
            $products[$name] = Product::factory()->create([
                'name' => $name, 'supplier_id' => $supplier->id, 'category_id' => $category->id, 'created_at' => now()->subMinutes(100 - $i),
            ])->id;
        }

        $expected = [$products['0'], $products['0 Series'], $products['Model 0']];

        $response = $this->getJson('/api/v1/public/products?search=0&limit=16')->assertOk();
        $this->assertSame($expected, $response->json('data.*.id'));
        $response->assertJsonPath('meta.total_count', 3);
        $this->assertSame($expected, $this->traverse('/api/v1/public/products?search=0&limit=2'));
    }

    public function test_whitespace_only_search_is_no_search(): void
    {
        $this->productFixture();
        $blank = '?search='.urlencode('   ');

        $plain = $this->getJson('/api/v1/public/products?limit=16')->assertOk();
        $spaces = $this->getJson("/api/v1/public/products{$blank}&limit=16")->assertOk();
        $this->assertSame($plain->json('data.*.id'), $spaces->json('data.*.id'));
        $this->assertSame($plain->json('meta.total_count'), $spaces->json('meta.total_count'));
        $this->assertSame(Product::count(), $spaces->json('meta.total_count'));

        // A no-search cursor stays valid with a blank term (same ordering columns).
        $this->getJson("/api/v1/public/products{$blank}&limit=2")->assertOk();
        $next = $this->getJson('/api/v1/public/products?limit=2')->assertOk();
        $this->getJson("/api/v1/public/products{$blank}&limit=2&cursor={$next->json('meta.next_cursor')}&featured_reference_time={$next->json('meta.featured_reference_time')}")->assertOk();

        $this->assertSame($this->ids('/api/v1/public/suppliers?limit=16'), $this->ids("/api/v1/public/suppliers{$blank}&limit=16"));
        $this->assertSame($this->ids('/api/v1/public/categories?limit=16'), $this->ids("/api/v1/public/categories{$blank}&limit=16"));
    }

    public function test_arabic_search_terms_rank_like_latin_terms(): void
    {
        $neutralSupplier = Supplier::factory()->create(['name' => 'معرض محايد', 'manager' => 'مدير']);
        $neutral = Category::factory()->create(['name' => 'طاولات', 'image' => 'categories/t.jpg']);
        $sets = Category::factory()->create(['name' => 'أطقم كنبة', 'image' => 'categories/s.jpg']);
        $world = Category::factory()->create(['name' => 'عالم الكنبة', 'image' => 'categories/w.jpg']);
        $modern = Category::factory()->create(['name' => 'مودرن', 'parent_id' => $world->id]);
        $sofaHouse = Supplier::factory()->create(['name' => 'بيت الكنبة', 'manager' => 'شخص']);
        $managed = Supplier::factory()->create(['name' => 'دلتا', 'manager' => 'أستاذ كنبة']);
        $p = [];
        $minutes = 0;

        foreach ([
            'exact' => ['كنبة', $neutral, $neutralSupplier],
            'prefix' => ['كنبة سرير', $neutral, $neutralSupplier],
            'contains' => ['ركنة كنبة', $neutral, $neutralSupplier],
            'category' => ['ألفا', $sets, $neutralSupplier],
            'parent' => ['بيتا', $modern, $neutralSupplier],
            'supplier' => ['جاما', $neutral, $sofaHouse],
            'manager' => ['إبسيلون', $neutral, $managed],
            'none' => ['كرسي', $neutral, $neutralSupplier],
        ] as $key => [$name, $category, $supplier]) {
            $p[$key] = Product::factory()->create([
                'name' => $name, 'category_id' => $category->id, 'supplier_id' => $supplier->id, 'created_at' => now()->subMinutes(100 - $minutes++),
            ])->id;
        }

        $term = urlencode('كنبة');
        $expected = array_map(fn ($key) => $p[$key], ['exact', 'prefix', 'contains', 'category', 'parent', 'supplier', 'manager']);

        $this->assertSame($expected, $this->ids("/api/v1/public/products?search={$term}&limit=16"));
        $this->assertSame($expected, $this->traverse("/api/v1/public/products?search={$term}&limit=3"));

        // Suppliers: name contains > manager > Category names through Products.
        $this->assertSame([$sofaHouse->id, $managed->id, $neutralSupplier->id], $this->ids("/api/v1/public/suppliers?search={$term}&limit=16"));

        // Categories: name contains (equal count => id DESC) > the Child matched through its Parent.
        $this->assertSame([$world->id, $sets->id, $modern->id], $this->ids("/api/v1/public/categories?search={$term}&limit=16"));
    }

    // ---------------------------------------------------------------- Categories

    /** @return array<string, Category> */
    private function categoryFixture(): array
    {
        $supplier = Supplier::factory()->create(['name' => 'Plain Store', 'manager' => 'Plain Manager']);
        $c = [];
        $c['lighting'] = Category::factory()->create(['name' => 'Lighting', 'image' => 'categories/l.jpg']);
        $c['lamp'] = Category::factory()->create(['name' => 'Lamp', 'parent_id' => $c['lighting']->id]);
        $c['bulbs'] = Category::factory()->create(['name' => 'Bulbs', 'parent_id' => $c['lighting']->id]);
        $c['shades'] = Category::factory()->create(['name' => 'Lamp Shades', 'image' => 'categories/s.jpg']);
        $c['covers'] = Category::factory()->create(['name' => 'Covers', 'parent_id' => $c['shades']->id]);
        $c['desk'] = Category::factory()->create(['name' => 'Desk lamp', 'image' => 'categories/d.jpg']);
        $c['floor'] = Category::factory()->create(['name' => 'Floor lamp', 'image' => 'categories/f.jpg']);
        $c['chairs'] = Category::factory()->create(['name' => 'Chairs', 'image' => 'categories/c.jpg']);

        // Products per Category (direct). Effective counts: lighting 3, shades 1, desk 2, floor 2.
        foreach (['lamp' => 1, 'bulbs' => 2, 'covers' => 1, 'desk' => 2, 'floor' => 2, 'chairs' => 1] as $key => $count) {
            Product::factory()->count($count)->create(['supplier_id' => $supplier->id, 'category_id' => $c[$key]->id, 'name' => 'Item']);
        }

        $c['supplier'] = $supplier;

        return $c;
    }

    public function test_category_search_ranks_name_tiers_then_related_names(): void
    {
        $c = $this->categoryFixture();

        // lamp (exact), shades (prefix), floor + desk (contains, equal count => id DESC),
        // then related matches by effective count: lighting (via Child), covers (via Parent).
        $expected = array_map(fn ($key) => $c[$key]->id, ['lamp', 'shades', 'floor', 'desk', 'lighting', 'covers']);

        $response = $this->getJson('/api/v1/public/categories?search=lamp&limit=16')->assertOk();
        $this->assertSame($expected, $response->json('data.*.id'));
        $response->assertJsonPath('meta.total_count', 6)->assertJsonMissingPath('data.0.search_relevance');
        $this->assertSame($expected, $this->ids('/api/v1/public/categories?search=lamp&paginate=0&limit=16'));
        $this->assertSame($expected, $this->traverse('/api/v1/public/categories?search=lamp&limit=4'));

        $this->assertSame(
            array_map(fn ($key) => $c[$key]->id, ['shades', 'floor', 'desk', 'lighting']),
            $this->ids('/api/v1/public/categories?search=lamp&parent_only=1&limit=16')
        );

        // No term: the existing effective-count order.
        $this->assertSame($c['lighting']->id, $this->ids('/api/v1/public/categories?parent_only=1&limit=16')[0]);
    }

    public function test_category_search_on_children_and_supplier_categories(): void
    {
        $c = $this->categoryFixture();

        $this->assertSame([$c['lamp']->id], $this->ids("/api/v1/public/categories/{$c['lighting']->id}/children?search=lamp"));
        $this->assertSame([$c['covers']->id], $this->ids("/api/v1/public/categories/{$c['shades']->id}/children?search=lamp"));

        // Supplier categories are Parents only.
        $this->assertSame(
            array_map(fn ($key) => $c[$key]->id, ['shades', 'floor', 'desk', 'lighting']),
            $this->ids("/api/v1/public/suppliers/{$c['supplier']->id}/categories?search=lamp&limit=16")
        );
    }

    public function test_category_search_treats_wildcards_literally(): void
    {
        $supplier = Supplier::factory()->create();
        $exact = Category::factory()->create(['name' => '50%', 'image' => 'categories/a.jpg']);
        $contains = Category::factory()->create(['name' => 'Up to 50% off', 'image' => 'categories/b.jpg']);
        $other = Category::factory()->create(['name' => '500 items', 'image' => 'categories/c.jpg']);

        foreach ([$exact, $contains, $other] as $category) {
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'name' => 'Item']);
        }
        Product::factory()->count(2)->create(['supplier_id' => $supplier->id, 'category_id' => $contains->id, 'name' => 'Item']);

        // Relevance beats the higher count; `%` is literal.
        $this->assertSame([$exact->id, $contains->id], $this->ids('/api/v1/public/categories?search='.urlencode('50%')));
    }
}
