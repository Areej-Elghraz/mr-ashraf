<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductImageRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ProductImageController extends Controller
{
    use ApiResponseTrait;

    public function store(StoreProductImageRequest $request, $productId): JsonResponse
    {
        $product = Product::withTrashed()->findOrFail($productId);

        if ($product->images()->count() >= 4) {
            throw ValidationException::withMessages([
                'image' => 'المنتج يحتوي بالفعل على الحد الأقصى من الصور وهو 4.',
            ]);
        }

        $path = $request->file('image')->store('product_images', 'public');

        try {
            DB::beginTransaction();

            // If it's somehow the very first image (due to past deletes), make it primary
            $isPrimary = $product->images()->count() === 0;

            $product->images()->create([
                'path' => $path,
                'is_primary' => $isPrimary,
            ]);

            DB::commit();

            return $this->successResponse(
                new ProductResource($product->fresh(['images'])),
                'تم إضافة الصورة بنجاح.',
                201
            );
        } catch (Exception $e) {
            DB::rollBack();
            Storage::disk('public')->delete($path);
            throw $e;
        }
    }

    public function destroy($productId, $imageId): JsonResponse
    {
        $product = Product::withTrashed()->findOrFail($productId);
        $image = $product->images()->findOrFail($imageId);

        if ($product->images()->count() <= 1) {
            throw ValidationException::withMessages([
                'image' => 'لا يمكن حذف الصورة الوحيدة للمنتج.',
            ]);
        }

        if ($image->is_primary) {
            throw ValidationException::withMessages([
                'image' => 'لا يمكن حذف الصورة الرئيسية. قم بتعيين صورة أخرى كرئيسية أولاً.',
            ]);
        }

        $path = $image->path;

        DB::transaction(function () use ($image) {
            $image->delete();
        });

        try {
            Storage::disk('public')->delete($path);
        } catch (Exception $e) {
            Log::error("Failed to delete physical image file: {$path}");
        }

        return $this->successResponse(
            new ProductResource($product->fresh(['images'])),
            'تم حذف الصورة بنجاح.'
        );
    }

    public function setPrimary($product, $image): JsonResponse
    {
        $productModel = Product::withTrashed()->findOrFail($product);
        $targetImage = $productModel->images()->findOrFail($image);

        if ($targetImage->is_primary) {
            return $this->successResponse(
                new ProductResource($productModel->fresh(['images'])),
                'الصورة هي الصورة الرئيسية بالفعل.'
            );
        }

        DB::transaction(function () use ($productModel, $targetImage) {
            $productModel->images()->update(['is_primary' => false]);
            $targetImage->update(['is_primary' => true]);
        });

        return $this->successResponse(
            new ProductResource($productModel->fresh(['images'])),
            'تم تعيين الصورة كصورة رئيسية بنجاح.'
        );
    }

    public function changePrimary(StoreProductImageRequest $request, $productId): JsonResponse
    {
        $product = Product::findOrFail($productId);
        $primaryImage = $product->images()->where('is_primary', true)->first();

        if (! $primaryImage) {
            return $this->errorResponse('المنتج لا يحتوي على صورة رئيسية لتغييرها.', 404);
        }

        $oldPath = $primaryImage->path;
        $newPath = $request->file('image')->store("products/{$productId}", 'public');

        try {
            DB::transaction(function () use ($primaryImage, $newPath) {
                $primaryImage->update(['path' => $newPath]);
            });

            // If we succeed, delete the old file
            if (Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        } catch (Exception $e) {
            // If DB fails, delete the newly uploaded file to avoid orphans
            if (Storage::disk('public')->exists($newPath)) {
                Storage::disk('public')->delete($newPath);
            }
            throw $e;
        }

        return $this->successResponse(
            new ProductResource($product->fresh(['images'])),
            'تم تغيير الصورة الرئيسية بنجاح.'
        );
    }
}
