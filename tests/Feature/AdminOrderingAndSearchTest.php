<?php

namespace Tests\Feature;

use App\Models\AppLink;
use App\Models\Category;
use App\Models\Faq;
use App\Models\Product;
use App\Models\SocialLink;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin collections: newest first without search; search_relevance first with search (the
 * Public relevance tiers), then newest; trash by latest deletion; Admin `verified` filter on
 * the Supplier trash; explicit order for FAQs and the fixed platform links.
 */
class AdminOrderingAndSearchTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function ids(string $uri): array
    {
        return collect($this->withHeaders($this->headers)->getJson($uri)->assertOk()->json('data'))->pluck('id')->all();
    }

    private function at(int $daysAgo): string
    {
        return now()->subDays($daysAgo)->startOfSecond()->toDateTimeString();
    }

    public function test_admin_product_search_is_relevance_first_then_newest_and_featured_does_not_lead(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Supplier Plain', 'manager' => 'Manager Plain']);
        $category = Category::factory()->create(['name' => 'Plain', 'image' => 'categories/p.jpg']);
        $make = fn (string $name, int $daysAgo, array $extra = []) => Product::factory()->create($extra + [
            'name' => $name, 'supplier_id' => $supplier->id, 'category_id' => $category->id, 'created_at' => $this->at($daysAgo),
        ]);

        $contains = $make('Big oak table', 1);
        $exact = $make('oak', 9);
        $prefixOld = $make('oak chair', 8);
        $prefixNew = $make('oak bed', 2);
        // Featured, newest, but the weakest name match (contains): it must not lead.
        $featured = $make('Dark oak shelf', 0, ['featured_from' => now()->subDay(), 'featured_until' => now()->addDay()]);
        // Hidden Products are part of the Admin result set.
        $hidden = $make('oak hidden', 3, ['is_visible' => false]);
        $make('Unrelated', 0);

        $expected = [$exact->id, $prefixNew->id, $hidden->id, $prefixOld->id, $featured->id, $contains->id];

        $this->assertSame($expected, $this->ids('/api/v1/admin/products?search=oak&limit=16'));
        $this->assertSame($expected, $this->ids('/api/v1/admin/products?search=oak&paginate=0&limit=16'));

        // Cursor traversal keeps the relevance order without duplicates or gaps.
        $first = $this->withHeaders($this->headers)->getJson('/api/v1/admin/products?search=oak&limit=4')->assertOk();
        $second = $this->ids($first->json('links.next'));
        $this->assertSame($expected, [...collect($first->json('data'))->pluck('id')->all(), ...$second]);
        $first->assertJsonMissingPath('data.0.search_relevance');
    }

    public function test_admin_product_trash_is_latest_deletion_first_and_search_is_relevance_first(): void
    {
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create(['image' => 'categories/p.jpg']);
        $make = fn (string $name, int $daysAgo) => Product::factory()->create([
            'name' => $name, 'supplier_id' => $supplier->id, 'category_id' => $category->id, 'created_at' => $this->at($daysAgo),
        ]);

        $newestCreated = $make('sofa bed', 0);
        $exact = $make('sofa', 5);
        $oldestCreated = $make('big sofa', 9);

        // Deletion order differs from creation order.
        foreach ([[$oldestCreated, 3], [$newestCreated, 2], [$exact, 1]] as [$product, $daysAgo]) {
            app(ProductService::class)->softDeleteProduct($product);
            Product::withTrashed()->whereKey($product->id)->update(['deleted_at' => $this->at($daysAgo)]);
        }

        $this->assertSame([$exact->id, $newestCreated->id, $oldestCreated->id], $this->ids('/api/v1/admin/products/trashed?limit=16'));
        // exact 7 > prefix 6 > contains 5.
        $this->assertSame([$exact->id, $newestCreated->id, $oldestCreated->id], $this->ids('/api/v1/admin/products/trashed?search=sofa&limit=16'));
        $this->assertSame([$exact->id, $newestCreated->id], $this->ids('/api/v1/admin/products/trashed?search=sofa&limit=2'));
    }

    public function test_admin_category_search_is_relevance_first_then_newest_with_cursor(): void
    {
        $contains = Category::factory()->create(['name' => 'Big beds', 'image' => 'categories/a.jpg', 'created_at' => $this->at(0)]);
        $prefix = Category::factory()->create(['name' => 'Beds wood', 'image' => 'categories/a.jpg', 'created_at' => $this->at(5)]);
        $exact = Category::factory()->create(['name' => 'Beds', 'image' => 'categories/a.jpg', 'created_at' => $this->at(9)]);
        // Parent returned only because its Child matches: the weakest tier (1).
        $parent = Category::factory()->create(['name' => 'Bedrooms', 'image' => 'categories/a.jpg', 'created_at' => $this->at(1)]);
        $hiddenChild = Category::factory()->create(['name' => 'Kids beds', 'parent_id' => $parent->id, 'created_at' => $this->at(2)]);
        app(CategoryService::class)->hideCategory($hiddenChild);
        Category::factory()->create(['name' => 'Tables', 'image' => 'categories/a.jpg']);

        // "Bedrooms" contains "Bed" but not "Beds": it matches through its Child only.
        $expected = [$exact->id, $prefix->id, $contains->id, $hiddenChild->id, $parent->id];

        $this->assertSame($expected, $this->ids('/api/v1/admin/categories?search=Beds&paginate=0&limit=16'));

        $first = $this->withHeaders($this->headers)->getJson('/api/v1/admin/categories?search=Beds&limit=2')->assertOk();
        $ids = collect($first->json('data'))->pluck('id')->all();
        $next = $first->json('links.next');
        while ($next) {
            $page = $this->withHeaders($this->headers)->getJson($next)->assertOk();
            $ids = [...$ids, ...collect($page->json('data'))->pluck('id')->all()];
            $next = $page->json('links.next');
        }
        $this->assertSame($expected, $ids);

        // The relevance column is internal: Resources and counts are unchanged.
        $first->assertJsonMissingPath('data.0.search_relevance')->assertJsonPath('meta.total_count', 5);
    }

    public function test_admin_category_trash_is_latest_deletion_first_and_search_is_relevance_first(): void
    {
        $older = Category::factory()->create(['name' => 'Desk lamps', 'image' => 'categories/a.jpg']);
        $exact = Category::factory()->create(['name' => 'Desk', 'image' => 'categories/a.jpg']);
        $other = Category::factory()->create(['name' => 'Chairs', 'image' => 'categories/a.jpg']);

        foreach ([[$exact, 3], [$older, 2], [$other, 1]] as [$category, $daysAgo]) {
            app(CategoryService::class)->softDeleteCategory($category);
            Category::withTrashed()->whereKey($category->id)->update(['deleted_at' => $this->at($daysAgo)]);
        }

        $this->assertSame([$other->id, $older->id, $exact->id], $this->ids('/api/v1/admin/categories/trashed?limit=16'));
        $this->assertSame([$exact->id, $older->id], $this->ids('/api/v1/admin/categories/trashed?search=Desk&limit=16'));
    }

    public function test_admin_supplier_search_is_relevance_first_then_newest(): void
    {
        $manager = Supplier::factory()->create(['name' => 'Alpha', 'manager' => 'Nour Ali', 'created_at' => $this->at(0)]);
        $contains = Supplier::factory()->create(['name' => 'Dar Nour', 'manager' => 'X', 'created_at' => $this->at(1)]);
        $prefix = Supplier::factory()->create(['name' => 'Nour Home', 'manager' => 'X', 'created_at' => $this->at(5)]);
        $exact = Supplier::factory()->create(['name' => 'Nour', 'manager' => 'X', 'created_at' => $this->at(9)]);
        $hidden = Supplier::factory()->create(['name' => 'Nour Hidden', 'manager' => 'X', 'created_at' => $this->at(2)]);
        app(SupplierService::class)->hideSupplier($hidden);
        Supplier::factory()->create(['name' => 'Other', 'manager' => 'X']);

        $this->assertSame(
            [$exact->id, $hidden->id, $prefix->id, $contains->id, $manager->id],
            $this->ids('/api/v1/admin/suppliers?search=Nour&paginate=0&limit=16')
        );
        $this->ids('/api/v1/admin/suppliers?search=Nour&limit=2');
    }

    public function test_admin_supplier_trash_order_search_and_verified_filter(): void
    {
        $verifiedOld = Supplier::factory()->create(['name' => 'Rowad', 'is_verified' => true]);
        $unverified = Supplier::factory()->create(['name' => 'Rowad Home', 'is_verified' => false]);
        $verifiedNew = Supplier::factory()->create(['name' => 'Amal', 'is_verified' => true]);

        foreach ([[$verifiedOld, 3], [$unverified, 2], [$verifiedNew, 1]] as [$supplier, $daysAgo]) {
            app(SupplierService::class)->softDeleteSupplier($supplier);
            Supplier::withTrashed()->whereKey($supplier->id)->update(['deleted_at' => $this->at($daysAgo)]);
        }

        $this->assertSame([$verifiedNew->id, $unverified->id, $verifiedOld->id], $this->ids('/api/v1/admin/suppliers/trashed?limit=16'));
        $this->assertSame([$verifiedOld->id, $unverified->id], $this->ids('/api/v1/admin/suppliers/trashed?search=Rowad&limit=16'));

        $verified = $this->withHeaders($this->headers)->getJson('/api/v1/admin/suppliers/trashed?verified=1&limit=16')->assertOk();
        $this->assertSame([$verifiedNew->id, $verifiedOld->id], collect($verified->json('data'))->pluck('id')->all());
        // total_trashed stays the whole trash (before narrowing filters); total_count is narrowed.
        $verified->assertJsonPath('meta.total_trashed', 3)->assertJsonPath('meta.total_count', 2);

        $this->assertSame([$unverified->id], $this->ids('/api/v1/admin/suppliers/trashed?verified=0&limit=16'));
        $this->withHeaders($this->headers)->getJson('/api/v1/admin/suppliers/trashed?verified=maybe')->assertStatus(422)->assertJsonValidationErrors('verified');
    }

    public function test_public_supplier_verified_zero_still_means_no_filter(): void
    {
        $category = Category::factory()->create(['image' => 'categories/a.jpg']);
        $verified = Supplier::factory()->create(['is_verified' => true]);
        $unverified = Supplier::factory()->create(['is_verified' => false]);
        foreach ([$verified, $unverified] as $supplier) {
            Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id]);
        }

        $all = collect($this->getJson('/api/v1/public/suppliers?verified=0&limit=16')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$verified->id, $unverified->id], $all);
        $this->assertSame([$verified->id], collect($this->getJson('/api/v1/public/suppliers?verified=1&limit=16')->json('data'))->pluck('id')->all());
    }

    public function test_faqs_and_fixed_links_have_an_explicit_order(): void
    {
        $old = Faq::create(['question' => 'Old?', 'answer' => 'a', 'is_visible' => true]);
        $new = Faq::create(['question' => 'New?', 'answer' => 'b', 'is_visible' => true]);
        Faq::whereKey($old->id)->update(['created_at' => $this->at(5)]);
        Faq::whereKey($new->id)->update(['created_at' => $this->at(1)]);

        // Admin: newest first. Public: id ascending (the order shown so far).
        $this->assertSame([$new->id, $old->id], $this->ids('/api/v1/admin/platform/faqs'));
        $this->assertSame([$old->id, $new->id], collect($this->getJson('/api/v1/public/platform/faqs')->assertOk()->json('data'))->pluck('id')->all());

        foreach (['social-links' => SocialLink::class, 'app-links' => AppLink::class] as $path => $model) {
            $expected = $model::query()->orderBy('id')->pluck('id')->all();
            $this->assertSame($expected, $this->ids("/api/v1/admin/platform/{$path}"));
        }
    }
}
