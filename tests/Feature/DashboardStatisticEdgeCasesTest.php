<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardStatisticEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function stats()
    {
        return $this->withHeaders($this->headers)->getJson('/api/v1/admin/dashboard/statistics')->assertOk();
    }

    public function test_empty_database(): void
    {
        $this->stats()->assertExactJson([
            'success' => true,
            'message' => 'تم جلب إحصائيات لوحة التحكم بنجاح.',
            'data' => [
                'total_products' => 0,
                'featured_products' => 0,
                'new_products' => 0,
                'total_suppliers' => 0,
                'verified_suppliers' => 0,
                'total_categories' => 0,
                'total_parent_categories' => 0,
                'total_child_categories' => 0,
                'top_growing_categories' => null,
            ],
        ]);
    }

    public function test_new_products_use_new_started_at_not_created_at(): void
    {
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();

        // Created long ago, New window restarted by a qualifying edit 10 hours ago => New.
        $restarted = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'created_at' => now()->subDays(30)]);
        $restarted->forceFill(['new_started_at' => now()->subHours(10)])->save();

        // Created long ago, window expired.
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id, 'created_at' => now()->subDays(30)]);

        // Window boundary: exactly 72 h => still New; 72 h + 1 s => not New.
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id])
            ->forceFill(['new_started_at' => now()->subHours(72)])->save();
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id])
            ->forceFill(['new_started_at' => now()->subHours(72)->subSecond()])->save();

        $this->stats()->assertJsonPath('data.total_products', 4)->assertJsonPath('data.new_products', 2);
    }

    public function test_top_growing_parent_counts_hidden_active_records_and_direct_active_children_only(): void
    {
        $supplier = Supplier::factory()->create();

        $parentA = Category::factory()->create(['image' => 'categories/a.jpg']);
        $hiddenChildA = Category::factory()->create(['parent_id' => $parentA->id]);
        $trashedChildA = Category::factory()->create(['parent_id' => $parentA->id]);

        $parentB = Category::factory()->create(['image' => 'categories/b.jpg']);

        // A: 1 direct + 2 on a hidden child (one hidden Product) = 3 (+2 on a trashed child excluded).
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parentA->id]);
        Product::factory()->count(2)->create(['supplier_id' => $supplier->id, 'category_id' => $hiddenChildA->id]);
        Product::factory()->count(2)->create(['supplier_id' => $supplier->id, 'category_id' => $trashedChildA->id]);
        app(CategoryService::class)->hideCategory($hiddenChildA);
        app(CategoryService::class)->softDeleteCategory($trashedChildA);

        // B: 2 direct, visible.
        Product::factory()->count(2)->create(['supplier_id' => $supplier->id, 'category_id' => $parentB->id]);

        $this->stats()
            ->assertJsonPath('data.top_growing_categories.id', $parentA->id)
            ->assertJsonPath('data.top_growing_categories.effective_products_count', 3)
            ->assertJsonPath('data.total_products', 5)
            ->assertJsonPath('data.total_child_categories', 1);
    }

    public function test_query_count_does_not_grow_with_data(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->stats();
            // Statistics queries only (the first request also resolves the Sanctum token). The
            // users table is matched with SQLite "x" and MariaDB `x` quoting.
            $n = collect(DB::getQueryLog())
                ->reject(fn ($q) => preg_match('/personal_access_tokens|["`]users["`]/', $q['query']) === 1)
                ->count();
            DB::disableQueryLog();

            return $n;
        };

        $supplier = Supplier::factory()->create();
        $parent = Category::factory()->create();
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id]);
        $small = $count();

        foreach (range(1, 5) as $i) {
            $p = Category::factory()->create();
            $c = Category::factory()->create(['parent_id' => $p->id]);
            Product::factory()->count(3)->create(['supplier_id' => $supplier->id, 'category_id' => $c->id]);
        }

        $this->assertSame($small, $count());
    }
}
