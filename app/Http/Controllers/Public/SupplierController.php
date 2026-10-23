<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\PublicSupplierIndexRequest;
use App\Http\Requests\Supplier\SupplierGetRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Services\SupplierService;
use App\Support\LimitPolicy;
use App\Support\QueryContext;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class SupplierController extends Controller
{
    use ApiResponseTrait;

    public function index(PublicSupplierIndexRequest $request): JsonResponse
    {
        $query = Supplier::public()->applyIndexFilters($request, 'public');

        if ($request->wantsVerifiedOnly()) {
            $query->verified();
        }

        $totalCount = (clone $query)->distinct()->count('suppliers.id');
        $query->applyIndexSort('public', $request);

        $suppliers = $query->paginateOrLimit($request);

        if ($request->has('includes') && in_array('categories', $request->includes)) {
            app(SupplierService::class)->loadDerivedCategories($suppliers, 'public', LimitPolicy::previewLimit($request, 'categories'));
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

    public function show(SupplierGetRequest $request, Supplier $supplier): JsonResponse
    {
        if (! $supplier->is_visible) {
            return $this->errorResponse(
                'المورد غير متاح.',
                null,
                404
            );
        }

        $supplier = Supplier::findForResource(
            $supplier->id,
            QueryContext::PUBLIC,
            $request->contextIncludes(),
            $request->previewLimits()
        );

        if ($request->wantsCategories()) {
            app(SupplierService::class)->loadDerivedCategories($supplier, 'public', LimitPolicy::previewLimit($request, 'categories'));
        }

        return $this->successResponse(
            new SupplierResource($supplier),
            'تم جلب المورد بنجاح.'
        );
    }
}
