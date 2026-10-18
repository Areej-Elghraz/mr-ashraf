<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Support\ImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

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
     *
     * $withTrashed includes soft-deleted children (Trashed context).
     */
    public function getExpandedCategoryIds(array $categoryIds, bool $withTrashed = false): array
    {
        $allIds = collect($categoryIds);

        $childrenQuery = $withTrashed ? Category::withTrashed() : Category::query();
        $children = $childrenQuery->whereIn('parent_id', $categoryIds)->pluck('id');
        if ($children->isNotEmpty()) {
            $allIds = $allIds->merge($children);
        }

        return $allIds->unique()->values()->toArray();
    }

    /**
     * Create a new category with an optional image.
     */
    public function createCategory(array $data, ?UploadedFile $image = null, ?UploadedFile $catalogCover = null): Category
    {
        $imagePath = null;
        $catalogCoverPath = null;

        try {
            $imagePath = $image ? ImageStorage::store($image, ImageStorage::CATEGORIES) : null;
            $catalogCoverPath = $catalogCover ? ImageStorage::store($catalogCover, ImageStorage::CATEGORY_CATALOG_COVERS) : null;
        } catch (Throwable $e) {
            ImageStorage::delete($imagePath, 'category create file write failure');

            throw $e;
        }

        // Omitted/null => visible by default; multipart "0"/"1" parsed like false/true.
        $isVisible = LifecycleService::requestedVisibility($data) ?? true;
        unset($data['is_visible']);
        $data['is_visible'] = true; // Always start physical state as true to let hideCategory add blocks

        try {
            DB::beginTransaction();

            $data['image'] = $imagePath;
            $data['catalog_cover'] = $catalogCoverPath;
            $category = Category::create($data);

            // A Child inherits its Parent's visibility causes (provenance, not just the flag).
            $this->inheritParentVisibility($category, $this->getCategoryTargets($category));

            if (! $isVisible) {
                $this->hideCategory($category);
            }

            DB::commit();

            return $category;
        } catch (Throwable $e) {
            DB::rollBack();
            ImageStorage::delete([$imagePath, $catalogCoverPath], 'category create rollback');

            throw $e;
        }
    }

    /**
     * Update an existing category.
     */
    public function updateCategory(Category $category, array $data, ?UploadedFile $newImage = null, ?UploadedFile $newCatalogCover = null): Category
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
            $newImagePath = ImageStorage::store($newImage, ImageStorage::CATEGORIES);
            $data['image'] = $newImagePath;
            $shouldReplaceImage = true;
        } else {
            // Omitted (or empty) image preserves the current one; Update never clears it.
            unset($data['image']);
        }

        // Same for the catalog cover (uploaded only for a Category that ends as a Parent;
        // a cover kept from an earlier Parent state stays stored when it becomes a Child).
        $newCatalogCoverPath = null;
        $oldCatalogCoverPath = $category->catalog_cover;

        if ($newCatalogCover) {
            try {
                $newCatalogCoverPath = ImageStorage::store($newCatalogCover, ImageStorage::CATEGORY_CATALOG_COVERS);
            } catch (Throwable $e) {
                ImageStorage::delete($newImagePath, 'category update file write failure');

                throw $e;
            }

            $data['catalog_cover'] = $newCatalogCoverPath;
        } else {
            unset($data['catalog_cover']);
        }

        // Multipart "0"/"1" are parsed like false/true; omitted/null => no visibility change.
        $requestedIsVisible = LifecycleService::requestedVisibility($data);
        unset($data['is_visible']);

        $oldParentId = $category->parent_id !== null ? (int) $category->parent_id : null;

        try {
            DB::beginTransaction();

            $category->update($data);

            if ($category->wasChanged('parent_id')) {
                $this->moveParentVisibilityProvenance($category, $oldParentId);
            }

            if ($requestedIsVisible !== null) {
                if ($requestedIsVisible === false) {
                    $this->hideCategory($category);
                } else {
                    $this->showCategory($category);
                }
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            ImageStorage::delete([$newImagePath, $newCatalogCoverPath], 'category update rollback');

            throw $e;
        }

        // Old file removed only after the new path is committed.
        if ($shouldReplaceImage && $oldImagePath && $oldImagePath !== $newImagePath) {
            ImageStorage::delete($oldImagePath, 'category image replacement');
        }
        if ($newCatalogCoverPath && $oldCatalogCoverPath && $oldCatalogCoverPath !== $newCatalogCoverPath) {
            ImageStorage::delete($oldCatalogCoverPath, 'category catalog cover replacement');
        }

        return $category;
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

    /**
     * Apply the current Parent's visibility causes to the Category and its lifecycle targets.
     */
    protected function inheritParentVisibility(Category $category, array $targets): void
    {
        if ($category->parent_id === null) {
            return;
        }

        $parent = Category::withTrashed()->find($category->parent_id);

        if ($parent) {
            $this->lifecycleService->inheritVisibility($parent, $targets);
        }
    }

    /**
     * Re-parenting: drop causes sourced by the OLD Parent, then inherit the NEW Parent's causes.
     * Self-source and unrelated (Supplier/Product/other) causes are left untouched.
     */
    protected function moveParentVisibilityProvenance(Category $category, ?int $oldParentId): void
    {
        $targets = $this->getCategoryTargets($category);

        if ($oldParentId !== null) {
            $oldParent = Category::withTrashed()->find($oldParentId);

            if ($oldParent) {
                $this->lifecycleService->show($oldParent, $targets);
            }
        }

        $this->inheritParentVisibility($category, $targets);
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
    /**
     * One atomic unit: the Category, its Children, their Products (with images, delivery
     * areas) and all provenance are deleted in a single transaction; files are deleted only
     * after it commits. Lock order: Category, Children (id), Products (id), images (id).
     * Holding the Category lock makes a concurrent Product / Child insert wait and then fail
     * its foreign-key check, so nothing is orphaned or silently promoted to a Parent.
     */
    public function forceDeleteCategory(Category $category): void
    {
        $physicalFilesToDelete = DB::transaction(function () use ($category) {
            $locked = Category::withTrashed()->whereKey($category->id)->lockForUpdate()->first();

            if (! $locked) {
                return [];
            }

            $children = Category::withTrashed()->where('parent_id', $locked->id)->orderBy('id')->lockForUpdate()->get();
            $childIds = $children->pluck('id')->all();
            $affectedCategoryIds = [...$childIds, $locked->id];

            $productIds = Product::withTrashed()
                ->whereIn('category_id', $affectedCategoryIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $files = $this->productService->forceDeleteProductRecords($productIds);

            foreach ([...$children->all(), $locked] as $cat) {
                foreach ([$cat->image, $cat->catalog_cover] as $path) {
                    if ($path) {
                        $files[] = $path;
                    }
                }
            }

            if ($childIds !== []) {
                Category::withTrashed()->whereIn('id', $childIds)->forceDelete();
            }

            Category::withTrashed()->whereKey($locked->id)->forceDelete();

            $this->lifecycleService->cleanProvenanceForForceDeletedRecords('category', $affectedCategoryIds);

            return $files;
        }, 3);

        // Only after the outermost transaction commits (never for a rolled-back attempt).
        ImageStorage::deleteAfterCommit($physicalFilesToDelete, 'category force delete');
    }
}
