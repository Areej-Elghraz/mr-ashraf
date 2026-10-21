<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Public listings (including `new=1`) order by created_at DESC, id DESC (no Featured priority);
 * Admin listings keep currently Featured -> created_at DESC -> id DESC.
 */
class PublicNewProductOrderingTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Product> */
    private array $p = [];

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();

        $this->supplier = Supplier::factory()->create();
        $category = Category::factory()->create(['image' => 'categories/c.jpg']);
        $featured = ['featured_from' => now()->subDay(), 'featured_until' => now()->addDay()];

        // key => [hours since creation, Featured?]
        foreach ([
            'newestPlain' => [1, false],
            'twinA' => [5, false],
            'twinB' => [5, false],               // same created_at as twinA, higher id
            'newFeatured' => [10, true],
            'oldestNewPlain' => [30, false],
            'oldPlain' => [5 * 24, false],
            'oldFeatured' => [10 * 24, true],
        ] as $key => [$hours, $isFeatured]) {
            $product = Product::factory()->create([
                'supplier_id' => $this->supplier->id,
                'category_id' => $category->id,
                'name' => $key,
            ] + ($isFeatured ? $featured : []));
            $at = now()->subHours($hours);
            $product->forceFill(['created_at' => $at, 'new_started_at' => $at])->save();
            $this->p[$key] = $product;
        }
    }

    private function ids(string $uri, array $headers = []): array
    {
        return collect($this->withHeaders($headers)->getJson($uri)->assertOk()->json('data'))->pluck('id')->all();
    }

    private function idsOf(string ...$keys): array
    {
        return array_map(fn ($key) => $this->p[$key]->id, $keys);
    }

    private function newestFirst(): array
    {
        return $this->idsOf('newestPlain', 'twinB', 'twinA', 'newFeatured', 'oldestNewPlain');
    }

    public function test_new_listing_orders_by_creation_regardless_of_featured(): void
    {
        $this->assertSame($this->newestFirst(), $this->ids('/api/v1/public/products?new=1&limit=16'));
        $this->assertSame($this->newestFirst(), $this->ids('/api/v1/public/products?new=1&paginate=0&limit=16'));
    }

    public function test_eligibility_uses_new_started_at_while_ordering_uses_created_at(): void
    {
        // Created 10 days ago, New window restarted 2 hours ago: New, but ordered by creation.
        $restarted = $this->p['oldPlain'];
        $restarted->forceFill(['created_at' => now()->subDays(10), 'new_started_at' => now()->subHours(2)])->save();
        // Created 1 hour ago, New window already expired: not New.
        $this->p['newestPlain']->forceFill(['new_started_at' => now()->subHours(73)])->save();

        $this->assertSame(
            $this->idsOf('twinB', 'twinA', 'newFeatured', 'oldestNewPlain', 'oldPlain'),
            $this->ids('/api/v1/public/products?new=1&limit=16')
        );
    }

    public function test_featured_product_keeps_its_featured_state_in_the_new_listing(): void
    {
        $row = collect($this->getJson('/api/v1/public/products?new=1&limit=16')->assertOk()->json('data'))
            ->firstWhere('id', $this->p['newFeatured']->id);

        $this->assertTrue($row['is_featured']);
        $this->assertTrue($row['is_new']);
    }

    public function test_general_and_other_public_listings_are_newest_first_while_admin_keeps_featured_first(): void
    {
        $newestFirst = $this->idsOf('newestPlain', 'twinB', 'twinA', 'newFeatured', 'oldestNewPlain', 'oldPlain', 'oldFeatured');

        $this->assertSame($newestFirst, $this->ids('/api/v1/public/products?limit=16'));
        $this->assertSame($newestFirst, $this->ids('/api/v1/public/products?paginate=0&limit=16'));
        $this->assertSame($this->idsOf('oldPlain', 'oldFeatured'), $this->ids('/api/v1/public/products?new=0&limit=16'));

        // Admin is unchanged: currently Featured first, also with new=1.
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $headers = ['Authorization' => "Bearer {$token}"];
        $this->assertSame(
            $this->idsOf('newFeatured', 'oldFeatured', 'newestPlain', 'twinB', 'twinA', 'oldestNewPlain', 'oldPlain'),
            $this->ids('/api/v1/admin/products?limit=16', $headers)
        );
        $this->assertSame(
            $this->idsOf('newFeatured', 'newestPlain', 'twinB', 'twinA', 'oldestNewPlain'),
            $this->ids('/api/v1/admin/products?new=1&limit=16', $headers)
        );
    }

    public function test_new_listing_cursor_traversal_is_complete_and_keeps_the_reference_time(): void
    {
        $response = $this->getJson('/api/v1/public/products?new=1&limit=2')->assertOk();
        $referenceTime = $response->json('meta.featured_reference_time');
        $this->assertNotNull($referenceTime);
        $response->assertJsonPath('meta.total_count', 5)->assertJsonPath('meta.count', 2);

        $seen = collect($response->json('data'))->pluck('id');
        $next = $response->json('meta.next_cursor');
        while ($next) {
            $page = $this->getJson("/api/v1/public/products?new=1&limit=2&cursor={$next}&featured_reference_time={$referenceTime}")->assertOk();
            $seen = $seen->merge(collect($page->json('data'))->pluck('id'));
            $next = $page->json('meta.next_cursor');
        }

        $this->assertSame($this->newestFirst(), $seen->all());
    }

    public function test_new_ordering_composes_with_other_filters_and_nested_listings(): void
    {
        $this->assertSame($this->idsOf('newFeatured'), $this->ids('/api/v1/public/products?new=1&featured=1&limit=16'));
        $this->assertSame(
            $this->idsOf('newestPlain', 'twinB', 'twinA', 'oldestNewPlain'),
            $this->ids('/api/v1/public/products?new=1&featured=0&limit=16')
        );
        $this->assertSame(
            $this->idsOf('twinB', 'twinA'),
            $this->ids('/api/v1/public/products?new=1&search=twin&limit=16')
        );
        $this->assertSame($this->newestFirst(), $this->ids("/api/v1/public/suppliers/{$this->supplier->id}/products?new=1&limit=16"));
        $this->assertSame(
            $this->idsOf('newestPlain', 'twinB', 'twinA', 'newFeatured', 'oldestNewPlain', 'oldPlain', 'oldFeatured'),
            $this->ids("/api/v1/public/suppliers/{$this->supplier->id}/products?limit=16")
        );
    }
}
