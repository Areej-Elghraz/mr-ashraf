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

    protected NotificationService $notifications;

    public function __construct(LifecycleService $lifecycleService, ProductService $productService, NotificationService $notifications)
    {
        $this->lifecycleService = $lifecycleService;
        $this->productService = $productService;
        $this->notifications = $notifications;
    }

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
     * Admin/Trashed: newest first (created_at DESC, id DESC).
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

            $ranked->selectRaw('ROW_NUMBER() OVER (PARTITION BY pairs.supplier_id ORDER BY ranked_categories.created_at DESC, ranked_categories.id DESC) as preview_rank');
        }

        return DB::query()
            ->fromSub($ranked, 'ranked_pairs')
            ->where('ranked_pairs.preview_rank', '<=', $limit)
            ->orderBy('ranked_pairs.supplier_id')
            ->orderBy('ranked_pairs.preview_rank')
            ->get();
    }

    /**
     * Create a new supplier.
     */
    public function createSupplier(array $data, ?UploadedFile $logo = null, ?UploadedFile $cover = null, ?UploadedFile $catalogCover = null): Supplier
    {
        $logoPath = null;
        $coverPath = null;
        $catalogCoverPath = null;

        try {
            $logoPath = $logo ? ImageStorage::store($logo, ImageStorage::SUPPLIER_LOGOS) : null;
            $coverPath = $cover ? ImageStorage::store($cover, ImageStorage::SUPPLIER_COVERS) : null;
            $catalogCoverPath = $catalogCover ? ImageStorage::store($catalogCover, ImageStorage::SUPPLIER_CATALOG_COVERS) : null;
        } catch (Throwable $e) {
            ImageStorage::delete([$logoPath, $coverPath], 'supplier create file write failure');

            throw $e;
        }

        // Omitted/null => visible by default; multipart "0"/"1" parsed like false/true.
        $isVisible = LifecycleService::requestedVisibility($data) ?? true;
        unset($data['is_visible']);
        $data['is_visible'] = true; // Always start physical state as true to let hideSupplier add blocks
        // Created unverified; a requested verification is applied by setVerified() below.
        $isVerified = filter_var($data['is_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data['is_verified'] = false;

        $phone = $data['phone'] ?? null;
        $whatsapp = $data['whatsapp'] ?? null;
        unset($data['phone'], $data['whatsapp']);

        try {
            DB::beginTransaction();

            $data['logo'] = $logoPath;
            $data['cover'] = $coverPath;
            $data['catalog_cover'] = $catalogCoverPath;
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

            if ($isVerified) {
                $this->setVerified($supplier, true);
            }

            DB::commit();

            return $supplier;
        } catch (Throwable $e) {
            DB::rollBack();
            ImageStorage::delete([$logoPath, $coverPath, $catalogCoverPath], 'supplier create rollback');

            throw $e;
        }
    }

    /**
     * Update an existing supplier.
     */
    public function updateSupplier(Supplier $supplier, array $data, ?UploadedFile $newLogo = null, ?UploadedFile $newCover = null, ?UploadedFile $newCatalogCover = null): Supplier
    {
        $newLogoPath = null;
        $newCoverPath = null;
        $newCatalogCoverPath = null;
        $oldLogoPath = $supplier->logo;
        $oldCoverPath = $supplier->cover;
        $oldCatalogCoverPath = $supplier->catalog_cover;

        $shouldReplaceLogo = false;
        $shouldReplaceCover = false;
        $shouldReplaceCatalogCover = false;

        // remove_catalog_cover=1: back to the default cover asset (the request forbids sending a
        // new catalog_cover with it). The old file goes after the commit, like a replacement.
        $removeCatalogCover = filter_var($data['remove_catalog_cover'] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset($data['remove_catalog_cover']);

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

            if ($newCatalogCover) {
                $newCatalogCoverPath = ImageStorage::store($newCatalogCover, ImageStorage::SUPPLIER_CATALOG_COVERS);
                $data['catalog_cover'] = $newCatalogCoverPath;
                $shouldReplaceCatalogCover = true;
            }
        } catch (Throwable $e) {
            ImageStorage::delete([$newLogoPath, $newCoverPath], 'supplier update file write failure');

            throw $e;
        }

        // An omitted logo/cover/catalog_cover preserves the current file (never null it out).
        if (! $newLogo) {
            unset($data['logo']);
        }
        if (! $newCover) {
            unset($data['cover']);
        }
        if ($removeCatalogCover && ! $newCatalogCover) {
            $data['catalog_cover'] = null;
            $shouldReplaceCatalogCover = true;
        } elseif (! $newCatalogCover) {
            unset($data['catalog_cover']);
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

        // Verification transitions go through setVerified(); omitted keeps the current state.
        $requestedVerified = null;
        if (isset($data['is_verified'])) {
            $requestedVerified = filter_var($data['is_verified'], FILTER_VALIDATE_BOOLEAN);
            unset($data['is_verified']);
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

            if ($requestedVerified !== null) {
                $this->setVerified($supplier, $requestedVerified);
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            ImageStorage::delete([$newLogoPath, $newCoverPath, $newCatalogCoverPath], 'supplier update rollback');

            throw $e;
        }

        // Old files removed only after the new paths are committed.
        if ($shouldReplaceLogo && $oldLogoPath && $oldLogoPath !== $newLogoPath) {
            ImageStorage::delete($oldLogoPath, 'supplier logo replacement');
        }
        if ($shouldReplaceCover && $oldCoverPath && $oldCoverPath !== $newCoverPath) {
            ImageStorage::delete($oldCoverPath, 'supplier cover replacement');
        }
        if ($shouldReplaceCatalogCover && $oldCatalogCoverPath && $oldCatalogCoverPath !== $newCatalogCoverPath) {
            ImageStorage::delete($oldCatalogCoverPath, 'supplier catalog cover replacement');
        }

        return $supplier;
    }

    /**
     * THE verification transition (verify / unverify endpoints, create, update), on the
     * locked current row:
     * - false => true: verified, next verification number, and the verification is recorded
     *   (published when the Supplier is publicly visible);
     * - true => false: unverified; the current verification's notification is no longer
     *   valid (a later verification takes a new number);
     * - unchanged: no write.
     *
     * @return bool whether the state changed
     */
    public function setVerified(Supplier $supplier, bool $verified): bool
    {
        return DB::transaction(function () use ($supplier, $verified) {
            $locked = Supplier::withTrashed()->whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            $supplier->setRawAttributes($locked->getAttributes(), true);

            if ($supplier->is_verified === $verified) {
                return false;
            }

            $supplier->is_verified = $verified;

            if ($verified) {
                $supplier->forceFill(['verification_seq' => (int) $supplier->verification_seq + 1]);
            }

            $supplier->save();

            if ($verified) {
                $this->notifications->recordSupplierVerified($supplier);
            }

            return true;
        });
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

    /**
     * One atomic unit: the Supplier, its Products (with images, delivery areas), its contacts
     * (FK cascade) and all provenance are deleted in a single transaction; files are deleted
     * only after it commits. Lock order: Supplier, Products (id), images (id). Holding the
     * Supplier lock makes a concurrent Product insert wait and then fail its foreign-key check.
     */
    public function forceDeleteSupplier(Supplier $supplier): void
    {
        $physicalFilesToDelete = DB::transaction(function () use ($supplier) {
            $locked = Supplier::withTrashed()->whereKey($supplier->id)->lockForUpdate()->first();

            if (! $locked) {
                return [];
            }

            $productIds = Product::withTrashed()
                ->where('supplier_id', $locked->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $files = $this->productService->forceDeleteProductRecords($productIds);

            foreach ([$locked->logo, $locked->cover, $locked->catalog_cover] as $path) {
                if ($path) {
                    $files[] = $path;
                }
            }

            Supplier::withTrashed()->whereKey($locked->id)->forceDelete();

            $this->lifecycleService->cleanProvenanceForForceDeletedRecords('supplier', [$locked->id]);

            return $files;
        }, 3);

        // Only after the outermost transaction commits (never for a rolled-back attempt).
        ImageStorage::deleteAfterCommit($physicalFilesToDelete, 'supplier force delete');
    }
}
