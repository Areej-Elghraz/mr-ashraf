<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\CategoryGetRequest;
use App\Http\Requests\Category\CategoryIndexRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\LimitPolicy;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    use ApiResponseTrait;

    public function index(CategoryIndexRequest $request): JsonResponse
    {
        return $this->categoryCollection($request, 'تم جلب التصنيفات بنجاح.');
    }

    /**
     * Direct Children of a publicly eligible, non-empty Parent: the Category Index constrained
     * to that Parent. An eligible Parent whose Children are all empty returns an empty collection.
     */
    public function children(CategoryIndexRequest $request, Category $category): JsonResponse
    {
        $isEligibleParent = Category::publiclyEligible()
            ->withPublicProducts()
            ->whereNull('categories.parent_id')
            ->whereKey($category->id)
            ->exists();

        // Hidden/ineligible/empty Parent, or a Child (Children have no Children): not-public contract.
        if (! $isEligibleParent) {
            return $this->errorResponse(
                'القسم غير متاح.',
                null,
                404
            );
        }

        $request->query->remove('parent_only');
        $request->query->set('parent_id', $category->id);

        return $this->categoryCollection($request, 'تم جلب التصنيفات الفرعية بنجاح.');
    }

    /**
     * Canonical Public Category collection (eligibility, filters, counts, sort, pagination).
     */
    private function categoryCollection(CategoryIndexRequest $request, string $message): JsonResponse
    {
        $query = Category::publiclyEligible()->applyIndexFilters($request, 'public');
        $totalCount = (clone $query)->distinct()->count('categories.id');
        $query->applyIndexSort('public', $request);

        $categories = $query->paginateOrLimit($request);

        $data = $this->formatCollectionResponse(
            CategoryResource::collection($categories),
            ['total_count' => $totalCount]
        );

        return $this->successResponse($data, $message);
    }

    public function show(CategoryGetRequest $request, Category $category): JsonResponse
    {
        $includes = [];

        if ($request->has('includes') && is_array($request->includes)) {
            $includes = array_values(array_intersect(
                $request->includes,
                ['parent', 'children', 'products']
            ));
        }

        $category = Category::publiclyEligible()
            ->withPublicProducts()
            ->prepareResourceContext('public', $includes, LimitPolicy::previewLimits($request, ['children', 'products']))
            ->find($category->id);

        // Hidden or empty Category, or Child under an ineligible Parent: established not-public contract.
        if (! $category) {
            return $this->errorResponse(
                'القسم غير متاح.',
                null,
                404
            );
        }

        return $this->successResponse(
            new CategoryResource($category),
            'تم جلب القسم بنجاح.'
        );
    }
}
