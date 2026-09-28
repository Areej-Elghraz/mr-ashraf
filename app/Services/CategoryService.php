<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CategoryService
{
    protected LifecycleService $lifecycleService;

    protected ProductService $productService;

    public function __construct(LifecycleService $lifecycleService, ProductService $productService)
    {
        $this->lifecycleService = $lifecycleService;
        $this->productService = $productService;
    }

    /**
     * Gets an array of category IDs including all descendants.
     */
    public function getExpandedCategoryIds(array $categoryIds): array
    {
        $allIds = collect($categoryIds);

        $children = Category::whereIn('parent_id', $categoryIds)->pluck('id');
        if ($children->isNotEmpty()) {
            $allIds = $allIds->merge($children);
        }

        return $allIds->unique()->values()->toArray();
    }

    /**
     * Create a new category with an optional image.
     */
    public function createCategory(array $data, ?UploadedFile $image = null): Category
    {
        $imagePath = null;

        if ($image) {
            $imagePath = $image->store('categories', 'public');
        }

        $isVisible = $data['is_visible'] ?? true;
        unset($data['is_visible']);
        $data['is_visible'] = true; // Always start physical state as true to let hideCategory add blocks

        try {
            DB::beginTransaction();

            $data['image'] = $imagePath;
            $category = Category::create($data);

            if (! $isVisible) {
                $this->hideCategory($category);
            }

            DB::commit();

            return $category;
        } catch (Exception $e) {
            DB::rollBack();

            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $e;
        }
    }

    /**
     * Update an existing category.
     */
    public function updateCategory(Category $category, array $data, ?UploadedFile $newImage = null): Category
    {
        // Enforce 2-level hierarchy: if setting parent_id, the new parent must not have a parent itself.
        if (isset($data['parent_id']) && $data['parent_id'] !== $category->parent_id) {
            $parent = Category::find($data['parent_id']);
            if ($parent && $parent->parent_id !== null) {
                throw new ConflictHttpException('لا يمكن ربط التصنيف بتصنيف فرعي آخر (مسموح بمستويين فقط).');
            }
            // Also, a category cannot become a child if it already has children
            if ($category->children()->exists()) {
                throw new ConflictHttpException('لا يمكن جعل التصنيف فرعياً لأنه يحتوي على تصنيفات فرعية.');
            }
            // Cannot set parent to itself
            if ($data['parent_id'] == $category->id) {
                throw new ConflictHttpException('لا يمكن للتصنيف أن يكون أباً لنفسه.');
            }
        }

        $newImagePath = null;
        $oldImagePath = $category->image;
        $shouldReplaceImage = false;

        if ($newImage) {
            $newImagePath = $newImage->store('categories', 'public');
            $data['image'] = $newImagePath;
            $shouldReplaceImage = true;
        }

        $requestedIsVisible = null;
        if (array_key_exists('is_visible', $data)) {
            $requestedIsVisible = $data['is_visible'];
            unset($data['is_visible']);
        }

        try {
            DB::beginTransaction();

            $category->update($data);

            if ($requestedIsVisible !== null) {
                if ($requestedIsVisible === false) {
                    $this->hideCategory($category);
                } else {
                    $this->showCategory($category);
                }
            }

            DB::commit();

            if ($shouldReplaceImage && $oldImagePath) {
                Storage::disk('public')->delete($oldImagePath);
            }

            return $category;
        } catch (Exception $e) {
            DB::rollBack();

            if ($newImagePath) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $e;
        }
    }

    protected function getCategoryTargets(Category $category): array
    {
        $children = $category->children()->withTrashed()->get();
        $categoryIds = $children->pluck('id')->push($category->id)->toArray();
        $products = Product::withTrashed()->whereIn('category_id', $categoryIds)->get();

        $targets = [$category];
        foreach ($children as $child) {
            $targets[] = $child;
        }
        foreach ($products as $product) {
            $targets[] = $product;
        }

        return $targets;
    }

    public function hideCategory(Category $category): void
    {
        $targets = $this->getCategoryTargets($category);
        $this->lifecycleService->hide($category, $targets);
    }

    public function showCategory(Category $category): void
    {
        $targets = $this->getCategoryTargets($category);
        $this->lifecycleService->show($category, $targets);
    }

    /**
     * Soft delete a category and its descendants/products, using LifecycleService.
     */
    public function softDeleteCategory(Category $category): void
    {
        $targets = $this->getCategoryTargets($category);
        $this->lifecycleService->softDelete($category, $targets);
    }

    /**
     * Restore a category and its descendants/products.
     */
    public function restoreCategory(Category $category): void
    {
        // If it's a child and its parent is currently deleted, prevent restore.
        if ($category->parent_id) {
            $parent = Category::withTrashed()->find($category->parent_id);
            if ($parent && $parent->trashed()) {
                throw new ConflictHttpException('لا يمكن استعادة التصنيف الفرعي لأن التصنيف الرئيسي ما زال محذوفًا.');
            }
        }

        $targets = $this->getCategoryTargets($category);
        $this->lifecycleService->restore($category, $targets);
    }

    /**
     * Force delete a category and its hierarchy.
     */
    public function forceDeleteCategory(Category $category): void
    {
        $activeAndTrashedChildrenIds = $category->children()->withTrashed()->pluck('id');
        $affectedCategoryIds = $activeAndTrashedChildrenIds->push($category->id)->toArray();

        $affectedProducts = Product::withTrashed()
            ->whereIn('category_id', $affectedCategoryIds)
            ->get();

        $affectedCategories = Category::withTrashed()
            ->whereIn('id', $affectedCategoryIds)
            ->get();

        $productIds = $affectedProducts->pluck('id')->toArray();

        $physicalFilesToDelete = [];
        foreach ($affectedCategories as $cat) {
            if ($cat->image) {
                $physicalFilesToDelete[] = $cat->image;
            }
        }

        // Clean product dependencies physically through canonical method
        $this->productService->forceDeleteProducts($productIds);

        DB::transaction(function () use ($affectedCategoryIds, $activeAndTrashedChildrenIds, $category) {
            // Force delete children
            if ($activeAndTrashedChildrenIds->isNotEmpty()) {
                Category::withTrashed()->whereIn('id', $activeAndTrashedChildrenIds)->forceDelete();
            }

            // Force delete parent
            Category::withTrashed()->where('id', $category->id)->forceDelete();

            // Clean provenance
            $this->lifecycleService->cleanProvenanceForForceDeletedRecords('category', $affectedCategoryIds);
        });

        // After successful commit, delete physical files
        foreach ($physicalFilesToDelete as $file) {
            try {
                Storage::disk('public')->delete($file);
            } catch (Exception $e) {
                // Safely log cleanup failure
                Log::error("Failed to clean up file after category force delete: {$file}", ['exception' => $e->getMessage()]);
            }
        }
    }
}
