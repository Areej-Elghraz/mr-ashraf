<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\CategoryIndexRequest;
use App\Http\Requests\Product\ProductIndexRequest;
use App\Http\Requests\Supplier\SupplierIndexRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\SupplierResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\SupplierService;
use App\Support\LimitPolicy;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\CursorPaginator;

class NestedProductController extends Controller
{
    use ApiResponseTrait;

    public function indexBySupplier(ProductIndexRequest $request, $supplierId): JsonResponse
    {
        $request->merge(['supplier_ids' => [$supplierId]]);
        $controller = app(ProductController::class);

        return $controller->index($request);
    }

    public function indexByCategory(ProductIndexRequest $request, $categoryId): JsonResponse
    {
        $request->merge(['category_ids' => [$categoryId]]);
        $controller = app(ProductController::class);

        return $controller->index($request);
    }

    // public function similarProducts(ProductIndexRequest $request, $productId): JsonResponse
    // {
    //     $product = Product::publiclyEligible()->findOrFail($productId);
    //     $request->merge(['category_ids' => [$product->category_id]]);

    //     // We need a way to exclude the current product. We can just add it to the query or add a param.
    //     // The easiest way without modifying ProductController is to intercept it, but ProductController
    //     // doesn't have an exclude_ids filter yet. Let's do it directly here using cursorPaginate.

    //     $query = Product::query()->publiclyEligible()
    //         ->where('id', '!=', $productId)
    //         ->where('category_id', $product->category_id)
    //         ->applyIndexFilters($request, true);

    //     $totalCount = (clone $query)->count();
    //     $query->applyIndexSort($request);

    //     $products = $query->paginateOrLimit($request);
    //     $data = ProductResource::formatCollectionData($products);
    //     $data['meta']['total_count'] = $totalCount;

    //     return $this->successResponse(
    //         $data,
    //         'تم جلب المنتجات المشابهة بنجاح.'
    //     );
    // }

    public function similarProducts(ProductIndexRequest $request, $productId): JsonResponse
    {
        $product = Product::publiclyEligible()->findOrFail($productId);
        $referenceTime = Product::resolveFeaturedReferenceTime($request);

        $query = Product::query()
            ->publiclyEligible()
            ->where('id', '!=', $productId)
            ->where('category_id', $product->category_id)
            ->applyIndexFilters($request, 'public', $referenceTime);

        $totalCount = (clone $query)->distinct()->count('products.id');
        $query->applyIndexSort($request, $referenceTime);

        $products = $query->paginateOrLimit($request);
        $data = ProductResource::formatCollectionData($products, $products instanceof CursorPaginator ? $referenceTime : null);
        $data['meta']['total_count'] = $totalCount;

        return $this->successResponse(
            $data,
            'تم جلب المنتجات المشابهة بنجاح.'
        );
    }

    // public function supplierOtherProducts(ProductIndexRequest $request, $productId): JsonResponse
    // {
    //     $product = Product::publiclyEligible()->findOrFail($productId);

    //     $query = Product::query()->publiclyEligible()
    //         ->where('id', '!=', $productId)
    //         ->where('supplier_id', $product->supplier_id)
    //         ->where('category_id', '!=', $product->category_id)
    //         ->applyIndexFilters($request, true);

    //     $totalCount = (clone $query)->count();
    //     $query->applyIndexSort($request);

    //     $products = $query->paginateOrLimit($request);
    //     $data = ProductResource::formatCollectionData($products);
    //     $data['meta']['total_count'] = $totalCount;

    //     return $this->successResponse(
    //         $data,
    //         'تم جلب منتجات أخرى للمورد بنجاح.'
    //     );
    // }

    public function supplierOtherProducts(ProductIndexRequest $request, $productId): JsonResponse
    {
        $product = Product::publiclyEligible()->findOrFail($productId);
        $referenceTime = Product::resolveFeaturedReferenceTime($request);

        $query = Product::query()->publiclyEligible()
            ->where('id', '!=', $productId)
            ->where('supplier_id', $product->supplier_id)
            ->where('category_id', '!=', $product->category_id)
            ->applyIndexFilters($request, 'public', $referenceTime);

        $totalCount = (clone $query)->distinct()->count('products.id');
        $query->applyIndexSort($request, $referenceTime);

        $products = $query->paginateOrLimit($request);
        $data = ProductResource::formatCollectionData($products, $products instanceof CursorPaginator ? $referenceTime : null);
        $data['meta']['total_count'] = $totalCount;

        return $this->successResponse(
            $data,
            'تم جلب منتجات أخرى للمورد بنجاح.'
        );
    }

    // public function suppliersByCategory(SupplierIndexRequest $request, $categoryId): JsonResponse
    // {
    //     // Category Suppliers
    //     // Derive Suppliers through Products.
    //     // Public results must be derived through canonical publicly eligible Products and eligible Suppliers.

