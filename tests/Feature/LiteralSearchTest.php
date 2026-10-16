<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Support\LikeSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * User-entered `%`, `_` and the escape character `!` are searched literally (never as LIKE
 * wildcards) on every Product / Supplier / Category search, without changing searched fields.
 */
class LiteralSearchTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supplier = Supplier::factory()->create(['name' => 'Plain Supplier', 'manager' => 'Plain Manager']);
        $this->category = Category::factory()->create(['name' => 'Plain Category', 'image' => 'categories/c.jpg']);
    }

    private function ids(string $uri, array $headers = []): array
    {
        return collect($this->withHeaders($headers)->getJson($uri)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    }

    private function adminHeaders(): array
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function product(string $name): int
    {
        return Product::factory()->create(['name' => $name, 'supplier_id' => $this->supplier->id, 'category_id' => $this->category->id])->id;
    }

    public function test_pattern_escapes_wildcards_and_the_escape_character(): void
    {
        $this->assertSame('%100!% a!_b !!%', LikeSearch::containsPattern('100% a_b !'));
        $this->assertSame('%%', LikeSearch::containsPattern(null));
    }

    public function test_product_search_treats_percent_underscore_and_escape_literally(): void
    {
        $percent = $this->product('Sofa 100% Cotton');
        $underscore = $this->product('Table_Top');
        $lookalike = $this->product('TableXTop');
        $bang = $this->product('Wow! Chair');
        $plain = $this->product('Armchair');

        $search = fn (string $term, array $headers = [], string $prefix = 'public') => $this->ids("/api/v1/{$prefix}/products?paginate=0&limit=16&search=".rawurlencode($term), $headers);

        $this->assertSame([$percent], $search('%'));
        $this->assertSame([$underscore], $search('_'));
        $this->assertSame([$underscore], $search('Table_Top'));
        $this->assertSame([$bang], $search('!'));
        $this->assertSame([$percent], $search('100%'));
        $this->assertSame([], $search('%%'));

        // Normal substring search is unchanged.
        $this->assertSame([$underscore, $lookalike], $search('Table'));
        $this->assertSame([$bang, $plain], $search('chair'));

        // Admin and Trashed contexts share the same search implementation.
        $headers = $this->adminHeaders();
        $this->assertSame([$percent], $search('%', $headers, 'admin'));
        $this->assertSame([$underscore], $search('_', $headers, 'admin'));
        $this->assertSame([], $this->ids('/api/v1/admin/products/trashed?paginate=0&search='.rawurlencode('%'), $headers));
    }

    public function test_product_search_on_related_supplier_and_category_names_is_literal(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Deals 50% Off', 'manager' => 'Mr_X']);
        $parent = Category::factory()->create(['name' => 'Home_Office', 'image' => 'categories/p.jpg']);
        $child = Category::factory()->create(['name' => 'Desks', 'parent_id' => $parent->id]);
        $related = Product::factory()->create(['name' => 'Desk', 'supplier_id' => $supplier->id, 'category_id' => $child->id])->id;
        $this->product('Unrelated');

        $search = fn (string $term) => $this->ids('/api/v1/public/products?paginate=0&limit=16&search='.rawurlencode($term));

        $this->assertSame([$related], $search('%'));        // Supplier name
        $this->assertSame([$related], $search('Mr_'));      // Supplier manager
        $this->assertSame([$related], $search('Home_'));    // Parent Category name
        $this->assertSame([$related], $search('_'));
    }

    public function test_supplier_search_treats_wildcards_literally(): void
    {
        $percent = Supplier::factory()->create(['name' => '100% Wood', 'manager' => 'Ali'])->id;
        $underscore = Supplier::factory()->create(['name' => 'Oak', 'manager' => 'Sara_Ahmed'])->id;
        Supplier::factory()->create(['name' => 'SaraXAhmed Co', 'manager' => 'Omar']);

        $byCategory = Supplier::factory()->create(['name' => 'Via Category', 'manager' => 'Hana'])->id;
        $category = Category::factory()->create(['name' => 'Kids_Rooms', 'image' => 'categories/k.jpg']);
        Product::factory()->create(['supplier_id' => $byCategory, 'category_id' => $category->id]);

        $search = fn (string $term, string $prefix = 'public', array $headers = []) => $this->ids("/api/v1/{$prefix}/suppliers?paginate=0&limit=16&search=".rawurlencode($term), $headers);

        $this->assertSame([$percent], $search('%'));
        $this->assertSame([$underscore, $byCategory], $search('_'));
        $this->assertSame([$underscore], $search('Sara_'));
        $this->assertSame([$byCategory], $search('Kids_'));
        $this->assertSame([], $search('!'));

        $this->assertSame([$percent], $search('%', 'admin', $this->adminHeaders()));
    }

    public function test_category_search_treats_wildcards_literally(): void
    {
        $percent = Category::factory()->create(['name' => 'Sale 30%', 'image' => 'categories/a.jpg'])->id;
        $parent = Category::factory()->create(['name' => 'Living_Room', 'image' => 'categories/b.jpg'])->id;
        $child = Category::factory()->create(['name' => 'Sofas', 'parent_id' => $parent])->id;
        Category::factory()->create(['name' => 'LivingXRoom', 'image' => 'categories/x.jpg']);

        $search = fn (string $term, string $prefix = 'public', array $headers = []) => $this->ids("/api/v1/{$prefix}/categories?paginate=0&limit=16&search=".rawurlencode($term), $headers);

        $this->assertSame([$percent], $search('%', 'admin', $this->adminHeaders()));
        // Own name match on the Parent; its Child matches through the Parent name.
        $this->assertSame([$parent, $child], $search('Living_', 'admin', $this->adminHeaders()));
        $this->assertSame([$parent, $child], $search('_', 'admin', $this->adminHeaders()));
        $this->assertSame([], $search('!', 'admin', $this->adminHeaders()));

        // Public uses the same search over non-empty Categories only.
        $this->assertSame([], $search('%'));
        Product::factory()->create(['category_id' => $percent]);
        $this->assertSame([$percent], $search('%'));
    }
}
