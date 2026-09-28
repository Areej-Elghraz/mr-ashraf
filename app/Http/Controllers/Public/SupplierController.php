<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\SupplierIndexRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Category;
use App\Models\Supplier;
use App\Services\SupplierService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierController extends Controller
{
    use ApiResponseTrait;

    public function index(SupplierIndexRequest $request): JsonResponse
    {
        $query = Supplier::public()->applyIndexFilters($request, true);
        $totalCount = (clone $query)->distinct()->count('suppliers.id');
        $query->applyIndexSort(true);

        $suppliers = $query->paginateOrLimit($request, 6);

        if ($request->has('includes') && in_array('categories', $request->includes)) {
            // app(SupplierService::class)->loadDerivedCategories($suppliers, true);
            app(SupplierService::class)->loadDerivedCategories($suppliers, 'public');
        }

        $data = $this->formatCollectionResponse(
            SupplierResource::collection($suppliers),
            ['total_count' => $totalCount]
        );

        return $this->successResponse(
            $data,
            'تم جلب الموردين بنجاح.'
        );
    }

    // public function show(Request $request, Supplier $supplier): JsonResponse
    // {
    //     if (! $supplier->is_visible) {
    //         return $this->errorResponse('المورد غير متاح.', null, 404);
    //     }

    //     $parentCountQuery = Category::selectRaw('COUNT(DISTINCT IFNULL(categories.parent_id, categories.id))')
    //         ->join('products', 'products.category_id', '=', 'categories.id')
    //         ->whereColumn('products.supplier_id', 'suppliers.id')
    //         ->whereNull('products.deleted_at')
    //         ->where('products.is_visible', true)
    //         ->whereNull('categories.deleted_at')
    //         ->where('categories.is_visible', true);

    //     $supplier = Supplier::select('suppliers.*')
    //         ->selectSub($parentCountQuery, 'parent_categories_count')
    //         ->withCount(['products' => function ($q) {
    //             $q->publiclyEligible();
    //         }])
    //         ->findOrFail($supplier->id);

    //     if ($request->has('includes') && is_array($request->includes)) {
    //         $includes = [];
    //         foreach (array_intersect($request->includes, ['categories']) as $include) {
    //             if ($include === 'categories') {
    //                 $includes['productsCategories'] = function ($q) {
    //                     $q->publiclyEligible()->whereExists(function ($query) {
    //                         $query->select(DB::raw(1))
    //                             ->from('products')
    //                             ->whereColumn('products.category_id', 'categories.id')
    //                             ->whereColumn('products.supplier_id', 'suppliers.id')
    //                             ->where('products.is_visible', true)
    //                             ->whereNull('products.deleted_at');
    //                     });
    //                 };
    //             }
    //         }
    //         $supplier->load($includes);
    //     }

    //     return $this->successResponse(
    //         new SupplierResource($supplier),
    //         'تم جلب المورد بنجاح.'
    //     );
    // }

    public function show(Request $request, Supplier $supplier): JsonResponse
    {
        if (! $supplier->is_visible) {
            return $this->errorResponse(
                'المورد غير متاح.',
                null,
                404
            );
        }

        $parentCountQuery = Category::selectRaw('COUNT(DISTINCT IFNULL(categories.parent_id, categories.id))')
            ->join('products', 'products.category_id', '=', 'categories.id')
            ->whereColumn('products.supplier_id', 'suppliers.id')
            ->whereNull('products.deleted_at')
            ->where('products.is_visible', true)
            ->whereNull('categories.deleted_at')
            ->where('categories.is_visible', true);

        $supplier = Supplier::select('suppliers.*')
            ->selectSub($parentCountQuery, 'parent_categories_count')
            ->withCount([
                'products' => function ($q) {
                    $q->publiclyEligible();
                },
            ])
            ->findOrFail($supplier->id);

        if ($request->has('includes') && is_array($request->includes) && in_array('categories', $request->includes, true)) {
            // app(SupplierService::class)->loadDerivedCategories($supplier, true);
            app(SupplierService::class)->loadDerivedCategories($supplier, 'public');
        }

        return $this->successResponse(
            new SupplierResource($supplier),
            'تم جلب المورد بنجاح.'
        );
    }
}
