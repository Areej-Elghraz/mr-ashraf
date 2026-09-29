<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Support\ImageStorage;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class ProductService
{
    public function __construct(protected LifecycleService $lifecycleService) {}

    public function createProduct(array $data): Product
    {
        // Multipart "0"/"1" are parsed like false/true; omitted/null means visible by default.
        $isExplicitlyHidden = LifecycleService::requestedVisibility($data) === false;

        $deliveryAreas = $data['delivery_areas'] ?? [];
        if (isset($data['delivery_available']) && ! $data['delivery_available']) {
            $data['delivery_from_days'] = null;
            $data['delivery_to_days'] = null;
            $deliveryAreas = [];
        }

        // Validated shape: images[i] = ['file' => UploadedFile, 'is_primary' => bool-ish].
        $images = $this->normalizeCreateImages($data['images'] ?? []);
        $physicalFilesToKeep = [];

        DB::beginTransaction();
        try {
            unset($data['delivery_areas'], $data['images']);

            if (isset($data['featured_from']) && isset($data['featured_until'])) {
                $data['featured_cancelled_at'] = null;
            }

            $product = new Product;
            $product->fill($data);
            $product->is_visible = true;
            $product->save();

            if (! empty($deliveryAreas)) {
                $product->deliveryAreas()->sync($deliveryAreas);
            }

            foreach ($images as $image) {
                $path = ImageStorage::store($image['file'], ImageStorage::PRODUCT_IMAGES);
                $physicalFilesToKeep[] = $path;

                ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $path,
                    'is_primary' => $image['is_primary'],
                ]);
            }

            // Canonical provenance: inherit every current cause of each dependency
            // (Supplier, Category, Parent), then record the Product's own cause if requested.
            foreach ($this->visibilityDependencies($product) as $dependency) {
                $this->lifecycleService->inheritVisibility($dependency, [$product]);
            }

            if ($isExplicitlyHidden) {
                $this->lifecycleService->hide($product, [$product]);
            }

            // Physical visibility is derived from the recorded causes.
            $product->refresh();

            DB::commit();

            return $product;
        } catch (Throwable $e) {
            DB::rollBack();
            ImageStorage::delete($physicalFilesToKeep, 'product create rollback');
            throw $e;
        }
    }

    /**
     * Defensive re-check of the Store image contract (1-4 images, exactly one primary).
     *
     * @param  array<int, mixed>  $images
     * @return array<int, array{file: UploadedFile, is_primary: bool}>
     */
    protected function normalizeCreateImages(array $images): array
    {
        $normalized = [];

        foreach ($images as $image) {
            if (! is_array($image) || ! (($image['file'] ?? null) instanceof UploadedFile)) {
                throw ValidationException::withMessages(['images' => 'بيانات الصور غير صالحة.']);
            }

            $normalized[] = [
                'file' => $image['file'],
                'is_primary' => filter_var($image['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        $primaries = count(array_filter($normalized, fn (array $image) => $image['is_primary']));

        if ($normalized === [] || count($normalized) > self::MAX_IMAGES || $primaries !== 1) {
            throw ValidationException::withMessages([
                'images' => 'يجب رفع من 1 إلى 4 صور مع تحديد صورة رئيسية واحدة فقط.',
            ]);
        }

        return $normalized;
    }

    /*
    |--------------------------------------------------------------------------
    | Product image mutations
    |--------------------------------------------------------------------------
    |
    | Invariants: 1..4 images, exactly one primary, no reordering. Files are stored
    | before the transaction and removed if it fails; replaced/deleted files are removed
    | only after commit. Each mutation is a qualifying Product edit: the future "New"
    | window hook belongs at the marked point inside its transaction.
    */

    public const MAX_IMAGES = 4;

    public function addImage(Product $product, UploadedFile $file): ProductImage
    {
        $this->ensureImageCapacity($product);

        $path = ImageStorage::store($file, ImageStorage::PRODUCT_IMAGES);

        try {
            return DB::transaction(function () use ($product, $path) {
                $this->lockProduct($product);
                $this->ensureImageCapacity($product);

                $image = $product->images()->create([
                    'path' => $path,
                    // Only a Product without images (legacy data) gets its first image as primary.
                    'is_primary' => ! $product->images()->where('is_primary', true)->exists(),
                ]);

                // Future hook: qualifying Product edit (image add).

                return $image;
            });
        } catch (Throwable $e) {
            ImageStorage::delete($path, 'product image add rollback');

            throw $e;
        }
    }

    public function deleteImage(Product $product, ProductImage $image): void
    {
        DB::transaction(function () use ($product, $image) {
            $this->lockProduct($product);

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

            $image->delete();

            // Future hook: qualifying Product edit (image delete).
        });

        ImageStorage::delete($image->path, 'product image delete');
    }

    /**
     * @return bool false when the image was already the primary one (no change)
     */
    public function setPrimaryImage(Product $product, ProductImage $image): bool
    {
        if ($image->is_primary) {
            return false;
        }

        DB::transaction(function () use ($product, $image) {
            $this->lockProduct($product);

            $product->images()->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);

            // Future hook: qualifying Product edit (primary change).
        });

        return true;
    }

    /**
     * Replace the primary image's file; the old file is removed only after commit.
     */
    public function replacePrimaryImage(Product $product, ProductImage $primaryImage, UploadedFile $file): void
    {
        $oldPath = $primaryImage->path;
        $newPath = ImageStorage::store($file, ImageStorage::PRODUCT_IMAGES);

        try {
            DB::transaction(function () use ($product, $primaryImage, $newPath) {
                $this->lockProduct($product);

                $primaryImage->update(['path' => $newPath]);

                // Future hook: qualifying Product edit (primary replacement).
            });
        } catch (Throwable $e) {
            ImageStorage::delete($newPath, 'product primary replacement rollback');

            throw $e;
        }

        ImageStorage::delete($oldPath, 'product primary replacement');
    }

    protected function ensureImageCapacity(Product $product): void
    {
        if ($product->images()->count() >= self::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'image' => 'المنتج يحتوي بالفعل على الحد الأقصى من الصور وهو 4.',
            ]);
        }
    }

    /**
     * Serialize concurrent image mutations of the same Product (row lock inside the transaction).
     */
    protected function lockProduct(Product $product): void
    {
        Product::query()->whereKey($product->id)->lockForUpdate()->first();
    }

    public function updateProduct(Product $product, array $data): Product
    {
        $deliveryAreas = $data['delivery_areas'] ?? null;

        if (array_key_exists('delivery_available', $data)) {
            if (! $data['delivery_available']) {
                $data['delivery_from_days'] = null;
                $data['delivery_to_days'] = null;
                $deliveryAreas = [];
            }
        } elseif ($product->delivery_available === false) {
            $deliveryAreas = [];
        }

        DB::transaction(function () use ($product, $data, $deliveryAreas) {
            unset($data['delivery_areas']);

            // if (isset($data['featured_from']) && isset($data['featured_until'])) {
            //     $data['featured_cancelled_at'] = null;
            // }

            $featuredScheduleChanged =
                array_key_exists('featured_from', $data)
                || array_key_exists('featured_until', $data);

            if ($featuredScheduleChanged) {
                $finalFeaturedFrom = array_key_exists('featured_from', $data)
                    ? $data['featured_from']
                    : $product->featured_from;

                $finalFeaturedUntil = array_key_exists('featured_until', $data)
                    ? $data['featured_until']
                    : $product->featured_until;

                $hasFeaturedFrom = $finalFeaturedFrom !== null;
                $hasFeaturedUntil = $finalFeaturedUntil !== null;

                if ($hasFeaturedFrom !== $hasFeaturedUntil) {
                    throw ValidationException::withMessages([
                        'featured' => 'يجب تحديد تاريخ بداية ونهاية فترة التمييز معاً.',
                    ]);
                }

                if ($hasFeaturedFrom && $hasFeaturedUntil) {
                    $from = Carbon::parse($finalFeaturedFrom);
                    $until = Carbon::parse($finalFeaturedUntil);

                    if ($until->lt($from)) {
                        throw ValidationException::withMessages([
                            'featured_until' => 'يجب أن يكون تاريخ نهاية التمييز بعد أو مساوياً لتاريخ البداية.',
                        ]);
                    }

                    // Editing/creating a complete schedule starts a valid new schedule.
                    $data['featured_cancelled_at'] = null;
                } else {
                    // Both are null: Featured schedule has been removed completely.
                    $data['featured_cancelled_at'] = null;
                }
            }

            // Omitted/null => keep the Product's current self visibility intent.
            $requestedVisibility = LifecycleService::requestedVisibility($data);
            unset($data['is_visible']);

            $oldDependencies = $this->visibilityDependencies($product);

            $product->fill($data);
            $product->save();

            if ($deliveryAreas !== null) {
                $product->deliveryAreas()->sync($deliveryAreas);
            }

            // Reconcile inherited causes against the FINAL Supplier/Category/Parent dependencies.
            if ($product->wasChanged('supplier_id') || $product->wasChanged('category_id')) {
                $this->lifecycleService->reconcileInheritedVisibility(
                    $product,
                    $oldDependencies,
                    $this->visibilityDependencies($product)
                );
            }

            // The Product's own cause is independent of dependency causes.
            if ($requestedVisibility !== null) {
                $this->lifecycleService->setSelfVisibility($product, $requestedVisibility);
            }
        });

        return $product;
    }

    /**
     * The records whose visibility causes a Product inherits: its Supplier, its assigned
     * Category and, when that Category is a Child, the Parent.
     *
     * @return array<int, Supplier|Category>
     */
    protected function visibilityDependencies(Product $product): array
    {
        $category = Category::withTrashed()
            ->with(['parent' => fn ($query) => $query->withTrashed()])
            ->find($product->category_id);

        return array_values(array_filter([
            Supplier::withTrashed()->find($product->supplier_id),
            $category,
            $category?->parent,
        ]));
    }

    public function hideProduct(Product $product): void
    {
        $this->lifecycleService->hide($product, [$product]);
    }

    public function showProduct(Product $product): void
    {
        $this->lifecycleService->show($product, [$product]);
    }

    public function softDeleteProduct(Product $product): void
    {
        $this->lifecycleService->softDelete($product, [$product]);
    }

    public function restoreProduct(Product $product): void
    {
        $supplier = Supplier::withTrashed()->find($product->supplier_id);
        $category = Category::withTrashed()->with('parent')->find($product->category_id);

        $supplierDeleted = $supplier && $supplier->trashed();
        $categoryDeleted = $category && $category->trashed();
        $parentDeleted = $category && $category->parent && $category->parent->trashed();

        if ($supplierDeleted || $categoryDeleted || $parentDeleted) {
            $errors = [];
            if ($supplierDeleted) {
                $errors[] = 'المورد (Supplier)';
            }
            if ($categoryDeleted) {
                $errors[] = 'القسم (Category)';
            } elseif ($parentDeleted) {
                $errors[] = 'القسم الرئيسي (Parent Category)';
            }

            $message = 'لا يمكن استعادة المنتج لأن العناصر التالية محذوفة: '.implode(' و ', $errors).'.';
            throw new ConflictHttpException($message);
        }

        $this->lifecycleService->restore($product, [$product]);
    }

    public function forceDeleteProduct(Product $product): void
    {
        $this->forceDeleteProducts([$product->id]);
    }

    public function forceDeleteProducts(array $productIds): void
    {
        if (empty($productIds)) {
            return;
        }

        $images = ProductImage::whereIn('product_id', $productIds)->get();
        $physicalFilesToDelete = [];

        foreach ($images as $img) {
            $physicalFilesToDelete[] = $img->path;
        }

        DB::transaction(function () use ($productIds) {
            DB::table('product_delivery_areas')->whereIn('product_id', $productIds)->delete();
            ProductImage::whereIn('product_id', $productIds)->delete();
            Product::withTrashed()->whereIn('id', $productIds)->forceDelete();

            $this->lifecycleService->cleanProvenanceForForceDeletedRecords('product', $productIds);
        });

        // Only after commit: a failed force delete keeps every file.
        ImageStorage::delete($physicalFilesToDelete, 'product force delete');
    }
}
