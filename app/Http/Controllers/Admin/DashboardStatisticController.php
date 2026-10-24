<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class DashboardStatisticController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        $totalSuppliers = Supplier::count();
        $verifiedSuppliers = Supplier::where('is_verified', true)->count();

        $totalCategories = Category::count();
        $totalParentCategories = Category::whereNull('parent_id')->count();
        $totalChildCategories = Category::whereNotNull('parent_id')->count();

        // Products on the Parent + Products on its active Children (disjoint: one category_id
        // each). Two counts instead of one `category_id = … OR category_id IN (…)` count, which
        // made MariaDB scan every Product for each Parent.
        $directProducts = Product::selectRaw('COUNT(*)')
            ->whereNull('deleted_at')
            ->whereColumn('products.category_id', 'categories.id')
            ->toBase();
        $childProducts = Product::selectRaw('COUNT(*)')
            ->whereNull('products.deleted_at')
            ->join('categories as c2', 'c2.id', '=', 'products.category_id')
            ->whereColumn('c2.parent_id', 'categories.id')
            ->whereNull('c2.deleted_at')
            ->toBase();

        $topGrowingCategory = Category::whereNull('parent_id')
            ->select('categories.id', 'categories.name', 'categories.updated_at')
            ->selectRaw(
                "({$directProducts->toSql()}) + ({$childProducts->toSql()}) as effective_products_count",
                [...$directProducts->getBindings(), ...$childProducts->getBindings()]
            )
            ->orderByDesc('effective_products_count')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        // Product stats
        $totalProducts = Product::count();
        $featuredProducts = Product::featured()->count();
        $newProducts = Product::isNew()->count();

        return $this->successResponse([
            'total_products' => $totalProducts,
            'featured_products' => $featuredProducts,
            'new_products' => $newProducts,
            'total_suppliers' => $totalSuppliers,
            'verified_suppliers' => $verifiedSuppliers,
            'total_categories' => $totalCategories,
            'total_parent_categories' => $totalParentCategories,
            'total_child_categories' => $totalChildCategories,
            'top_growing_categories' => $topGrowingCategory,
        ], 'تم جلب إحصائيات لوحة التحكم بنجاح.');
    }
}
