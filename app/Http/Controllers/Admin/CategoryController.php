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
use App\Services\LifecycleService;
use App\Support\LimitPolicy;
use App\Support\QueryContext;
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
        return $this->categoryCollection($request, 'تم جلب التصنيفات بنجاح.');
    }

    /**
     * Direct (non-soft-deleted, hidden included) Children of an active Parent:
     * the Admin Category Index constrained to that Parent.
     */
    public function children(CategoryIndexRequest $request, Category $category): JsonResponse
    {
        // A Child has no Children: not found (never reinterpreted as its siblings).
        abort_unless($category->parent_id === null, 404);

        $request->query->remove('parent_only');
        $request->query->set('parent_id', $category->id);

        return $this->categoryCollection($request, 'تم جلب التصنيفات الفرعية بنجاح.');
    }

    /**
     * Canonical Admin active Category collection (filters, counts, sort, pagination).
     */
    private function categoryCollection(CategoryIndexRequest $request, string $message): JsonResponse
    {
        $query = Category::query()->applyIndexFilters($request, 'admin');
        $totalCount = (clone $query)->distinct()->count('categories.id');
        $query->applyIndexSort('admin');

        $categories = $query->paginateOrLimit($request);

        $data = $this->formatCollectionResponse(
            CategoryResource::collection($categories),
            ['total_count' => $totalCount]
        );

        return $this->successResponse($data, $message);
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

    //     $categories = $query->paginateOrLimit($request);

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
                'trashed'
            );

        $totalCount = (clone $query)
            ->distinct()
            ->count('categories.id');

        $query
            ->orderByDesc('deleted_at')
            ->orderByDesc('id');

        $categories = $query->paginateOrLimit($request);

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

        $category = Category::findForResource(
            $category->id,
            QueryContext::ADMIN,
            $category->parent_id !== null ? ['parent'] : []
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
                ['parent', 'children', 'products']
            ));
        }

        $category = Category::findForResource(
            $category->id,
            QueryContext::ADMIN,
            $includes,
            LimitPolicy::previewLimits($request, ['children', 'products'])
        );

        return $this->successResponse(
            new CategoryResource($category),
            'تم جلب التصنيف بنجاح.'
        );
    }

    /**
     * Explicit Trashed Show: resolves ONLY the requested soft-deleted Category (active => 404),
     * whether it is shown nested (Case A), standalone (Case B) or both (Case C) in the collection.
     */
    public function showTrashed(CategoryGetRequest $request, $id): JsonResponse
    {
        $includes = [];

        if ($request->has('includes') && is_array($request->includes)) {
            $includes = array_values(array_intersect(
                $request->includes,
                ['parent', 'children', 'products']
            ));
        }

        $category = Category::findForResource(
            (int) $id,
            QueryContext::TRASHED,
            $includes,
            LimitPolicy::previewLimits($request, ['children', 'products'])
        );

        return $this->successResponse(
            new CategoryResource($category),
            'تم جلب التصنيف المحذوف بنجاح.'
        );
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category = $this->categoryService->updateCategory(
            $category,
            $request->validated(),
            $request->file('image')
        );

        // Final persisted state (after any re-parenting / conversion).
        $category = Category::findForResource(
            $category->id,
            QueryContext::ADMIN,
            $category->parent_id !== null ? ['parent'] : []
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
            new CategoryResource(Category::findForResource($category->id, QueryContext::ADMIN)),
            'تم إخفاء التصنيف بنجاح.'
        );
    }

    public function showEndpoint(LifecycleService $lifecycle, Category $category): JsonResponse
    {
        // External causes (e.g. a hidden Parent) keep it hidden: 409, nothing removed.
        $blockers = $lifecycle->externalVisibilityBlockers($category);

        if (! empty($blockers)) {
            return $this->visibilityBlockedResponse('التصنيف', $blockers);
        }

        $this->categoryService->showCategory($category);

        return $this->successResponse(
            new CategoryResource(Category::findForResource($category->id, QueryContext::ADMIN)),
            'تم إظهار التصنيف بنجاح.'
        );
    }

    public function destroy(DeleteCategoryRequest $request, Category $category): JsonResponse
    {
        $this->categoryService->softDeleteCategory($category);

        // The deleted Resource with provenance-aware Trashed counts.
        return $this->successResponse(
            new CategoryResource(Category::findForResource($category->id, QueryContext::TRASHED)),
            'تم حذف التصنيف بنجاح.'
        );
    }

    public function restore($id): JsonResponse
    {
        $category = Category::onlyTrashed()->findOrFail($id);

        $this->categoryService->restoreCategory($category);

        // A successful restore leaves the Category active; prepare it in Admin context.
        // (If another deletion cause still applied it would remain trashed: returned unprepared, as before.)
        $category = $category->fresh();

        if (! $category->trashed()) {
            $category = Category::findForResource($category->id, QueryContext::ADMIN);
        }

        return $this->successResponse(
            new CategoryResource($category),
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
