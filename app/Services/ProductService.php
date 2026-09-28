<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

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

        $imageFiles = $data['images'] ?? [];
        $physicalFilesToKeep = [];

        if (count($imageFiles) > 4) {
            throw new \InvalidArgumentException('Maximum 4 images allowed.');
        }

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

            $isFirst = true;
            foreach ($imageFiles as $file) {
                $path = $file->store('product_images', 'public');
                $physicalFilesToKeep[] = $path;

                ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $path,
                    'is_primary' => $isFirst,
                ]);
                $isFirst = false;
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
        } catch (Exception $e) {
            DB::rollBack();
            foreach ($physicalFilesToKeep as $path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }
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

        foreach ($physicalFilesToDelete as $file) {
            try {
                Storage::disk('public')->delete($file);
            } catch (Exception $e) {
                Log::error("Failed to clean up file after product force delete: {$file}");
            }
        }
    }
}
