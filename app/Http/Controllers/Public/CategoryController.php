<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\CategoryIndexRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    use ApiResponseTrait;

    public function index(CategoryIndexRequest $request): JsonResponse
    {
        $query = Category::public()->applyIndexFilters($request, true);
        $totalCount = (clone $query)->distinct()->count('categories.id');
        $query->applyIndexSort(true);

        $categories = $query->paginateOrLimit($request, 16);

        $data = $this->formatCollectionResponse(
            CategoryResource::collection($categories),
            ['total_count' => $totalCount]
        );

        return $this->successResponse(
            $data,
            'تم جلب التصنيفات بنجاح.'
        );
    }

    // public function show(Request $request, Category $category): JsonResponse
    // {
    //     $includes = []; // default
    //     if ($request->has('includes') && is_array($request->includes)) {
    //         $includes = array_unique(array_merge($includes, array_intersect($request->includes, ['parent', 'children'])));
    //     }
    //     $category->load($includes);

    //     $category->loadCount([
    //         'products' => function ($q) {
    //             $q->publiclyEligible();
    //         },
    //         'childrenProducts' => function ($q) {
    //             $q->publiclyEligible();
    //         },
    //         'children' => function ($q) {
    //             $q->public();
    //         },
    //     ]);

    //     return $this->successResponse(
    //         new CategoryResource($category),
    //         'تم جلب القسم بنجاح.'
    //     );
    // }

    public function show(Request $request, Category $category): JsonResponse
    {
        if (! $category->is_visible) {
            return $this->errorResponse(
                'القسم غير متاح.',
                null,
                404
            );
        }

        $includes = [];

        if ($request->has('includes') && is_array($request->includes)) {
            $includes = array_values(array_intersect(
                $request->includes,
                ['parent', 'children']
            ));
        }

        $category = Category::public()
            ->prepareResourceContext('public', $includes)
            ->findOrFail($category->id);

        return $this->successResponse(
            new CategoryResource($category),
            'تم جلب القسم بنجاح.'
        );
    }
}