    //     $query = Supplier::public()->whereHas('products', function ($q) use ($categoryId) {
    //         $q->publiclyEligible()->where(function ($sub) use ($categoryId) {
    //             $sub->where('category_id', $categoryId)
    //                 ->orWhereHas('category', function ($c) use ($categoryId) {
    //                     $c->where('parent_id', $categoryId);
    //                 });
    //         });
    //     });

    //     // Apply shared filters/sort
    //     $query->applyIndexFilters($request, true);

    //     $totalCount = (clone $query)->count();

    //     $query->applyIndexSort(true);

    //     $suppliers = $query->paginateOrLimit($request);

    //     if ($request->has('includes') && in_array('categories', $request->includes)) {
    //         app(SupplierService::class)->loadDerivedCategories($suppliers, true);
    //     }

    //     $data = SupplierResource::collection($suppliers)->response()->getData(true);
    //     if (! isset($data['meta'])) {
    //         $data['meta'] = [];
    //     }
    //     $data['meta']['total_count'] = $totalCount;

    //     return $this->successResponse(
    //         $data,
    //         'تم جلب موردي القسم بنجاح.'
    //     );
    // }

    public function suppliersByCategory(SupplierIndexRequest $request, $categoryId): JsonResponse
    {
        // Category Suppliers
        // Derive Suppliers through Products.
        // Public results must be derived through canonical publicly eligible Products
        // and eligible Suppliers.

        $query = Supplier::public()->whereHas('products', function ($q) use ($categoryId) {
            $q->publiclyEligible()->where(function ($sub) use ($categoryId) {
                $sub->where('category_id', $categoryId)
                    ->orWhereHas('category', function ($c) use ($categoryId) {
                        $c->where('parent_id', $categoryId);
                    });
            });
        });

        // Apply shared filters/sort
        $query->applyIndexFilters($request, 'public');
        $totalCount = (clone $query)->distinct()->count('suppliers.id');
        $query->applyIndexSort(true);
        $suppliers = $query->paginateOrLimit($request);

        if ($request->has('includes') && in_array('categories', $request->includes, true)) {
            // app(SupplierService::class)->loadDerivedCategories($suppliers, true);
            app(SupplierService::class)->loadDerivedCategories($suppliers, 'public', LimitPolicy::previewLimit($request, 'categories'));
        }

        $resourceCollection = SupplierResource::collection($suppliers);
        $data = $resourceCollection->response()->getData(true);

        if (! isset($data['data'])) {
            $data = [
                'data' => $resourceCollection->resolve(),
                'meta' => [],
                'links' => [],
            ];
        }

        $data['meta'] = $data['meta'] ?? [];
        $data['links'] = $data['links'] ?? [];

        $data['meta']['total_count'] = $totalCount;
        $data['meta']['count'] = count($data['data']);

        return $this->successResponse(
            $data,
            'تم جلب موردي القسم بنجاح.'
        );
    }

    // public function categoriesBySupplier(CategoryIndexRequest $request, $supplierId): JsonResponse
    // {
    //     $supplier = Supplier::public()->findOrFail($supplierId);

    //     // Inject supplier_id into request to use the canonical scope's relation constraint
    //     $request->merge(['supplier_id' => $supplierId]);

    //     $query = Category::publiclyEligible()->applyIndexFilters($request, 'public');
    //     $totalCount = (clone $query)->count();
    //     $query->applyIndexSort(true);

    //     $categories = $query->paginateOrLimit($request);

    //     $data = CategoryResource::collection($categories)->response()->getData(true);
    //     if (! isset($data['meta'])) {
    //         $data['meta'] = [];
    //     }
    //     $data['meta']['total_count'] = $totalCount;

    //     return $this->successResponse(
    //         $data,
    //         'تم جلب أقسام المورد بنجاح.'
    //     );
    // }

    public function categoriesBySupplier(CategoryIndexRequest $request, $supplierId): JsonResponse
    {
        $supplier = Supplier::public()->findOrFail($supplierId);

        // Use the canonical Category filtering logic for Supplier-derived categories.
        $request->merge(['supplier_id' => $supplierId]);
        $query = Category::publiclyEligible()->applyIndexFilters($request, 'public');
        $totalCount = (clone $query)->distinct()->count('categories.id');
        $query->applyIndexSort('public');
        $categories = $query->paginateOrLimit($request);

        $resourceCollection = CategoryResource::collection($categories);
        $data = $resourceCollection->response()->getData(true);

        if (! isset($data['data'])) {
            $data = [
                'data' => $resourceCollection->resolve(),
                'meta' => [],
                'links' => [],
            ];
        }

        $data['meta'] = $data['meta'] ?? [];
        $data['links'] = $data['links'] ?? [];

        $data['meta']['total_count'] = $totalCount;
        $data['meta']['count'] = count($data['data']);

        return $this->successResponse(
            $data,
            'تم جلب أقسام المورد بنجاح.'
        );
    }
}
