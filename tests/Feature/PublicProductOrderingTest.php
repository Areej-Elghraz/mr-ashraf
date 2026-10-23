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
 * Every public Product collection orders by created_at DESC, id DESC (Featured does not lead);
 * Featured / New filters keep their sets; Admin keeps currently Featured first.
 */
class PublicProductOrderingTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Category $parent;

    private Category $child;

    private Category $other;

    /** @var array<string, Product> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();

        $this->supplier = Supplier::factory()->create();
        $this->parent = Category::factory()->create(['image' => 'categories/p.jpg']);
        $this->child = Category::factory()->create(['parent_id' => $this->parent->id]);
        $this->other = Category::factory()->create(['image' => 'categories/o.jpg']);
        $featured = ['featured_from' => now()->subDay(), 'featured_until' => now()->addDay()];

        // key => [hours since creation, Category, Featured?]
        foreach ([
            'newest' => [1, $this->parent, false],
            'twinA' => [3, $this->child, false],
            'twinB' => [3, $this->parent, false],   // same created_at as twinA, higher id
            'featuredMid' => [10, $this->child, true],
            'otherCatNew' => [20, $this->other, false],
            'older' => [5 * 24, $this->parent, false],
            'featuredOld' => [10 * 24, $this->parent, true],
            'otherCatOld' => [12 * 24, $this->other, true],
        ] as $key => [$hours, $category, $isFeatured]) {
            $at = now()->subHours($hours);
            $this->p[$key] = Product::factory()->create([
                'supplier_id' => $this->supplier->id,
                'category_id' => $category->id,
                'created_at' => $at,
                'new_started_at' => $at,
            ] + ($isFeatured ? $featured : []));
        }
    }

    private function idsOf(string ...$keys): array
    {
        return array_map(fn ($key) => $this->p[$key]->id, $keys);
    }

    private function ids(string $uri, array $headers = []): array
    {
        return collect($this->withHeaders($headers)->getJson($uri)->assertOk()->json('data'))->pluck('id')->all();
    }

    private function adminHeaders(): array
    {
        return ['Authorization' => 'Bearer '.User::factory()->create()->createToken('admin', ['access'])->plainTextToken];
    }

    private function allNewestFirst(): array
    {
        return $this->idsOf('newest', 'twinB', 'twinA', 'featuredMid', 'otherCatNew', 'older', 'featuredOld', 'otherCatOld');
    }

    public function test_main_and_filtered_listings_are_newest_first(): void
    {
        $this->assertSame($this->allNewestFirst(), $this->ids('/api/v1/public/products?limit=16'));
        $this->assertSame($this->allNewestFirst(), $this->ids('/api/v1/public/products?paginate=0&limit=16'));

        // Parent expands to its Children; a Child is that Child only.
        $this->assertSame(
            $this->idsOf('newest', 'twinB', 'twinA', 'featuredMid', 'older', 'featuredOld'),
            $this->ids("/api/v1/public/products?category_ids[]={$this->parent->id}&limit=16")
        );
        $this->assertSame($this->idsOf('twinA', 'featuredMid'), $this->ids("/api/v1/public/products?category_ids[]={$this->child->id}&limit=16"));
        $this->assertSame($this->allNewestFirst(), $this->ids("/api/v1/public/products?supplier_ids[]={$this->supplier->id}&limit=16"));
        $this->assertSame($this->allNewestFirst(), $this->ids("/api/v1/public/suppliers/{$this->supplier->id}/products?limit=16"));
    }

    public function test_featured_products_do_not_lead_and_filters_keep_their_sets(): void
    {
        $response = $this->getJson('/api/v1/public/products?limit=16')->assertOk();
        $this->assertFalse($response->json('data.0.is_featured'));
        $this->assertSame(
            $this->idsOf('featuredMid', 'featuredOld', 'otherCatOld'),
            collect($response->json('data'))->where('is_featured', true)->pluck('id')->values()->all()
        );

        // featured=1: only currently Featured, newest first; featured=0: the rest.
        $this->assertSame($this->idsOf('featuredMid', 'featuredOld', 'otherCatOld'), $this->ids('/api/v1/public/products?featured=1&limit=16'));
        $this->assertSame($this->idsOf('newest', 'twinB', 'twinA', 'otherCatNew', 'older'), $this->ids('/api/v1/public/products?featured=0&limit=16'));

        // new=1 (72 h window on new_started_at), newest first by created_at.
        $this->assertSame($this->idsOf('newest', 'twinB', 'twinA', 'featuredMid', 'otherCatNew'), $this->ids('/api/v1/public/products?new=1&limit=16'));
        $this->assertSame($this->idsOf('featuredMid'), $this->ids('/api/v1/public/products?new=1&featured=1&limit=16'));
        $this->assertSame($this->idsOf('older', 'featuredOld', 'otherCatOld'), $this->ids('/api/v1/public/products?new=0&limit=16'));
    }

    public function test_restarted_new_window_does_not_move_the_product(): void
    {
        $this->p['older']->forceFill(['new_started_at' => now()->subHour()])->save();

        $this->assertSame(
            $this->idsOf('newest', 'twinB', 'twinA', 'featuredMid', 'otherCatNew', 'older'),
            $this->ids('/api/v1/public/products?new=1&limit=16')
        );
        $this->assertSame($this->allNewestFirst(), $this->ids('/api/v1/public/products?limit=16'));
    }

    public function test_equal_timestamps_break_ties_by_id_desc(): void
    {
        $this->assertSame($this->p['twinA']->created_at->toDateTimeString(), $this->p['twinB']->created_at->toDateTimeString());
        $this->assertGreaterThan($this->p['twinA']->id, $this->p['twinB']->id);

        $ids = $this->ids('/api/v1/public/products?limit=16');
        $this->assertLessThan(array_search($this->p['twinA']->id, $ids, true), array_search($this->p['twinB']->id, $ids, true));
    }

    public function test_similar_and_supplier_other_products_are_newest_first(): void
    {
        // Similar: same Category (parent), excluding the Product itself.
        $this->assertSame(
            $this->idsOf('newest', 'twinB', 'featuredOld'),
            $this->ids("/api/v1/public/products/{$this->p['older']->id}/similar-products?limit=16")
        );
        $this->assertSame(
            $this->idsOf('newest', 'twinB', 'featuredOld'),
            $this->ids("/api/v1/public/products/{$this->p['older']->id}/similar-products?paginate=0&limit=16")
        );

        // Supplier other: same Supplier, other Category.
        $this->assertSame(
            $this->idsOf('twinA', 'featuredMid', 'otherCatNew', 'otherCatOld'),
            $this->ids("/api/v1/public/products/{$this->p['older']->id}/supplier-other-products?limit=16")
        );
    }

    public function test_supplier_and_category_previews_are_newest_first(): void
    {
        $show = $this->getJson("/api/v1/public/suppliers/{$this->supplier->id}?includes[]=products&products_limit=5")->assertOk();
        $this->assertSame(array_slice($this->allNewestFirst(), 0, 5), collect($show->json('data.products'))->pluck('id')->all());

        $index = collect($this->getJson('/api/v1/public/suppliers?includes[]=products&products_limit=3')->assertOk()->json('data'))
            ->firstWhere('id', $this->supplier->id);
        $this->assertSame(array_slice($this->allNewestFirst(), 0, 3), collect($index['products'])->pluck('id')->all());

        // Parent preview = its direct Products + its Children's Products, newest first.
        $parentPreview = $this->getJson("/api/v1/public/categories/{$this->parent->id}?includes[]=products&products_limit=16")->assertOk();
        $this->assertSame(
            $this->idsOf('newest', 'twinB', 'twinA', 'featuredMid', 'older', 'featuredOld'),
            collect($parentPreview->json('data.products'))->pluck('id')->all()
        );
        $childPreview = $this->getJson("/api/v1/public/categories/{$this->child->id}?includes[]=products")->assertOk();
        $this->assertSame($this->idsOf('twinA', 'featuredMid'), collect($childPreview->json('data.products'))->pluck('id')->all());

        $categories = collect($this->getJson('/api/v1/public/categories?parent_only=1&includes[]=products&products_limit=2')->assertOk()->json('data'));
        $this->assertSame($this->idsOf('newest', 'twinB'), collect($categories->firstWhere('id', $this->parent->id)['products'])->pluck('id')->all());
        $this->assertSame($this->idsOf('otherCatNew', 'otherCatOld'), collect($categories->firstWhere('id', $this->other->id)['products'])->pluck('id')->all());

        // is_featured in previews is unchanged.
        $this->assertTrue(collect($parentPreview->json('data.products'))->firstWhere('id', $this->p['featuredOld']->id)['is_featured']);
    }

    public function test_admin_orders_are_newest_first_and_featured_does_not_lead(): void
    {
        $headers = $this->adminHeaders();
        $newestFirst = $this->allNewestFirst();

        $this->assertSame($newestFirst, $this->ids('/api/v1/admin/products?limit=16', $headers));
        $this->assertSame($newestFirst, $this->ids('/api/v1/admin/products?paginate=0&limit=16', $headers));

        $supplier = collect($this->withHeaders($headers)->getJson('/api/v1/admin/suppliers?includes[]=products&products_limit=3')->assertOk()->json('data'))
            ->firstWhere('id', $this->supplier->id);
        $this->assertSame(array_slice($newestFirst, 0, 3), collect($supplier['products'])->pluck('id')->all());

        $category = $this->withHeaders($headers)->getJson("/api/v1/admin/categories/{$this->parent->id}?includes[]=products&products_limit=16")->assertOk();
        $this->assertSame(
            $this->idsOf('newest', 'twinB', 'twinA', 'featuredMid', 'older', 'featuredOld'),
            collect($category->json('data.products'))->pluck('id')->all()
        );

        // is_featured is still serialized at the reference time.
        $featured = collect($this->withHeaders($headers)->getJson('/api/v1/admin/products?limit=16')->json('data'))->firstWhere('id', $this->p['featuredMid']->id);
        $this->assertTrue($featured['is_featured']);
    }

    public function test_cursor_traversal_is_complete_in_both_directions(): void
    {
        $pages = [];
        $response = $this->getJson('/api/v1/public/products?limit=3')->assertOk();
        $reference = $response->json('meta.featured_reference_time');
        $pages[] = $response;

        while ($next = $response->json('links.next')) {
            $response = $this->getJson($next)->assertOk();
            $this->assertSame($reference, $response->json('meta.featured_reference_time'));
            $pages[] = $response;
        }

        $forward = collect($pages)->flatMap(fn (TestResponse $page) => $page->json('data.*.id'))->all();
        $this->assertSame($this->allNewestFirst(), $forward);

        // Back from the last page with prev_cursor: the same pages in reverse.
        $backward = [];
        $response = end($pages);
        while ($previous = $response->json('meta.prev_cursor')) {
            $response = $this->getJson("/api/v1/public/products?limit=3&cursor={$previous}&featured_reference_time={$reference}")->assertOk();
            $backward = [...$response->json('data.*.id'), ...$backward];
        }

        $this->assertSame(array_slice($this->allNewestFirst(), 0, count($backward)), $backward);
        $this->assertSame(count($this->allNewestFirst()) - count(end($pages)->json('data')), count($backward));
    }

    public function test_featured_filter_cursor_traversal_keeps_its_set_when_a_product_expires_between_requests(): void
    {
        $this->p['featuredOld']->forceFill(['featured_until' => now()->addMinutes(30)])->save();
        $set = $this->idsOf('featuredMid', 'featuredOld', 'otherCatOld');

        $page1 = $this->getJson('/api/v1/public/products?featured=1&limit=1')->assertOk();
        $reference = $page1->json('meta.featured_reference_time');
        $this->assertSame([$this->p['featuredMid']->id], $page1->json('data.*.id'));
        $page1->assertJsonPath('meta.total_count', 3);

        // featuredOld's schedule ends on the wall clock; the traversal keeps its reference time.
        $this->travel(1)->hours();

        $pages = [$page1];
        while ($next = end($pages)->json('links.next')) {
            $pages[] = $this->getJson($next)->assertOk()->assertJsonPath('meta.featured_reference_time', $reference);
        }

        $this->assertCount(3, $pages);
        $this->assertSame($set, collect($pages)->flatMap(fn (TestResponse $page) => $page->json('data.*.id'))->all());
        foreach ($pages as $page) {
            $this->assertSame([true], $page->json('data.*.is_featured'));
        }

        // Backward over the same traversal.
        $previous = $this->getJson("/api/v1/public/products?featured=1&limit=1&cursor={$pages[2]->json('meta.prev_cursor')}&featured_reference_time={$reference}")->assertOk();
        $this->assertSame([$this->p['featuredOld']->id], $previous->json('data.*.id'));

        // A fresh traversal evaluates the new wall time: the expired Product has left the set.
        $this->assertSame($this->idsOf('featuredMid', 'otherCatOld'), $this->ids('/api/v1/public/products?featured=1&limit=16'));
    }

    public function test_featured_cancellation_during_a_traversal_neither_repeats_nor_skips(): void
    {
        $page1 = $this->getJson('/api/v1/public/products?limit=4')->assertOk();
        $reference = $page1->json('meta.featured_reference_time');

        // Cancelled mid-traversal: its position is created_at-based, so nothing moves.
        $this->p['featuredOld']->forceFill(['featured_cancelled_at' => now()])->save();

        $page2 = $this->getJson("/api/v1/public/products?limit=4&cursor={$page1->json('meta.next_cursor')}&featured_reference_time={$reference}")->assertOk();

        $this->assertSame($this->allNewestFirst(), [...$page1->json('data.*.id'), ...$page2->json('data.*.id')]);
    }
}
