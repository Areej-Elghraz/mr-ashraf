<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\DeleteSupplierRequest;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Http\Requests\Supplier\SupplierGetRequest;
use App\Http\Requests\Supplier\SupplierIndexRequest;
use App\Http\Requests\Supplier\UpdateSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\SupplierService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class SupplierController extends Controller
{
    use ApiResponseTrait;

    private SupplierService $supplierService;

    public function __construct(SupplierService $supplierService)
    {
        $this->supplierService = $supplierService;
    }

    public function index(SupplierIndexRequest $request): JsonResponse
    {
        $query = Supplier::query()->applyIndexFilters($request, false);
        $totalCount = (clone $query)->distinct()->count('suppliers.id');
        $query->applyIndexSort(false);

        $suppliers = $query->paginateOrLimit($request, 16);

        if ($request->has('includes') && in_array('categories', $request->includes)) {
            // app(SupplierService::class)->loadDerivedCategories($suppliers, false);
            app(SupplierService::class)->loadDerivedCategories($suppliers, 'admin');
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

    public function trashed(SupplierIndexRequest $request): JsonResponse
    {
        $baseQuery = Supplier::onlyTrashed();
        $totalTrashed = (clone $baseQuery)->count('suppliers.id');

        $query = (clone $baseQuery)->applyIndexFilters($request, false);
        $totalCount = (clone $query)->distinct()->count('suppliers.id');
        $query->orderByDesc('deleted_at')->orderByDesc('id'); // override sort for trashed

        $suppliers = $query->paginateOrLimit($request, 16);

        if ($request->has('includes') && in_array('categories', $request->includes)) {
            // app(SupplierService::class)->loadDerivedCategories($suppliers, false);
            app(SupplierService::class)->loadDerivedCategories($suppliers, 'trashed');
            // app(SupplierService::class)->loadDerivedCategories($suppliers, 'admin');
        }

        $data = $this->formatCollectionResponse(
            SupplierResource::collection($suppliers),
            [
                'total_trashed' => $totalTrashed,
                'total_count' => $totalCount,
            ]
        );

        return $this->successResponse(
            $data,
            'تم جلب الموردين المحذوفين بنجاح.'
        );
    }

    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $supplier = $this->supplierService->createSupplier(
            $request->validated(),
            $request->file('logo'),
            $request->file('cover')
        );

        return $this->successResponse(
            new SupplierResource($supplier),
            'تم إنشاء المورد بنجاح.',
            201
        );
    }

    // public function show(SupplierGetRequest $request, Supplier $supplier): JsonResponse
    // {
    //     $parentCountQuery = Category::selectRaw('COUNT(DISTINCT IFNULL(categories.parent_id, categories.id))')
    //         ->join('products', 'products.category_id', '=', 'categories.id')
    //         ->whereColumn('products.supplier_id', 'suppliers.id')
    //         ->whereNull('products.deleted_at')
    //         ->whereNull('categories.deleted_at');

    //     $supplier = Supplier::select('suppliers.*')
    //         ->selectSub($parentCountQuery, 'parent_categories_count')
    //         ->withCount('products')
    //         ->findOrFail($supplier->id);

    //     if ($request->has('includes') && is_array($request->includes)) {
    //         $includes = [];
    //         foreach ($request->includes as $include) {
    //             if ($include === 'categories') {
    //                 $includes[] = 'productsCategories';
    //             } else {
    //                 $includes[] = $include;
    //             }
    //         }
    //         $supplier->load(array_intersect($includes, ['productsCategories', 'products']));
    //     }

    //     return $this->successResponse(
    //         new SupplierResource($supplier),
    //         'تم جلب المورد بنجاح.'
    //     );
    // }

    public function show(SupplierGetRequest $request, Supplier $supplier): JsonResponse
    {
        $parentCountQuery = Category::selectRaw('COUNT(DISTINCT IFNULL(categories.parent_id, categories.id))')
            ->join('products', 'products.category_id', '=', 'categories.id')
            ->whereColumn('products.supplier_id', 'suppliers.id')
            ->whereNull('products.deleted_at')
            ->whereNull('categories.deleted_at');

        $supplier = Supplier::select('suppliers.*')
            ->selectSub($parentCountQuery, 'parent_categories_count')
            ->withCount(['products' => function ($q) {
                $q->whereNull('products.deleted_at');
            }])
            ->findOrFail($supplier->id);

        if ($request->has('includes') && is_array($request->includes) && in_array('categories', $request->includes, true)) {
            // app(SupplierService::class)->loadDerivedCategories($supplier, false);
            app(SupplierService::class)->loadDerivedCategories($supplier, 'admin');
        }

        return $this->successResponse(
            new SupplierResource($supplier),
            'تم جلب المورد بنجاح.'
        );
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $supplier = $this->supplierService->updateSupplier(
            $supplier,
            $request->validated(),
            $request->file('logo'),
            $request->file('cover')
        );

        return $this->successResponse(
            new SupplierResource($supplier),
            'تم تحديث المورد بنجاح.'
        );
    }

    public function hide(Supplier $supplier): JsonResponse
    {
        $this->supplierService->hideSupplier($supplier);

        return $this->successResponse(
            new SupplierResource($supplier->fresh()),
            'تم إخفاء المورد بنجاح.'
        );
    }

    public function showEndpoint(Supplier $supplier): JsonResponse
    {
        $this->supplierService->showSupplier($supplier);

        return $this->successResponse(
            new SupplierResource($supplier->fresh()),
            'تم إظهار المورد بنجاح.'
        );
    }

    public function destroy(DeleteSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $this->supplierService->softDeleteSupplier($supplier);

        return $this->successResponse([], 'تم حذف المورد بنجاح.');
    }

    public function restore($id): JsonResponse
    {
        $supplier = Supplier::onlyTrashed()->findOrFail($id);

        $this->supplierService->restoreSupplier($supplier);

        return $this->successResponse(
            new SupplierResource($supplier->fresh()),
            'تم استعادة المورد بنجاح.'
        );
    }

    public function forceDelete(DeleteSupplierRequest $request, $id): JsonResponse
    {
        $supplier = Supplier::withTrashed()->findOrFail($id);

        $this->supplierService->forceDeleteSupplier($supplier);

        return $this->successResponse([], 'تم الحذف النهائي للمورد بنجاح.');
    }

    public function deleteImpact($id): JsonResponse
    {
        $supplier = Supplier::withTrashed()->findOrFail($id);

        $affectedProductsCount = Product::withTrashed()
            ->where('supplier_id', $supplier->id)
            ->count();

        return $this->successResponse([
            'products_count' => $affectedProductsCount,
        ], 'بيانات تأثير الحذف.');
    }

    public function verify(Supplier $supplier): JsonResponse
    {
        $supplier->update(['is_verified' => true]);

        return $this->successResponse(
            new SupplierResource($supplier->fresh()),
            'تم توثيق المورد بنجاح.'
        );
    }

    public function unverify(Supplier $supplier): JsonResponse
    {
        $supplier->update(['is_verified' => false]);

        return $this->successResponse(
            new SupplierResource($supplier->fresh()),
            'تم إلغاء توثيق المورد بنجاح.'
        );
    }
}
