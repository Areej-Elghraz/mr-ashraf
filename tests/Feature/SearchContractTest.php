<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Exact search contract per context (Product / Supplier / Category collections).
 */
class SearchContractTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    private Supplier $supplier;

    private Category $parent;

    private Category $child;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->supplier = Supplier::factory()->create(['name' => 'معرض الياسمين', 'manager' => 'كريم سالم']);
        $this->parent = Category::factory()->create(['name' => 'غرف النوم', 'image' => 'categories/p.jpg']);
        $this->child = Category::factory()->create(['name' => 'دواليب', 'parent_id' => $this->parent->id]);
        $this->product = Product::factory()->create([
            'name' => 'دولاب خشب زان',
            'description' => 'وصف-سري-لا-يبحث',
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->child->id,
        ]);
    }

    private function ids(string $uri): array
    {
        return collect($this->withHeaders($this->headers)->getJson($uri)->assertOk()->json('data'))->pluck('id')->all();
    }

    private function productTerms(): array
    {
        // Product name, Supplier name, Supplier manager, Child name, Parent name (multi-word phrases kept whole).
        return ['خشب زان', 'الياسمين', 'كريم سالم', 'دواليب', 'غرف النوم'];
    }

    public function test_admin_product_search_matches_every_contract_field_including_hidden_records(): void
    {
        app(SupplierService::class)->hideSupplier($this->supplier);
        app(CategoryService::class)->hideCategory($this->parent);

        foreach ($this->productTerms() as $term) {
            $this->assertSame([$this->product->id], $this->ids('/api/v1/admin/products?limit=16&search='.urlencode($term)), $term);
            // Hidden records are not public.
            $this->assertSame([], $this->ids('/api/v1/public/products?limit=16&search='.urlencode($term)), $term);
        }
    }

    public function test_product_description_is_never_searched(): void
    {
        foreach (['/api/v1/admin/products', '/api/v1/public/products'] as $uri) {
            $this->assertSame([], $this->ids($uri.'?search='.urlencode('وصف-سري')));
        }
    }

    public function test_trashed_product_search_matches_soft_deleted_dependencies(): void
    {
        // Parent delete cascades to the Child and Product (provenance: Parent).
        app(SupplierService::class)->softDeleteSupplier($this->supplier);
        app(CategoryService::class)->softDeleteCategory($this->parent);
        $this->assertNotNull(Product::onlyTrashed()->find($this->product->id));

        foreach ($this->productTerms() as $term) {
            $this->assertSame([$this->product->id], $this->ids('/api/v1/admin/products/trashed?limit=16&search='.urlencode($term)), $term);
            $this->assertSame([], $this->ids('/api/v1/admin/products?limit=16&search='.urlencode($term)), $term);
        }
    }

    public function test_supplier_search_matches_name_manager_and_category_names_through_products(): void
    {
        foreach (['الياسمين', 'كريم', 'دواليب', 'غرف النوم'] as $term) {
            $this->assertSame([$this->supplier->id], $this->ids('/api/v1/public/suppliers?limit=16&search='.urlencode($term)), $term);
            $this->assertSame([$this->supplier->id], $this->ids('/api/v1/admin/suppliers?limit=16&search='.urlencode($term)), $term);
        }

        // Admin: a hidden Product still links the Supplier to its Category names; Public: not.
        app(ProductService::class)->hideProduct($this->product);
        $this->assertSame([$this->supplier->id], $this->ids('/api/v1/admin/suppliers?search='.urlencode('دواليب')));
        $this->assertSame([], $this->ids('/api/v1/public/suppliers?search='.urlencode('دواليب')));

        // Product names are not part of the Supplier contract.
        $this->assertSame([], $this->ids('/api/v1/admin/suppliers?search='.urlencode('خشب زان')));
    }

    public function test_category_search_matches_hierarchy_names(): void
    {
        // A matching Child brings its Parent (hierarchical listing) and itself.
        $this->assertEqualsCanonicalizing([$this->parent->id, $this->child->id], $this->ids('/api/v1/admin/categories?limit=16&search='.urlencode('دواليب')));
        $this->assertSame([$this->parent->id], $this->ids('/api/v1/public/categories?parent_only=1&limit=16&search='.urlencode('دواليب')));

        // Product/Supplier names are not Category search terms.
        $this->assertSame([], $this->ids('/api/v1/public/categories?search='.urlencode('الياسمين')));
    }
}
