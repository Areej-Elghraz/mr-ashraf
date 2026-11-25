<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\ProductGetRequest;
use App\Http\Requests\Product\ProductIndexRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\CursorPaginator;

class ProductController extends Controller
{
    use ApiResponseTrait;

    public function index(ProductIndexRequest $request): JsonResponse
    {
        $referenceTime = Product::resolveFeaturedReferenceTime($request);

        $query = Product::query()->publiclyEligible()->applyIndexFilters($request, 'public', $referenceTime);
        $totalCount = (clone $query)->distinct()->count('products.id');
        $filterableCount = Product::filterableCount($query);

        $query->applyIndexSort($request, $referenceTime, 'public');
        $products = $query->paginateOrLimit($request);
        $data = ProductResource::formatCollectionData($products, $products instanceof CursorPaginator ? $referenceTime : null);
        $data['meta']['total_count'] = $totalCount;
        $data['meta']['filterable_count'] = $filterableCount;

        return $this->successResponse(
            $data,
            'تم جلب المنتجات بنجاح.'
        );
    }

    public function show(ProductGetRequest $request, $id): JsonResponse
    {
        $includes = [];

        if ($request->has('includes') && is_array($request->includes)) {
            $includes = array_values(array_intersect(
                $request->includes,
                [
                    'supplier',
                    'category',
                    'images',
                    'mainImage',
                    'galleryImages',
                    'deliveryAreas',
                ]
            ));
        }

        $product = Product::query()
            ->publiclyEligible()
            ->withResourceRelations($includes, 'public')
            ->findOrFail($id);

        return $this->successResponse(
            new ProductResource($product),
            'تم جلب تفاصيل المنتج بنجاح.'
        );
    }
}
