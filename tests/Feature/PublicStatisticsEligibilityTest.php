<?php

namespace Tests\Feature;

use App\Models\About;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Public platform statistics count only what the public APIs can show:
 * products_count = publicly eligible Products, categories_count = publicly eligible
 * non-empty Categories (Parents and Children, like the public Category listings), suppliers_count = public Suppliers (with or
 * without Products). Hidden / deleted states are produced through the lifecycle services.
 */
class PublicStatisticsEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private CategoryService $categories;

    private SupplierService $suppliers;

    private ProductService $products;

    protected function setUp(): void
    {
        parent::setUp();

        $this->categories = app(CategoryService::class);
        $this->suppliers = app(SupplierService::class);
        $this->products = app(ProductService::class);
    }

    private function statistics(): TestResponse
    {
        return $this->getJson('/api/v1/public/platform/statistics')->assertOk();
    }

    private function parent(): Category
    {
        return Category::factory()->create(['parent_id' => null, 'image' => 'categories/p.jpg']);
    }

    private function child(Category $parent): Category
    {
        return Category::factory()->create(['parent_id' => $parent->id, 'image' => null]);
    }

    private function product(Category $category, Supplier $supplier): Product
    {
        return Product::factory()->create(['category_id' => $category->id, 'supplier_id' => $supplier->id]);
    }

    /**
     * A Category with one publicly eligible Product (a Parent is also non-empty through it).
     */
    private function filled(Category $category): Category
    {
        $this->product($category, Supplier::factory()->create());

        return $category;
    }

    /**
     * The statistics must equal the totals of the public listings themselves.
     */
    private function assertMatchesPublicListings(TestResponse $statistics): void
    {
        $this->assertSame(
            $this->getJson('/api/v1/public/products?paginate=0')->json('meta.total_count'),
            $statistics->json('data.products_count')
        );
        $this->assertSame(
            $this->getJson('/api/v1/public/categories?paginate=0')->json('meta.total_count'),
            $statistics->json('data.categories_count')
        );
        $this->assertSame(
            $this->getJson('/api/v1/public/suppliers?paginate=0')->json('meta.total_count'),
            $statistics->json('data.suppliers_count')
        );
    }

    // ------------------------------------------------------------------ Empty dataset / contract

    public function test_empty_platform_returns_zero_counts_with_unchanged_contract(): void
    {
        $response = $this->statistics();

        $this->assertSame(
            ['success' => true, 'message' => 'تم جلب الإحصائيات بنجاح.', 'data' => [
                'years_of_experience' => 0,
                'products_count' => 0,
                'categories_count' => 0,
                'suppliers_count' => 0,
            ]],
            $response->json()
        );
    }

    public function test_years_of_experience_is_unchanged_and_counts_are_integers(): void
    {
        About::create(['experience_start_year' => now()->year - 9]);
        $category = $this->parent();
        $supplier = Supplier::factory()->create();
        $this->product($category, $supplier);
        $this->categories->hideCategory($this->parent());

        $data = $this->statistics()->json('data');

        $this->assertSame(['years_of_experience', 'products_count', 'categories_count', 'suppliers_count'], array_keys($data));
        $this->assertSame(9, $data['years_of_experience']);
        foreach ($data as $value) {
            $this->assertIsInt($value);
        }
    }

    // ------------------------------------------------------------------ Products

    public function test_visible_products_are_counted(): void
    {
        $parent = $this->parent();
        $child = $this->child($parent);
        $supplier = Supplier::factory()->create();

        $this->product($parent, $supplier);
        $this->product($child, $supplier);

        $this->assertSame(2, $this->statistics()->json('data.products_count'));
    }

    public function test_hidden_products_are_excluded(): void
    {
        $category = $this->parent();
        $supplier = Supplier::factory()->create();
        $this->product($category, $supplier);
        $this->products->hideProduct($this->product($category, $supplier));

        $response = $this->statistics();

        $this->assertSame(1, $response->json('data.products_count'));
        $this->assertMatchesPublicListings($response);
    }

    public function test_deleted_products_are_excluded(): void
    {
        $category = $this->parent();
        $supplier = Supplier::factory()->create();
        $this->product($category, $supplier);
        $this->products->softDeleteProduct($this->product($category, $supplier));

        $this->assertSame(1, $this->statistics()->json('data.products_count'));
    }

    public function test_products_of_ineligible_supplier_or_category_are_excluded(): void
    {
        $visibleCategory = $this->parent();
        $hiddenCategory = $this->parent();
        $hiddenParent = $this->parent();
        $childOfHiddenParent = $this->child($hiddenParent);
        $supplier = Supplier::factory()->create();
        $hiddenSupplier = Supplier::factory()->create();

        $this->product($visibleCategory, $supplier);                 // counted
        $this->product($visibleCategory, $hiddenSupplier);           // supplier hidden
        $this->product($hiddenCategory, $supplier);                  // category hidden
        $this->product($childOfHiddenParent, $supplier);             // parent hidden

        $this->suppliers->hideSupplier($hiddenSupplier);
        $this->categories->hideCategory($hiddenCategory);
        $this->categories->hideCategory($hiddenParent);

        $response = $this->statistics();

        $this->assertSame(1, $response->json('data.products_count'));
        $this->assertMatchesPublicListings($response);
    }

    // ------------------------------------------------------------------ Categories

    public function test_visible_non_empty_parent_and_child_categories_are_counted(): void
    {
        $parent = $this->parent();               // non-empty through its Children
        $this->filled($this->child($parent));
        $this->filled($this->child($parent));
        $this->child($parent);                    // empty Child: not counted
        $this->filled($this->parent());           // direct Products
        $this->parent();                          // empty Parent: not counted

        $response = $this->statistics();

        // Non-empty Parents AND Children only.
        $this->assertSame(4, $response->json('data.categories_count'));
        $this->assertMatchesPublicListings($response);
    }

    public function test_hidden_categories_are_excluded(): void
    {
        $parent = $this->parent();
        $hiddenChild = $this->filled($this->child($parent));
        $this->filled($this->child($parent));
        $hiddenParent = $this->filled($this->parent());

        $this->categories->hideCategory($hiddenChild);
        $this->categories->hideCategory($hiddenParent);

        $response = $this->statistics();

        $this->assertSame(2, $response->json('data.categories_count'));
        $this->assertMatchesPublicListings($response);
    }

    public function test_deleted_categories_are_excluded(): void
    {
        $parent = $this->parent();
        $deletedChild = $this->filled($this->child($parent));
        $this->filled($this->child($parent));
        $deletedParent = $this->filled($this->parent());

        $this->categories->softDeleteCategory($deletedChild);
        $this->categories->softDeleteCategory($deletedParent);

        $this->assertSame(2, $this->statistics()->json('data.categories_count'));
    }

    public function test_child_categories_follow_their_parent_public_eligibility(): void
    {
        $hiddenParent = $this->parent();
        $this->filled($this->child($hiddenParent));
        $deletedParent = $this->parent();
        $this->filled($this->child($deletedParent));
        $visibleParent = $this->parent();
        $this->filled($this->child($visibleParent));

        $this->categories->hideCategory($hiddenParent);
        $this->categories->softDeleteCategory($deletedParent);

        $response = $this->statistics();

        // Only the visible Parent and its Child.
        $this->assertSame(2, $response->json('data.categories_count'));
        $this->assertMatchesPublicListings($response);

        // Showing the Parent again brings its Child back into the count.
        $this->categories->showCategory($hiddenParent->fresh());
        $this->assertSame(4, $this->statistics()->json('data.categories_count'));
    }

    // ------------------------------------------------------------------ Suppliers

    public function test_visible_suppliers_with_and_without_products_are_counted(): void
    {
        $category = $this->parent();
        $withProducts = Supplier::factory()->create();
        $this->product($category, $withProducts);
        Supplier::factory()->count(2)->create(); // zero Products

        $response = $this->statistics();

        $this->assertSame(3, $response->json('data.suppliers_count'));
        $this->assertMatchesPublicListings($response);
    }

    public function test_hidden_suppliers_are_excluded(): void
    {
        Supplier::factory()->create();
        $this->suppliers->hideSupplier(Supplier::factory()->create());

        $response = $this->statistics();

        $this->assertSame(1, $response->json('data.suppliers_count'));
        $this->assertMatchesPublicListings($response);
    }

    public function test_deleted_suppliers_are_excluded(): void
    {
        Supplier::factory()->create();
        $this->suppliers->softDeleteSupplier(Supplier::factory()->create());

        $this->assertSame(1, $this->statistics()->json('data.suppliers_count'));
    }

    public function test_verification_does_not_affect_supplier_count(): void
    {
        Supplier::factory()->create(['is_verified' => true]);
        Supplier::factory()->create(['is_verified' => false]);

        $this->assertSame(2, $this->statistics()->json('data.suppliers_count'));
    }
}
