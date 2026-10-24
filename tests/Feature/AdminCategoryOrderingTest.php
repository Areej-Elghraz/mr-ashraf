<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Admin active Category collections are ordered newest first (created_at DESC, id DESC) for
 * cursor and paginate=0, also for /children; Public ordering is unchanged.
 */
class AdminCategoryOrderingTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function adminIds(string $uri): array
    {
        return collect($this->withHeaders($this->headers)->getJson($uri)->assertOk()->json('data'))->pluck('id')->all();
    }

    /**
     * Categories whose creation order differs from their id order (two share a created_at, so
     * id DESC breaks the tie). Returns the expected newest-first ids.
     */
    private function shuffledCategories(array $attributes = []): array
    {
        $rows = [];
        foreach ([3, 0, 5, 1, 1, 4] as $daysAgo) {
            $rows[] = Category::factory()->create($attributes + ['image' => 'categories/c.jpg', 'created_at' => now()->subDays($daysAgo)->startOfSecond()]);
        }

        return collect($rows)->sortBy([['created_at', 'desc'], ['id', 'desc']])->pluck('id')->values()->all();
    }

    public function test_admin_index_is_newest_first_for_paginate_zero_and_cursor_traversal(): void
    {
        $expected = $this->shuffledCategories();
        // Product counts must not influence the Admin order.
        Product::factory()->count(3)->create(['category_id' => end($expected)]);

        $this->assertSame($expected, $this->adminIds('/api/v1/admin/categories?paginate=0&limit=16'));

        $first = $this->withHeaders($this->headers)->getJson('/api/v1/admin/categories?limit=4')->assertOk();
        $cursor = $first->json('meta.next_cursor');
        $this->assertNotNull($cursor);
        $second = $this->adminIds("/api/v1/admin/categories?limit=4&cursor={$cursor}");

        $this->assertSame($expected, array_merge(collect($first->json('data'))->pluck('id')->all(), $second));
    }

    public function test_admin_index_query_has_an_explicit_newest_first_order(): void
    {
        Category::factory()->count(2)->create(['image' => 'categories/c.jpg']);

        DB::enableQueryLog();
        $this->adminIds('/api/v1/admin/categories?paginate=0');
        // Identifier quoting differs (SQLite "x", MariaDB `x`); compare in one form.
        $select = collect(DB::getQueryLog())->pluck('query')
            ->map(fn ($sql) => str_replace('`', '"', $sql))
            ->first(fn ($sql) => str_starts_with($sql, 'select "categories".*') || str_starts_with($sql, 'select * from "categories"'));

        $this->assertNotNull($select);
        $this->assertStringContainsString('order by "categories"."created_at" desc, "categories"."id" desc', $select);
    }

    public function test_admin_children_are_newest_first(): void
    {
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $expected = $this->shuffledCategories(['parent_id' => $parent->id]);
        Product::factory()->count(2)->create(['category_id' => $expected[0]]);

        $this->assertSame($expected, $this->adminIds("/api/v1/admin/categories/{$parent->id}/children?paginate=0&limit=16"));
    }

    public function test_public_ordering_is_unchanged(): void
    {
        [$a, $b, $c] = Category::factory()->count(3)->create(['image' => 'categories/c.jpg'])->all();
        Product::factory()->count(2)->create(['category_id' => $a->id]);
        Product::factory()->count(1)->create(['category_id' => $c->id]);

        $ids = collect($this->getJson('/api/v1/public/categories?paginate=0&limit=16')->assertOk()->json('data'))->pluck('id')->all();

        // effective public product count DESC, then id DESC; the empty $b is not public.
        $this->assertSame([$a->id, $c->id], $ids);
        unset($b);
    }

    public function test_trashed_ordering_is_unchanged(): void
    {
        $service = app(CategoryService::class);
        [$first, $second] = Category::factory()->count(2)->create(['image' => 'categories/c.jpg'])->all();

        $this->travelTo(now()->subHour());
        $service->softDeleteCategory($second);
        $this->travelBack();
        $service->softDeleteCategory($first);

        // deleted_at DESC, then id DESC
        $this->assertSame([$first->id, $second->id], $this->adminIds('/api/v1/admin/categories/trashed?paginate=0&limit=16'));
    }
}
