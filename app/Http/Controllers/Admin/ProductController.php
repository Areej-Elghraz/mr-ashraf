<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\DeleteProductRequest;
use App\Http\Requests\Product\ProductGetRequest;
use App\Http\Requests\Product\ProductIndexRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use App\Services\LifecycleService;
use App\Services\ProductService;
use App\Support\QueryContext;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    use ApiResponseTrait;

    private const DELETED_PARENT_CATEGORY_MESSAGE = 'لا يمكن ربط المنتج بتصنيف تصنيفه الرئيسي محذوف.';

    public function __construct(protected ProductService $productService) {}

    // public function index(ProductIndexRequest $request): JsonResponse
    // {
    //     $query = Product::query()->withTrashed()->applyIndexFilters($request, false);
    //     $totalCount = (clone $query)->distinct()->count('products.id');
    //     $query->applyIndexSort($request);
    //     $products = $query->paginateOrLimit($request);

    //     $data = ProductResource::formatCollectionData($products);
    //     $data['meta']['total_count'] = $totalCount;

    //     return $this->successResponse(
    //         $data,
    //         'تم جلب المنتجات بنجاح.'
    //     );
    // }

    public function index(ProductIndexRequest $request): JsonResponse
    {
        $referenceTime = Product::resolveFeaturedReferenceTime($request);

        $query = Product::query()->applyIndexFilters($request, 'admin', $referenceTime);
        $totalCount = (clone $query)->distinct()->count('products.id');

        $query->applyIndexSort($request, $referenceTime);
        $products = $query->paginateOrLimit($request);
        $data = ProductResource::formatCollectionData($products, $products instanceof CursorPaginator ? $referenceTime : null);
        $data['meta']['total_count'] = $totalCount;

        return $this->successResponse(
            $data,
            'تم جلب المنتجات بنجاح.'
        );
    }

    // public function trashed(ProductIndexRequest $request): JsonResponse
    // {
    //     $baseQuery = Product::onlyTrashed();
    //     $totalTrashed = (clone $baseQuery)->count('products.id');

    //     $query = (clone $baseQuery)->applyIndexFilters($request, false);
    //     $totalCount = (clone $query)->distinct()->count('products.id');

    //     $query->applyIndexSort($request);
    //     $products = $query->paginateOrLimit($request);
    //     $data = ProductResource::formatCollectionData($products);

    //     // Trashed total
    //     $data['meta']['total_trashed'] = $totalTrashed;
    //     $data['meta']['total_count'] = $totalCount;

    //     return $this->successResponse(
    //         $data,
    //         'تم جلب المنتجات المحذوفة بنجاح.'
    //     );
    // }

    public function trashed(ProductIndexRequest $request): JsonResponse
    {
        $referenceTime = Product::resolveFeaturedReferenceTime($request);

        $baseQuery = Product::onlyTrashed();

        $totalTrashed = (clone $baseQuery)
            ->distinct()
            ->count('products.id');

        $query = (clone $baseQuery)->applyIndexFilters(
            $request,
            'trashed',
            $referenceTime
        );

        $totalCount = (clone $query)
            ->distinct()
            ->count('products.id');

        $query->applyIndexSort($request, $referenceTime);

        $products = $query->paginateOrLimit($request);

        $data = ProductResource::formatCollectionData(
            $products,
            $products instanceof CursorPaginator
                ? $referenceTime
                : null
        );

        $data['meta']['total_trashed'] = $totalTrashed;
        $data['meta']['total_count'] = $totalCount;

        return $this->successResponse(
            $data,
            'تم جلب المنتجات المحذوفة بنجاح.'
        );
    }

    // public function trashed(ProductIndexRequest $request): JsonResponse
    // {
    //     $referenceTime = Product::resolveFeaturedReferenceTime($request);

    //     $baseQuery = Product::onlyTrashed();
    //     $totalTrashed = (clone $baseQuery)->distinct()->count('products.id');

    //     $query = (clone $baseQuery)->applyIndexFilters($request, 'trashed', $referenceTime);
    //     $totalCount = (clone $query)->distinct()->count('products.id');

    //     $query->applyIndexSort($request, $referenceTime);
    //     $products = $query->paginateOrLimit($request);
    //     $data = ProductResource::formatCollectionData($products, $products instanceof CursorPaginator ? $referenceTime : null);

    //     // Trashed total
    //     $data['meta']['total_trashed'] = $totalTrashed;
    //     $data['meta']['total_count'] = $totalCount;

    //     return $this->successResponse(
    //         $data,
    //         'تم جلب المنتجات المحذوفة بنجاح.'
    //     );
    // }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $category = Category::with(['parent' => fn ($q) => $q->withTrashed()])->find($request->category_id);
        if ($category && $category->parent_id && $category->parent && $category->parent->trashed()) {
            throw ValidationException::withMessages([
                'category_id' => self::DELETED_PARENT_CATEGORY_MESSAGE,
            ]);
        }

        $product = $this->productService->createProduct($request->validated());

        $product->loadResourceRelations(['supplier', 'category', 'images', 'deliveryAreas'], 'admin');

        return $this->successResponse(
            new ProductResource($product),
            'تم إضافة المنتج بنجاح.',
            201
        );
    }

    // public function show(ProductGetRequest $request, $id): JsonResponse
    // {
    //     $product = Product::findOrFail($id);

    //     if ($request->has('includes')) {
    //         $includes = array_unique(array_intersect($request->includes, ['supplier', 'category', 'images', 'deliveryAreas']));
    //         $product->load($includes);
    //     }

    //     return $this->successResponse(
    //         new ProductResource($product),
    //         'تم جلب تفاصيل المنتج بنجاح.'
    //     );
    // }

    public function show(ProductGetRequest $request, $id): JsonResponse
    {
        $includes = [];

        if ($request->has('includes') && is_array($request->includes)) {
            $includes = array_values(array_intersect($request->includes, ['supplier', 'category', 'images', 'deliveryAreas']));
        }

        $query = Product::query()->withResourceRelations($includes, 'admin');

        $product = $query->findOrFail($id);

        return $this->successResponse(
            new ProductResource($product),
            'تم جلب تفاصيل المنتج بنجاح.'
        );
    }

    /**
     * Explicit Trashed Show: resolves ONLY a soft-deleted Product (active => 404) and prepares
     * its relationships in the Trashed context (soft-deleted dependencies stay visible).
     */
    public function showTrashed(ProductGetRequest $request, $id): JsonResponse
    {
        $includes = [];

        if ($request->has('includes') && is_array($request->includes)) {
            $includes = array_values(array_intersect($request->includes, ['supplier', 'category', 'images', 'deliveryAreas']));
        }

        $product = Product::onlyTrashed()
            ->withResourceRelations($includes, QueryContext::TRASHED)
            ->findOrFail($id);

        return $this->successResponse(
            new ProductResource($product),
            'تم جلب تفاصيل المنتج المحذوف بنجاح.'
        );
    }

    public function update(UpdateProductRequest $request, $id): JsonResponse
    {
        // A trashed Product must be restored before it can be mutated (404).
        $product = Product::findOrFail($id);

        if ($request->has('category_id')) {
            $category = Category::with(['parent' => fn ($q) => $q->withTrashed()])->find($request->category_id);
            if ($category && $category->parent_id && $category->parent && $category->parent->trashed()) {
                throw ValidationException::withMessages([
                    'category_id' => self::DELETED_PARENT_CATEGORY_MESSAGE,
                ]);
            }
        }

        $product = $this->productService->updateProduct($product, $request->validated())->fresh();

        $product->loadResourceRelations(
            ['supplier', 'category', 'images', 'deliveryAreas'],
            QueryContext::ADMIN
        );

        return $this->successResponse(
            new ProductResource($product),
            'تم تحديث المنتج بنجاح.'
        );
    }

    public function hide($id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $this->productService->hideProduct($product);

        return $this->successResponse(
            new ProductResource($product->fresh()),
            'تم إخفاء المنتج بنجاح.'
        );
    }

    public function showProduct(LifecycleService $lifecycle, $id): JsonResponse
    {
        $product = Product::findOrFail($id);

        // External causes (Supplier/Category/Parent) keep it hidden: 409, nothing removed.
        $blockers = $lifecycle->externalVisibilityBlockers($product);

        if (! empty($blockers)) {
            return $this->visibilityBlockedResponse('المنتج', $blockers);
        }

        $this->productService->showProduct($product);
        $product->refresh();

        return $this->successResponse(
            new ProductResource($product),
            'تم إظهار المنتج بنجاح.'
        );
    }

    // public function cancelFeatured($id): JsonResponse
    // {
    //     $product = Product::withTrashed()->findOrFail($id);

    //     if ($product->featured_cancelled_at !== null) {
    //         return $this->successResponse(
    //             new ProductResource($product->fresh()),
    //             'المنتج ملغى تمييزه مسبقاً.'
    //         );
    //     }

    //     if (! $product->featured_from && ! $product->featured_until) {
    //         throw ValidationException::withMessages([
    //             'featured' => 'المنتج غير مميز أو مجدول كمنتج مميز.',
    //         ]);
    //     }

    //     if ($product->featured_until && $product->featured_until < now()) {
    //         throw ValidationException::withMessages([
    //             'featured' => 'لا يمكن إلغاء تمييز منتج انتهت فترة تمييزه.',
    //         ]);
    //     }

    //     $product->featured_cancelled_at = now();
    //     $product->save();

    //     return $this->successResponse(
    //         new ProductResource($product->fresh()),
    //         'تم إلغاء تمييز المنتج بنجاح.'
    //     );
    // }

    public function cancelFeatured($id): JsonResponse
    {
        $product = Product::findOrFail($id);

        if ($product->featured_cancelled_at !== null) {
            return $this->successResponse(
                new ProductResource($product->fresh()),
                'المنتج ملغى تمييزه مسبقاً.'
            );
        }

        if (! $product->featured_from || ! $product->featured_until) {
            throw ValidationException::withMessages([
                'featured' => 'المنتج غير مميز أو لا يملك فترة تمييز مكتملة.',
            ]);
        }

        if ($product->featured_until->lt(now())) {
            throw ValidationException::withMessages([
                'featured' => 'لا يمكن إلغاء تمييز منتج انتهت فترة تمييزه.',
            ]);
        }

        $product->featured_cancelled_at = now();
        $product->save();

        return $this->successResponse(
            new ProductResource($product->fresh()),
            'تم إلغاء تمييز المنتج بنجاح.'
        );
    }

    public function destroy(DeleteProductRequest $request, $id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $this->productService->softDeleteProduct($product);

        // The deleted Resource in its final (Trashed) state.
        return $this->successResponse(
            new ProductResource(Product::onlyTrashed()->findOrFail($product->id)),
            'تم حذف المنتج بنجاح.'
        );
    }

    public function restore($id): JsonResponse
    {
        $product = Product::onlyTrashed()->findOrFail($id);
        $this->productService->restoreProduct($product);

        return $this->successResponse(
            new ProductResource($product->fresh()),
            'تم استعادة المنتج بنجاح.'
        );
    }

    public function forceDelete(DeleteProductRequest $request, $id): JsonResponse
    {
        $product = Product::withTrashed()->findOrFail($id);
        $this->productService->forceDeleteProduct($product);

        return $this->successResponse([], 'تم الحذف النهائي للمنتج بنجاح.');
    }

    public function deleteImpact($id): JsonResponse
    {
        $product = Product::withTrashed()->findOrFail($id);
        $imagesCount = $product->images()->count();

        return $this->successResponse([
            'products_count' => 1,
            'product_images_count' => $imagesCount,
        ], 'بيانات تأثير الحذف.');
    }
}
