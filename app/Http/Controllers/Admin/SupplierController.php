<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\AdminSupplierIndexRequest;
use App\Http\Requests\Supplier\DeleteSupplierRequest;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Http\Requests\Supplier\SupplierGetRequest;
use App\Http\Requests\Supplier\UpdateSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\LifecycleService;
use App\Services\SupplierService;
use App\Support\LimitPolicy;
use App\Support\QueryContext;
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

    public function index(AdminSupplierIndexRequest $request): JsonResponse
    {
        $query = Supplier::query()->applyIndexFilters($request, 'admin');
        $this->applyVerifiedFilter($query, $request);
        $totalCount = (clone $query)->distinct()->count('suppliers.id');
        $query->applyIndexSort('admin', $request);

        $suppliers = $query->paginateOrLimit($request);

        if ($request->has('includes') && in_array('categories', $request->includes)) {
            app(SupplierService::class)->loadDerivedCategories($suppliers, 'admin', LimitPolicy::previewLimit($request, 'categories'));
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

    public function trashed(AdminSupplierIndexRequest $request): JsonResponse
    {
        $baseQuery = Supplier::onlyTrashed();
        $totalTrashed = (clone $baseQuery)->count('suppliers.id');

        $query = (clone $baseQuery)->applyIndexFilters($request, 'trashed');
        $this->applyVerifiedFilter($query, $request);
        $totalCount = (clone $query)->distinct()->count('suppliers.id');
        $query->applyIndexSort('trashed', $request);

        $suppliers = $query->paginateOrLimit($request);

        if ($request->has('includes') && in_array('categories', $request->includes)) {
            app(SupplierService::class)->loadDerivedCategories($suppliers, 'trashed', LimitPolicy::previewLimit($request, 'categories'));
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
            $request->file('cover'),
            $request->file('catalog_cover')
        );

        return $this->successResponse(
            new SupplierResource(Supplier::findForResource($supplier->id, QueryContext::ADMIN)),
            'تم إنشاء المورد بنجاح.',
            201
        );
    }

    public function show(SupplierGetRequest $request, Supplier $supplier): JsonResponse
    {
        $supplier = Supplier::findForResource(
            $supplier->id,
            QueryContext::ADMIN,
            $request->contextIncludes(),
            $request->previewLimits()
        );

        if ($request->wantsCategories()) {
            app(SupplierService::class)->loadDerivedCategories($supplier, 'admin', LimitPolicy::previewLimit($request, 'categories'));
        }

        return $this->successResponse(
            new SupplierResource($supplier),
            'تم جلب المورد بنجاح.'
        );
    }

    /**
     * Explicit Trashed Show: resolves ONLY a soft-deleted Supplier (active => 404), with
     * provenance-aware Trashed counts and (optionally) its bounded derived categories.
     */
    public function showTrashed(SupplierGetRequest $request, $id): JsonResponse
    {
        $supplier = Supplier::findForResource(
            (int) $id,
            QueryContext::TRASHED,
            $request->contextIncludes(),
            $request->previewLimits()
        );

        if ($request->wantsCategories()) {
            app(SupplierService::class)->loadDerivedCategories($supplier, QueryContext::TRASHED, LimitPolicy::previewLimit($request, 'categories'));
        }

        return $this->successResponse(
            new SupplierResource($supplier),
            'تم جلب المورد المحذوف بنجاح.'
        );
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $supplier = $this->supplierService->updateSupplier(
            $supplier,
            $request->validated(),
            $request->file('logo'),
            $request->file('cover'),
            $request->file('catalog_cover')
        );

        return $this->successResponse(
            new SupplierResource(Supplier::findForResource($supplier->id, QueryContext::ADMIN)),
            'تم تحديث المورد بنجاح.'
        );
    }

    public function hide(Supplier $supplier): JsonResponse
    {
        $this->supplierService->hideSupplier($supplier);

        return $this->successResponse(
            new SupplierResource(Supplier::findForResource($supplier->id, QueryContext::ADMIN)),
            'تم إخفاء المورد بنجاح.'
        );
    }

    public function showEndpoint(LifecycleService $lifecycle, Supplier $supplier): JsonResponse
    {
        // External causes keep it hidden: 409, nothing removed.
        $blockers = $lifecycle->externalVisibilityBlockers($supplier);

        if (! empty($blockers)) {
            return $this->visibilityBlockedResponse('المورد', $blockers);
        }

        $this->supplierService->showSupplier($supplier);

        return $this->successResponse(
            new SupplierResource(Supplier::findForResource($supplier->id, QueryContext::ADMIN)),
            'تم إظهار المورد بنجاح.'
        );
    }

    public function destroy(DeleteSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $this->supplierService->softDeleteSupplier($supplier);

        // The deleted Resource with provenance-aware Trashed counts.
        return $this->successResponse(
            new SupplierResource(Supplier::findForResource($supplier->id, QueryContext::TRASHED)),
            'تم حذف المورد بنجاح.'
        );
    }

    public function restore($id): JsonResponse
    {
        $supplier = Supplier::onlyTrashed()->findOrFail($id);

        $this->supplierService->restoreSupplier($supplier);

        // A successful restore leaves the Supplier active; prepare it in Admin context.
        // (If another deletion cause still applied it would remain trashed: returned unprepared, as before.)
        $supplier = $supplier->fresh();

        if (! $supplier->trashed()) {
            $supplier = Supplier::findForResource($supplier->id, QueryContext::ADMIN);
        }

        return $this->successResponse(
            new SupplierResource($supplier),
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
        $this->supplierService->setVerified($supplier, true);

        return $this->successResponse(
            new SupplierResource(Supplier::findForResource($supplier->id, QueryContext::ADMIN)),
            'تم توثيق المورد بنجاح.'
        );
    }

    public function unverify(Supplier $supplier): JsonResponse
    {
        $this->supplierService->setVerified($supplier, false);

        return $this->successResponse(
            new SupplierResource(Supplier::findForResource($supplier->id, QueryContext::ADMIN)),
            'تم إلغاء توثيق المورد بنجاح.'
        );
    }

    /**
     * Admin `verified` filter (index and trash): applied before total_count and pagination.
     */
    private function applyVerifiedFilter($query, AdminSupplierIndexRequest $request): void
    {
        match ($request->verifiedFilter()) {
            true => $query->verified(),
            false => $query->unverified(),
            null => null,
        };
    }
}
