<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductImageRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use App\Support\QueryContext;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class ProductImageController extends Controller
{
    use ApiResponseTrait;

    public function __construct(protected ProductService $productService) {}

    public function store(StoreProductImageRequest $request, $productId): JsonResponse
    {
        // Image mutations require an active Product (trashed => 404).
        $product = Product::findOrFail($productId);

        $this->productService->addImage($product, $request->file('image'));

        return $this->successResponse(
            new ProductResource($product->fresh(['images'])->loadResourceRelations([], QueryContext::ADMIN)),
            'تم إضافة الصورة بنجاح.',
            201
        );
    }

    public function destroy($productId, $imageId): JsonResponse
    {
        $product = Product::findOrFail($productId);
        $image = $product->images()->findOrFail($imageId);

        $this->productService->deleteImage($product, $image);

        return $this->successResponse(
            new ProductResource($product->fresh(['images'])->loadResourceRelations([], QueryContext::ADMIN)),
            'تم حذف الصورة بنجاح.'
        );
    }

    public function setPrimary($product, $image): JsonResponse
    {
        $productModel = Product::findOrFail($product);
        $targetImage = $productModel->images()->findOrFail($image);

        $changed = $this->productService->setPrimaryImage($productModel, $targetImage);

        return $this->successResponse(
            new ProductResource($productModel->fresh(['images'])->loadResourceRelations([], QueryContext::ADMIN)),
            $changed ? 'تم تعيين الصورة كصورة رئيسية بنجاح.' : 'الصورة هي الصورة الرئيسية بالفعل.'
        );
    }

    public function changePrimary(StoreProductImageRequest $request, $productId): JsonResponse
    {
        $product = Product::findOrFail($productId);
        $primaryImage = $product->images()->where('is_primary', true)->first();

        if (! $primaryImage) {
            return $this->errorResponse('المنتج لا يحتوي على صورة رئيسية لتغييرها.', null, 404);
        }

        $this->productService->replacePrimaryImage($product, $primaryImage, $request->file('image'));

        return $this->successResponse(
            new ProductResource($product->fresh(['images'])->loadResourceRelations([], QueryContext::ADMIN)),
            'تم تغيير الصورة الرئيسية بنجاح.'
        );
    }
}
