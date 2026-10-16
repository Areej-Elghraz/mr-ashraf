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
 * Admin active Category collections are explicitly ordered by id ASC (cursor and paginate=0);
 * Public and Trashed ordering are unchanged.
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

    public function test_admin_index_is_id_ascending_for_paginate_zero_and_cursor_traversal(): void
    {
        $categories = Category::factory()->count(6)->create(['image' => 'categories/c.jpg']);
        // Product counts must not influence the Admin order.
        Product::factory()->count(3)->create(['category_id' => $categories->last()->id]);
        $expected = $categories->modelKeys();
        sort($expected);

        $this->assertSame($expected, $this->adminIds('/api/v1/admin/categories?paginate=0&limit=16'));

        $first = $this->withHeaders($this->headers)->getJson('/api/v1/admin/categories?limit=4')->assertOk();
        $cursor = $first->json('meta.next_cursor');
        $this->assertNotNull($cursor);
        $second = $this->adminIds("/api/v1/admin/categories?limit=4&cursor={$cursor}");

        $this->assertSame($expected, array_merge(collect($first->json('data'))->pluck('id')->all(), $second));
    }

    public function test_admin_index_query_has_an_explicit_id_ascending_order(): void
    {
        Category::factory()->count(2)->create(['image' => 'categories/c.jpg']);

        DB::enableQueryLog();
        $this->adminIds('/api/v1/admin/categories?paginate=0');
        $select = collect(DB::getQueryLog())->pluck('query')
            ->first(fn ($sql) => str_starts_with($sql, 'select "categories".*') || str_starts_with($sql, 'select * from "categories"'));

        $this->assertNotNull($select);
        $this->assertStringContainsString('order by "categories"."id" asc', $select);
    }

    public function test_admin_children_are_id_ascending(): void
    {
        $parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $children = Category::factory()->count(5)->create(['parent_id' => $parent->id]);
        Product::factory()->count(2)->create(['category_id' => $children->first()->id]);
        $expected = $children->modelKeys();
        sort($expected);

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
