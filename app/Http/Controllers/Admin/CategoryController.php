<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\CategoryGetRequest;
use App\Http\Requests\Category\CategoryIndexRequest;
use App\Http\Requests\Category\DeleteCategoryRequest;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Models\Product;
use App\Services\CategoryService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    use ApiResponseTrait;

    private CategoryService $categoryService;

    public function __construct(CategoryService $categoryService)
    {
        $this->categoryService = $categoryService;
    }

    public function index(CategoryIndexRequest $request): JsonResponse
    {
        $query = Category::query()->applyIndexFilters($request, false);
        $totalCount = (clone $query)->distinct()->count('categories.id');
        $query->applyIndexSort(false);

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

    // public function trashed(CategoryIndexRequest $request): JsonResponse
    // {
    //     $baseQuery = Category::onlyTrashed()
    //         ->whereHas('deletionBlocks', function ($q) {
    //             $q->whereColumn('source_type', 'blockable_type')
    //                 ->whereColumn('source_id', 'blockable_id');
    //         });

    //     $totalTrashed = (clone $baseQuery)->count('categories.id');

    //     $query = (clone $baseQuery)->applyIndexFilters($request, false, true);
    //     $totalCount = (clone $query)->distinct()->count('categories.id');
    //     $query->orderByDesc('deleted_at')->orderByDesc('id'); // override sort for trashed

    //     $categories = $query->paginateOrLimit($request, 16);

    //     $data = $this->formatCollectionResponse(
    //         CategoryResource::collection($categories),
    //         [
    //             'total_trashed' => $totalTrashed,
    //             'total_count' => $totalCount,
    //         ]
    //     );

    //     return $this->successResponse(
    //         $data,
    //         'تم جلب التصنيفات المحذوفة بنجاح.'
    //     );
    // }

    public function trashed(CategoryIndexRequest $request): JsonResponse
    {
        $request->merge([
            'includes' => array_values(array_unique(array_merge(
                $request->input('includes', []),
                ['children', 'parent']
            ))),
        ]);

        $allTrashedQuery = Category::onlyTrashed();

        $totalTrashed = (clone $allTrashedQuery)
            ->distinct()
            ->count('categories.id');

        $baseQuery = Category::onlyTrashed()
            ->whereHas('deletionBlocks', function ($q) {
                $q->whereColumn(
                    'source_type',
                    'blockable_type'
                )->whereColumn(
                    'source_id',
                    'blockable_id'
                );
            });

        $query = (clone $baseQuery)
            ->applyIndexFilters(
                $request,
                false,
                true
            );

        $totalCount = (clone $query)
            ->distinct()
            ->count('categories.id');

        $query
            ->orderByDesc('deleted_at')
            ->orderByDesc('id');

        $categories = $query->paginateOrLimit(
            $request,
            16
        );

        $data = $this->formatCollectionResponse(
            CategoryResource::collection($categories),
            [
                'total_trashed' => $totalTrashed,
                'total_count' => $totalCount,
            ]
        );

        return $this->successResponse(
            $data,
            'تم جلب التصنيفات المحذوفة بنجاح.'
        );
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categoryService->createCategory(
            $request->validated(),
            $request->file('image')
        );

        return $this->successResponse(
            new CategoryResource($category),
            'تم إنشاء التصنيف بنجاح.',
            201
        );
    }

    // public function show(CategoryGetRequest $request, Category $category): JsonResponse
    // {
    //     $includes = []; // default
    //     if ($request->has('includes') && is_array($request->includes)) {
    //         $includes = array_unique(array_merge($includes, array_intersect($request->includes, ['parent', 'children'])));
    //     }
    //     $category->load($includes);

    //     $category->loadCount([
    //         'products',
    //         'childrenProducts',
    //         'children',
    //     ]);

    //     return $this->successResponse(
    //         new CategoryResource($category),
    //         'تم جلب التصنيف بنجاح.'
    //     );
    // }

    public function show(
        CategoryGetRequest $request,
        Category $category
    ): JsonResponse {
        $includes = [];

        if ($request->has('includes') && is_array($request->includes)) {
            $includes = array_values(array_intersect(
                $request->includes,
                ['parent', 'children']
            ));
        }

        $category = Category::query()
            ->prepareResourceContext('admin', $includes)
            ->findOrFail($category->id);

        return $this->successResponse(
            new CategoryResource($category),
            'تم جلب التصنيف بنجاح.'
        );
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category = $this->categoryService->updateCategory(
            $category,
            $request->validated(),
            $request->file('image')
        );

        return $this->successResponse(
            new CategoryResource($category),
            'تم تحديث التصنيف بنجاح.'
        );
    }

    public function hide(Category $category): JsonResponse
    {
        $this->categoryService->hideCategory($category);

        return $this->successResponse(
            new CategoryResource($category->fresh()),
            'تم إخفاء التصنيف بنجاح.'
        );
    }

    public function showEndpoint(Category $category): JsonResponse
    {
        $this->categoryService->showCategory($category);

        return $this->successResponse(
            new CategoryResource($category->fresh()),
            'تم إظهار التصنيف بنجاح.'
        );
    }

    public function destroy(DeleteCategoryRequest $request, Category $category): JsonResponse
    {
        $this->categoryService->softDeleteCategory($category);

        return $this->successResponse([], 'تم حذف التصنيف بنجاح.');
    }

    public function restore($id): JsonResponse
    {
        $category = Category::onlyTrashed()->findOrFail($id);

        $this->categoryService->restoreCategory($category);

        return $this->successResponse(
            new CategoryResource($category->fresh()),
            'تم استعادة التصنيف بنجاح.'
        );
    }

    public function forceDelete(DeleteCategoryRequest $request, $id): JsonResponse
    {
        $category = Category::withTrashed()->findOrFail($id);

        $this->categoryService->forceDeleteCategory($category);

        return $this->successResponse([], 'تم الحذف النهائي للتصنيف بنجاح.');
    }

    public function deleteImpact($id): JsonResponse
    {
        $category = Category::withTrashed()->findOrFail($id);

        $activeAndTrashedChildrenIds = $category->children()->withTrashed()->pluck('id');
        $affectedCategoryIds = $activeAndTrashedChildrenIds->push($category->id)->toArray();

        $affectedProductsCount = Product::withTrashed()
            ->whereIn('category_id', $affectedCategoryIds)
            ->count();

        return $this->successResponse([
            'categories_count' => count($affectedCategoryIds),
            'products_count' => $affectedProductsCount,
        ], 'بيانات تأثير الحذف.');
    }
}
