<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Public Supplier index ordering (publicly eligible products_count DESC, created_at DESC,
 * id DESC), the optional verified=1 filter and the cursor check for that ordering.
 */
class PublicSupplierOrderingTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/public/suppliers';

    /** @var array<string, Supplier> */
    private array $suppliers = [];

    private Category $parent;

    private Category $child;

    private Category $other;

    /**
     * Expected public order: A(3) D(2) C(2) B(1) E(0) F(0); hidden G is never public.
     * C and D share created_at (D has the greater id); E and F have no eligible Products.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->parent = Category::factory()->create(['name' => 'Parent', 'is_visible' => true]);
        $this->child = Category::factory()->create(['name' => 'Child', 'is_visible' => true, 'parent_id' => $this->parent->id]);
        $this->other = Category::factory()->create(['name' => 'Other', 'is_visible' => true]);

        $hiddenCategory = Category::factory()->create(['name' => 'Hidden', 'is_visible' => false]);
        $hiddenParent = Category::factory()->create(['name' => 'Hidden Parent', 'is_visible' => false]);
        $childOfHiddenParent = Category::factory()->create(['name' => 'Orphan', 'is_visible' => true, 'parent_id' => $hiddenParent->id]);
        $deletedCategory = Category::factory()->create(['name' => 'Deleted', 'is_visible' => true]);
        Category::whereKey($deletedCategory->id)->update(['deleted_at' => now()]);

        $this->suppliers['A'] = $this->supplier('A', false, '2026-01-01 10:00:00');
        $this->suppliers['B'] = $this->supplier('B', true, '2026-05-01 10:00:00');
        $this->suppliers['C'] = $this->supplier('C', true, '2026-03-01 10:00:00');
        $this->suppliers['D'] = $this->supplier('D', false, '2026-03-01 10:00:00');
        $this->suppliers['E'] = $this->supplier('E', true, '2026-06-01 10:00:00');
        $this->suppliers['F'] = $this->supplier('F', false, '2026-02-01 10:00:00');
        $this->suppliers['G'] = $this->supplier('G', true, '2026-04-01 10:00:00', ['is_visible' => false]);

        $this->products('A', $this->parent, 3);
        $this->products('D', $this->child, 2);
        $this->products('C', $this->other, 2);
        $this->products('G', $this->parent, 5);

        // B: one eligible Product; every other Product is not publicly eligible.
        $this->products('B', $this->other, 1);
        $this->products('B', $this->other, 2, ['is_visible' => false]);
        $deleted = $this->products('B', $this->other, 1);
        Product::whereKey($deleted[0]->id)->update(['deleted_at' => now()]);
        $this->products('B', $hiddenCategory, 1);
        $this->products('B', $childOfHiddenParent, 1);
        $this->products('B', $deletedCategory, 1);
    }

    private function supplier(string $key, bool $verified, string $createdAt, array $overrides = []): Supplier
    {
        return Supplier::factory()->create(array_merge([
            'name' => "Supplier {$key}",
            'manager' => "Manager {$key}",
            'is_visible' => true,
            'is_verified' => $verified,
            'created_at' => $createdAt,
        ], $overrides));
    }

    /**
     * @return array<int, Product>
     */
    private function products(string $supplier, Category $category, int $count, array $overrides = []): array
    {
        return Product::factory()->count($count)->create(array_merge([
            'name' => 'Item',
            'supplier_id' => $this->suppliers[$supplier]->id,
            'category_id' => $category->id,
            'is_visible' => true,
        ], $overrides))->all();
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<int, int>
     */
    private function ids(array $keys): array
    {
        return array_map(fn (string $key) => $this->suppliers[$key]->id, $keys);
    }

    private function adminHeaders(): array
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    // ---------------------------------------------------------------- Ordering

    public function test_public_order_is_eligible_count_then_created_at_then_id(): void
    {
        $response = $this->getJson(self::URL.'?limit=16')->assertOk();

        $this->assertSame($this->ids(['A', 'D', 'C', 'B', 'E', 'F']), $response->json('data.*.id'));
        $this->assertSame([3, 2, 2, 1, 0, 0], $response->json('data.*.products_count'));
        $response->assertJsonPath('meta.count', 6)->assertJsonPath('meta.total_count', 6);
    }

    public function test_verification_does_not_affect_the_order(): void
    {
        $ids = $this->getJson(self::URL.'?limit=16')->assertOk()->json('data.*.id');

        // Unverified A (3) precedes verified B (1); verified E (newest) is not first.
        $this->assertLessThan(array_search($this->suppliers['B']->id, $ids), array_search($this->suppliers['A']->id, $ids));
        $this->assertNotSame($this->suppliers['E']->id, $ids[0]);
    }

    public function test_equal_counts_and_timestamps_fall_back_to_id_desc(): void
    {
        $twin = $this->supplier('Twin', false, '2026-03-01 10:00:00');
        Product::factory()->count(2)->create(['supplier_id' => $twin->id, 'category_id' => $this->other->id, 'is_visible' => true]);
        $this->suppliers['Twin'] = $twin;

        $ids = $this->getJson(self::URL.'?limit=16')->assertOk()->json('data.*.id');

        $this->assertSame($this->ids(['A', 'Twin', 'D', 'C', 'B', 'E', 'F']), $ids);
    }

    public function test_paginate_zero_uses_the_same_order(): void
    {
        $response = $this->getJson(self::URL.'?paginate=0&limit=16')->assertOk();

        $this->assertSame($this->ids(['A', 'D', 'C', 'B', 'E', 'F']), $response->json('data.*.id'));
        $this->assertTrue(array_is_list($response->json('data')));
        $response->assertJsonPath('meta.total_count', 6);
    }

    // ---------------------------------------------------------------- Cursor

    public function test_cursor_traversal_visits_every_supplier_once_in_both_directions(): void
    {
        $expected = $this->ids(['A', 'D', 'C', 'B', 'E', 'F']);
        $forward = [];
        $url = self::URL.'?limit=1';

        foreach ($expected as $ignored) {
            $response = $this->getJson($url)->assertOk();
            $forward[] = $response->json('data.0.id');
            $response->assertJsonPath('meta.total_count', 6);
            $url = self::URL.'?limit=1&cursor='.$response->json('meta.next_cursor');
        }

        $this->assertSame($expected, $forward);
        $this->assertNull($response->json('meta.next_cursor'));

        $backward = [$response->json('data.0.id')];

        while ($cursor = $response->json('meta.prev_cursor')) {
            $response = $this->getJson(self::URL."?limit=1&cursor={$cursor}")->assertOk();
            $backward[] = $response->json('data.0.id');
        }

        $this->assertSame(array_reverse($expected), $backward);
    }

    public function test_cursor_pages_of_two_keep_the_order_with_ties(): void
    {
        $first = $this->getJson(self::URL.'?limit=4')->assertOk();
        $second = $this->getJson(self::URL.'?limit=4&cursor='.$first->json('meta.next_cursor'))->assertOk();

        $this->assertSame($this->ids(['A', 'D', 'C', 'B']), $first->json('data.*.id'));
        $this->assertSame($this->ids(['E', 'F']), $second->json('data.*.id'));
        $this->assertNull($second->json('meta.next_cursor'));
    }

    public function test_legacy_verified_first_cursor_is_rejected_with_422(): void
    {
        $legacy = (new Cursor(['is_verified' => 1, 'created_at' => '2026-05-01 10:00:00', 'id' => $this->suppliers['B']->id]))->encode();

        $this->getJson(self::URL."?cursor={$legacy}")
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('cursor')
            ->assertJsonPath('errors.code', 'INVALID_CURSOR');
    }

    public function test_cursor_with_a_non_scalar_ordering_value_is_rejected_with_422(): void
    {
        $cursor = (new Cursor(['products_count' => 1, 'created_at' => null, 'id' => 1]))->encode();

        $this->getJson(self::URL."?cursor={$cursor}")->assertStatus(422)->assertJsonValidationErrors('cursor')
            ->assertJsonPath('errors.code', 'INVALID_CURSOR');
    }

    public function test_undecodable_cursor_keeps_returning_the_first_page(): void
    {
        $response = $this->getJson(self::URL.'?limit=16&cursor=not-a-cursor')->assertOk();

        $this->assertSame($this->ids(['A', 'D', 'C', 'B', 'E', 'F']), $response->json('data.*.id'));
    }

    // ---------------------------------------------------------------- Verified filter

    public function test_verified_one_returns_only_verified_suppliers_in_the_same_order(): void
    {
        $response = $this->getJson(self::URL.'?verified=1&limit=16')->assertOk();

        $this->assertSame($this->ids(['C', 'B', 'E']), $response->json('data.*.id'));
        $this->assertSame([2, 1, 0], $response->json('data.*.products_count'));
        $response->assertJsonPath('meta.total_count', 3)->assertJsonPath('meta.count', 3);
    }

    public function test_verified_zero_and_omitted_apply_no_filter(): void
    {
        $expected = $this->ids(['A', 'D', 'C', 'B', 'E', 'F']);

        $this->assertSame($expected, $this->getJson(self::URL.'?verified=0&limit=16')->assertOk()->json('data.*.id'));
        $this->assertSame($expected, $this->getJson(self::URL.'?limit=16')->assertOk()->json('data.*.id'));
        $this->getJson(self::URL.'?verified=0')->assertJsonPath('meta.total_count', 6);
    }

    public function test_invalid_verified_value_is_rejected_with_422(): void
    {
        $this->getJson(self::URL.'?verified=yes')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('verified');
    }

    public function test_verified_filter_is_kept_across_cursor_pages(): void
    {
        $first = $this->getJson(self::URL.'?verified=1&limit=2')->assertOk();
        $next = $first->json('meta.next_cursor');
        $second = $this->getJson(self::URL."?verified=1&limit=2&cursor={$next}")->assertOk();

        $this->assertSame($this->ids(['C', 'B']), $first->json('data.*.id'));
        $this->assertSame($this->ids(['E']), $second->json('data.*.id'));
        $second->assertJsonPath('meta.total_count', 3);
    }

    // ---------------------------------------------------------------- Other filters

    public function test_search_keeps_the_public_order(): void
    {
        $response = $this->getJson(self::URL.'?search=Supplier&verified=1&limit=16')->assertOk();
        $this->assertSame($this->ids(['C', 'B', 'E']), $response->json('data.*.id'));

        $response = $this->getJson(self::URL.'?search=Manager D&limit=16')->assertOk();
        $this->assertSame($this->ids(['D']), $response->json('data.*.id'));
    }

    public function test_category_filter_keeps_the_order_and_full_counts(): void
    {
        $response = $this->getJson(self::URL."?category_ids[]={$this->parent->id}&limit=16")->assertOk();

        // Parent expands to its Child: A (on Parent) and D (on Child).
        $this->assertSame($this->ids(['A', 'D']), $response->json('data.*.id'));
        $this->assertSame([3, 2], $response->json('data.*.products_count'));
        $response->assertJsonPath('meta.total_count', 2);

        $response = $this->getJson(self::URL."?category_ids[]={$this->other->id}&verified=1&limit=16")->assertOk();
        $this->assertSame($this->ids(['C', 'B']), $response->json('data.*.id'));
        $response->assertJsonPath('meta.total_count', 2);
    }

    // ---------------------------------------------------------------- Includes / queries

    public function test_includes_keep_working_with_the_wrapped_query(): void
    {
        $response = $this->getJson(self::URL.'?includes[]=products&includes[]=categories&products_limit=2&limit=16')->assertOk();

        $this->assertSame($this->ids(['A', 'D', 'C', 'B', 'E', 'F']), $response->json('data.*.id'));
        $this->assertCount(2, $response->json('data.0.products'));
        $this->assertSame([], $response->json('data.4.products'));
        $this->assertSame($this->parent->id, $response->json('data.0.categories.0.id'));
        $this->assertSame($this->parent->id, $response->json('data.1.categories.0.id'));
        $this->assertSame(1, $response->json('data.0.parent_categories_count'));
        $this->assertArrayHasKey('phone', $response->json('data.0'));
    }

    public function test_query_count_does_not_grow_with_the_number_of_suppliers(): void
    {
        $url = self::URL.'?includes[]=products&includes[]=categories&limit=16';

        DB::enableQueryLog();
        $this->getJson($url)->assertOk();
        $before = count(DB::getQueryLog());

        foreach (range(1, 5) as $i) {
            $this->suppliers["X{$i}"] = $this->supplier("X{$i}", true, '2026-07-01 10:00:00');
            $this->products("X{$i}", $this->other, 1);
        }

        DB::flushQueryLog();
        $response = $this->getJson($url)->assertOk();
        $after = count(DB::getQueryLog());

        $this->assertSame(11, $response->json('meta.count'));
        $this->assertSame($before, $after);
    }

    // ---------------------------------------------------------------- Admin

    public function test_admin_order_is_unchanged_and_verified_has_three_states(): void
    {
        $expected = $this->ids(['E', 'B', 'G', 'D', 'C', 'F', 'A']);
        $headers = $this->adminHeaders();

        $this->assertSame($expected, $this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?limit=16')->assertOk()->json('data.*.id'));
        $this->assertSame($expected, $this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?limit=16&verified=')->assertOk()->json('data.*.id'));

        // Admin verified filter: 1 => verified only, 0 => unverified only (same order).
        $verified = collect($expected)->filter(fn ($id) => Supplier::find($id)->is_verified)->values()->all();
        $unverified = collect($expected)->reject(fn ($id) => Supplier::find($id)->is_verified)->values()->all();
        $this->assertNotEmpty($verified);
        $this->assertNotEmpty($unverified);
        $this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?limit=16&verified=1')->assertOk()
            ->assertJsonPath('data.*.id', $verified)->assertJsonPath('meta.total_count', count($verified));
        $this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?limit=16&verified=0')->assertOk()
            ->assertJsonPath('data.*.id', $unverified)->assertJsonPath('meta.total_count', count($unverified));
        $this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?verified=yes')->assertStatus(422)->assertJsonValidationErrors('verified');

        $first = $this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?limit=4')->assertOk();
        $second = $this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?limit=4&cursor='.$first->json('meta.next_cursor'))->assertOk();
        $this->assertSame($expected, array_merge($first->json('data.*.id'), $second->json('data.*.id')));
    }
}
