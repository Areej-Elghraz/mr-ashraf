<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Support\ImageStorage;
use App\Support\LimitPolicy;
use App\Support\QueryContext;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class SupplierService
{
    protected LifecycleService $lifecycleService;

    protected ProductService $productService;

    public function __construct(LifecycleService $lifecycleService, ProductService $productService)
    {
        $this->lifecycleService = $lifecycleService;
        $this->productService = $productService;
    }

    /**
     * Load distinct parent categories for a collection of suppliers.
     */
    // public function loadDerivedCategories($suppliers, bool $isPublic)
    // {
    //     if ($suppliers->isEmpty()) {
    //         return;
    //     }

    //     $supplierIds = $suppliers->pluck('id')->toArray();

    //     $query = DB::table('products')
    //         ->join('categories', 'products.category_id', '=', 'categories.id')
    //         ->whereIn('products.supplier_id', $supplierIds)
    //         ->whereNull('categories.deleted_at');

    //     if ($isPublic) {
    //         $query->where('products.is_visible', true)
    //             ->whereNull('products.deleted_at')
    //             ->where('categories.is_visible', true);
    //     } else {
    //         $query->whereNull('products.deleted_at');
    //     }

    //     $results = $query->select(
    //         'products.supplier_id',
    //         DB::raw('COALESCE(categories.parent_id, categories.id) as parent_category_id')
    //     )->distinct()->get();

    //     $categoryIds = $results->pluck('parent_category_id')->unique()->toArray();
    //     $categories = Category::whereIn('id', $categoryIds)
    //         ->prepareResourceContext($isPublic ? 'public' : 'admin', ['parent'])
    //         ->get()->keyBy('id');

    //     $supplierCategories = [];
    //     foreach ($results as $row) {
    //         if (isset($categories[$row->parent_category_id])) {
    //             $supplierCategories[$row->supplier_id][] = $categories[$row->parent_category_id];
    //         }
    //     }

    //     foreach ($suppliers as $supplier) {
    //         $supplier->setRelation('derivedCategories', collect($supplierCategories[$supplier->id] ?? []));
    //     }
    // }

    /**
     * Load each Supplier's derived `categories` as a bounded per-Supplier preview
     * (at most $limit DISTINCT mapped Parent Categories per Supplier).
     */
    public function loadDerivedCategories($suppliers, string $context, ?int $limit = null): void
    {
        QueryContext::ensureValid($context);

        /*
        * Normalize:
        * - single Supplier
        * - Collection
        * - CursorPaginator / Paginator
        */
        if ($suppliers instanceof Supplier) {
            $supplierCollection = collect([$suppliers]);
        } elseif (
            $suppliers instanceof CursorPaginator
            || $suppliers instanceof LengthAwarePaginator
            || $suppliers instanceof Paginator
        ) {
            $supplierCollection = $suppliers->getCollection();
        } elseif ($suppliers instanceof Collection) {
            $supplierCollection = $suppliers;
        } else {
            $supplierCollection = collect($suppliers);
        }

        $supplierCollection = $supplierCollection
            ->filter(fn ($supplier) => $supplier instanceof Supplier)
            ->values();

        if ($supplierCollection->isEmpty()) {
            return;
        }

        $supplierIds = $supplierCollection
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        /*
        * Derive DISTINCT Parent Categories:
        *
        * Product on Parent => Parent itself
        * Product on Child  => Child's Parent
        */
        $pairs = Product::query()
            ->forSupplierContext($context)
            ->whereIn('products.supplier_id', $supplierIds)
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->select(
                'products.supplier_id',
                DB::raw(
                    'COALESCE(categories.parent_id, categories.id) as parent_category_id'
                )
            )
            ->distinct()
            ->toBase();

        $results = $this->boundDerivedCategoryPairs(
            $pairs,
            $context,
            $limit ?? LimitPolicy::defaultPreviewLimit()
        );

        $categoryIds = $results
            ->pluck('parent_category_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        /*
        * CategoryResource counts are GLOBAL Category counts
        * for the current context — never Supplier-specific.
        *
        * Trashed: mapped Parent Categories must not disappear merely
        * because the Category row itself is soft-deleted.
        */
        $categoriesQuery = $context === 'trashed'
            ? Category::withTrashed()
            : Category::query();

        $categoriesQuery->whereIn('categories.id', $categoryIds);

        if ($context === 'public') {
            $categoriesQuery->publiclyEligible();
        }

        $categories = $categoriesQuery
            ->prepareResourceContext(
                $context,
                ['parent']
            )
            ->get()
            ->keyBy('id');

        $supplierCategories = [];

        foreach ($results as $row) {
            $category = $categories->get($row->parent_category_id);

            if ($category !== null) {
                $supplierCategories[$row->supplier_id][$category->id] = $category;
            }
        }

        foreach ($supplierCollection as $supplier) {
            $supplier->setRelation(
                'derivedCategories',
                collect(
                    array_values(
                        $supplierCategories[$supplier->id] ?? []
                    )
                )
            );
        }
    }

    /**
     * Rank each Supplier's DISTINCT (supplier_id, parent_category_id) pairs with the canonical
     * Category order for the context and keep the first $limit per Supplier — in SQL, one query.
     *
     * Public: effective public Product count DESC, id DESC (same aggregates as CategoryResource).
     * Admin/Trashed: id ASC.
     *
     * @return Collection<int, object{supplier_id: int, parent_category_id: int, preview_rank: int}>
     */
    private function boundDerivedCategoryPairs(QueryBuilder $pairs, string $context, int $limit): Collection
    {
        $ranked = DB::query()
            ->fromSub($pairs, 'pairs')
            ->select('pairs.supplier_id', 'pairs.parent_category_id');

        if ($context === 'public') {
            $eligibleCategories = Category::publiclyEligible()
                ->whereIn('categories.id', DB::query()->fromSub($pairs, 'candidate_pairs')->select('candidate_pairs.parent_category_id'))
                ->prepareResourceContext('public')
                ->toBase();

            $ranked->joinSub(
                Category::withEffectiveProductsCount($eligibleCategories),
                'ranked_categories',
                'ranked_categories.id',
                '=',
                'pairs.parent_category_id'
            )->selectRaw('ROW_NUMBER() OVER (PARTITION BY pairs.supplier_id ORDER BY ranked_categories.effective_products_count DESC, ranked_categories.id DESC) as preview_rank');
        } else {
            $ranked->join('categories as ranked_categories', 'ranked_categories.id', '=', 'pairs.parent_category_id');

            if ($context === 'admin') {
                $ranked->whereNull('ranked_categories.deleted_at');
            }

            $ranked->selectRaw('ROW_NUMBER() OVER (PARTITION BY pairs.supplier_id ORDER BY ranked_categories.id ASC) as preview_rank');
        }

        return DB::query()
            ->fromSub($ranked, 'ranked_pairs')
            ->where('ranked_pairs.preview_rank', '<=', $limit)
            ->orderBy('ranked_pairs.supplier_id')
            ->orderBy('ranked_pairs.preview_rank')
            ->get();
    }

    // public function loadDerivedCategories($suppliers, bool $isPublic): void
    // {
    //     /*
    //         * Normalize the input.
    //         *
    //         * The service is used by:
    //         * - Supplier Show      => single Supplier model
    //         * - Supplier Index     => Collection / Paginator
    //         * - Nested collections => Collection / Paginator
    //     */
    //     if ($suppliers instanceof Supplier) {
    //         $supplierCollection = collect([$suppliers]);
    //     } elseif ($suppliers instanceof \Illuminate\Contracts\Pagination\Paginator) {
    //         $supplierCollection = collect($suppliers->items());
    //     } elseif ($suppliers instanceof \Illuminate\Support\Collection) {
    //         $supplierCollection = $suppliers;
    //     } else {
    //         $supplierCollection = collect($suppliers);
    //     }

    //     if ($supplierCollection->isEmpty()) {
    //         return;
    //     }

    //     $supplierIds = $supplierCollection
    //         ->pluck('id')
    //         ->unique()
    //         ->values()
    //         ->all();

    //     /*
    //         * Derive Parent Categories through qualifying Products:
    //         *
    //         * Product on Parent => Parent itself
    //         * Product on Child  => Child's Parent
    //         *
    //         * DISTINCT per Supplier.
    //     */
    //     $query = DB::table('products')
    //         ->join('categories', 'products.category_id', '=', 'categories.id')
    //         ->whereIn('products.supplier_id', $supplierIds)
    //         ->whereNull('categories.deleted_at');

    //     if ($isPublic) {
    //         $query
    //             ->whereNull('products.deleted_at')
    //             ->where('products.is_visible', true)
    //             ->where('categories.is_visible', true);
    //     } else {
    //         $query->whereNull('products.deleted_at');
    //     }

    //     $results = $query
    //         ->select(
    //             'products.supplier_id',
    //             DB::raw(
    //                 'COALESCE(categories.parent_id, categories.id) as parent_category_id'
    //             )
    //         )
    //         ->distinct()
    //         ->get();

    //     $categoryIds = $results
    //         ->pluck('parent_category_id')
    //         ->unique()
    //         ->values()
    //         ->all();

    //     $categories = Category::whereIn('id', $categoryIds)
    //         ->prepareResourceContext(
    //             $isPublic ? 'public' : 'admin',
    //             ['parent']
    //         )
    //         ->get()
    //         ->keyBy('id');

    //     $supplierCategories = [];

    //     foreach ($results as $row) {
    //         $category = $categories->get($row->parent_category_id);

    //         if ($category) {
    //             $supplierCategories[$row->supplier_id][$category->id] = $category;
    //         }
    //     }

    //     foreach ($supplierCollection as $supplier) {
    //         $supplier->setRelation(
    //             'derivedCategories',
    //             collect(
    //                 array_values(
    //                     $supplierCategories[$supplier->id] ?? []
    //                 )
    //             )
    //         );
    //     }
    // }

    /**
     * Create a new supplier.
     */
    public function createSupplier(array $data, ?UploadedFile $logo = null, ?UploadedFile $cover = null): Supplier
    {
        $logoPath = null;
        $coverPath = null;

        try {
            $logoPath = $logo ? ImageStorage::store($logo, ImageStorage::SUPPLIER_LOGOS) : null;
            $coverPath = $cover ? ImageStorage::store($cover, ImageStorage::SUPPLIER_COVERS) : null;
        } catch (Throwable $e) {
            ImageStorage::delete($logoPath, 'supplier create file write failure');

            throw $e;
        }

        // Omitted/null => visible by default; multipart "0"/"1" parsed like false/true.
        $isVisible = LifecycleService::requestedVisibility($data) ?? true;
        unset($data['is_visible']);
        $data['is_visible'] = true; // Always start physical state as true to let hideSupplier add blocks
        $data['is_verified'] = $data['is_verified'] ?? false;

        $phone = $data['phone'] ?? null;
        $whatsapp = $data['whatsapp'] ?? null;
        unset($data['phone'], $data['whatsapp']);

        try {
            DB::beginTransaction();

            $data['logo'] = $logoPath;
            $data['cover'] = $coverPath;
            $supplier = Supplier::create($data);

            if (! $isVisible) {
                $this->hideSupplier($supplier);
            }

            if ($phone) {
                $supplier->contacts()->create(['type' => 'phone', 'value' => $phone]);
            }
            if ($whatsapp) {
                $supplier->contacts()->create(['type' => 'whatsapp', 'value' => $whatsapp]);
            }

            DB::commit();

            return $supplier;
        } catch (Throwable $e) {
            DB::rollBack();
            ImageStorage::delete([$logoPath, $coverPath], 'supplier create rollback');

            throw $e;
        }
    }

    /**
     * Update an existing supplier.
     */
    public function updateSupplier(Supplier $supplier, array $data, ?UploadedFile $newLogo = null, ?UploadedFile $newCover = null): Supplier
    {
        $newLogoPath = null;
        $newCoverPath = null;
        $oldLogoPath = $supplier->logo;
        $oldCoverPath = $supplier->cover;

        $shouldReplaceLogo = false;
        $shouldReplaceCover = false;

        try {
            if ($newLogo) {
                $newLogoPath = ImageStorage::store($newLogo, ImageStorage::SUPPLIER_LOGOS);
                $data['logo'] = $newLogoPath;
                $shouldReplaceLogo = true;
            }

            if ($newCover) {
                $newCoverPath = ImageStorage::store($newCover, ImageStorage::SUPPLIER_COVERS);
                $data['cover'] = $newCoverPath;
                $shouldReplaceCover = true;
            }
        } catch (Throwable $e) {
            ImageStorage::delete($newLogoPath, 'supplier update file write failure');

            throw $e;
        }

        // An omitted logo/cover preserves the current file (never null it out).
        if (! $newLogo) {
            unset($data['logo']);
        }
        if (! $newCover) {
            unset($data['cover']);
        }

        // Multipart "0"/"1" are parsed like false/true; omitted/null => no visibility change.
        $requestedIsVisible = LifecycleService::requestedVisibility($data);
        unset($data['is_visible']);

        $phone = null;
        if (array_key_exists('phone', $data)) {
            $phone = $data['phone'];
            unset($data['phone']);
        }

        $whatsapp = null;
        if (array_key_exists('whatsapp', $data)) {
            $whatsapp = $data['whatsapp'];
            unset($data['whatsapp']);
        }

        try {
            DB::beginTransaction();

            $supplier->update($data);

            if ($requestedIsVisible !== null) {
                if ($requestedIsVisible === false) {
                    $this->hideSupplier($supplier);
                } else {
                    $this->showSupplier($supplier);
                }
            }

            if ($phone !== null) {
                $supplier->contacts()->updateOrCreate(
                    ['type' => 'phone'],
                    ['value' => $phone]
                );
            }

            if ($whatsapp !== null) {
                $supplier->contacts()->updateOrCreate(
                    ['type' => 'whatsapp'],
                    ['value' => $whatsapp]
                );
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            ImageStorage::delete([$newLogoPath, $newCoverPath], 'supplier update rollback');

            throw $e;
        }

        // Old files removed only after the new paths are committed.
        if ($shouldReplaceLogo && $oldLogoPath && $oldLogoPath !== $newLogoPath) {
            ImageStorage::delete($oldLogoPath, 'supplier logo replacement');
        }
        if ($shouldReplaceCover && $oldCoverPath && $oldCoverPath !== $newCoverPath) {
            ImageStorage::delete($oldCoverPath, 'supplier cover replacement');
        }

        return $supplier;
    }

    protected function getSupplierTargets(Supplier $supplier): array
    {
        $products = Product::withTrashed()->where('supplier_id', $supplier->id)->get();

        $targets = [$supplier];
        foreach ($products as $product) {
            $targets[] = $product;
        }

        return $targets;
    }

    public function hideSupplier(Supplier $supplier): void
    {
        $targets = $this->getSupplierTargets($supplier);
        $this->lifecycleService->hide($supplier, $targets);
    }

    public function showSupplier(Supplier $supplier): void
    {
        $targets = $this->getSupplierTargets($supplier);
        $this->lifecycleService->show($supplier, $targets);
    }

    public function softDeleteSupplier(Supplier $supplier): void
    {
        $targets = $this->getSupplierTargets($supplier);
        $this->lifecycleService->softDelete($supplier, $targets);
    }

    public function restoreSupplier(Supplier $supplier): void
    {
        $targets = $this->getSupplierTargets($supplier);
        $this->lifecycleService->restore($supplier, $targets);
    }

    public function forceDeleteSupplier(Supplier $supplier): void
    {
        $affectedProducts = Product::withTrashed()
            ->where('supplier_id', $supplier->id)
            ->get();

        $productIds = $affectedProducts->pluck('id')->toArray();
        $supplierId = $supplier->id;

        $physicalFilesToDelete = [];

        if ($supplier->logo) {
            $physicalFilesToDelete[] = $supplier->logo;
        }
        if ($supplier->cover) {
            $physicalFilesToDelete[] = $supplier->cover;
        }

        // Canonical product cleanup
        $this->productService->forceDeleteProducts($productIds);

        DB::transaction(function () use ($supplierId) {
            // Force delete supplier
            Supplier::withTrashed()->where('id', $supplierId)->forceDelete();

            // Clean provenance
            $this->lifecycleService->cleanProvenanceForForceDeletedRecords('supplier', [$supplierId]);
        });

        // After successful commit, delete physical files
        ImageStorage::delete($physicalFilesToDelete, 'supplier force delete');
    }
}
