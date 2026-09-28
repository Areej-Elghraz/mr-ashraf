<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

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

    public function loadDerivedCategories($suppliers, string $context = 'admin'): void
    {
        $isPublic = $context === 'public';
        $isTrashed = $context === 'trashed';

        /*
        * Normalize:
        * - single Supplier
        * - Collection
        * - CursorPaginator / Paginator
        */
        if ($suppliers instanceof Supplier) {
            $supplierCollection = collect([$suppliers]);
        } elseif (
            $suppliers instanceof \Illuminate\Pagination\CursorPaginator
            || $suppliers instanceof \Illuminate\Pagination\LengthAwarePaginator
            || $suppliers instanceof \Illuminate\Pagination\Paginator
        ) {
            $supplierCollection = $suppliers->getCollection();
        } elseif ($suppliers instanceof \Illuminate\Support\Collection) {
            $supplierCollection = $suppliers;
        } else {
            $supplierCollection = collect($suppliers);
        }

        $supplierCollection = $supplierCollection
            ->filter(fn($supplier) => $supplier instanceof Supplier)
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
        $productsQuery = Product::query()
            ->whereIn('products.supplier_id', $supplierIds);

        if ($isPublic) {
            $productsQuery->publiclyEligible();
        } elseif ($isTrashed) {
            $productMorph = (new Product)->getMorphClass();
            $supplierMorph = (new Supplier)->getMorphClass();

            $productsQuery
                ->withTrashed()
                ->where(function ($q) use ($productMorph, $supplierMorph) {
                    $q->whereNull('products.deleted_at')
                        ->orWhereExists(function ($sub) use ($productMorph, $supplierMorph) {
                            $sub->selectRaw('1')
                                ->from('deletion_blocks')
                                ->whereColumn(
                                    'deletion_blocks.blockable_id',
                                    'products.id'
                                )
                                ->where(
                                    'deletion_blocks.blockable_type',
                                    $productMorph
                                )
                                ->whereColumn(
                                    'deletion_blocks.source_id',
                                    'products.supplier_id'
                                )
                                ->where(
                                    'deletion_blocks.source_type',
                                    $supplierMorph
                                );
                        });
                });
        } else {
            $productsQuery->whereNull('products.deleted_at');
        }

        $results = $productsQuery
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->select(
                'products.supplier_id',
                DB::raw(
                    'COALESCE(categories.parent_id, categories.id) as parent_category_id'
                )
            )
            ->distinct()
            ->get();

        $categoryIds = $results
            ->pluck('parent_category_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        /*
        * CategoryResource counts are GLOBAL Category counts
        * for the current context — never Supplier-specific.
        */
        $categoriesQuery = Category::query()
            ->whereIn('categories.id', $categoryIds);

        if ($isPublic) {
            $categoriesQuery->public();

            $categoryContext = 'public';
        } else {
            /*
            * Supplier being trashed does NOT make its Categories trashed.
            * Category counts remain global Admin Category counts.
            */
            $categoryContext = 'admin';
        }

        $categories = $categoriesQuery
            ->prepareResourceContext(
                $categoryContext,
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

        if ($logo) {
            $logoPath = $logo->store('suppliers/logos', 'public');
        }

        if ($cover) {
            $coverPath = $cover->store('suppliers/covers', 'public');
        }

        $isVisible = $data['is_visible'] ?? true;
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
        } catch (Exception $e) {
            DB::rollBack();

            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }
            if ($coverPath) {
                Storage::disk('public')->delete($coverPath);
            }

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

        if ($newLogo) {
            $newLogoPath = $newLogo->store('suppliers/logos', 'public');
            $data['logo'] = $newLogoPath;
            $shouldReplaceLogo = true;
        }

        if ($newCover) {
            $newCoverPath = $newCover->store('suppliers/covers', 'public');
            $data['cover'] = $newCoverPath;
            $shouldReplaceCover = true;
        }

        $requestedIsVisible = null;
        if (array_key_exists('is_visible', $data)) {
            $requestedIsVisible = $data['is_visible'];
            unset($data['is_visible']);
        }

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

            if ($shouldReplaceLogo && $oldLogoPath) {
                Storage::disk('public')->delete($oldLogoPath);
            }
            if ($shouldReplaceCover && $oldCoverPath) {
                Storage::disk('public')->delete($oldCoverPath);
            }

            return $supplier;
        } catch (Exception $e) {
            DB::rollBack();

            if ($newLogoPath) {
                Storage::disk('public')->delete($newLogoPath);
            }
            if ($newCoverPath) {
                Storage::disk('public')->delete($newCoverPath);
            }

            throw $e;
        }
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
        foreach ($physicalFilesToDelete as $file) {
            try {
                Storage::disk('public')->delete($file);
            } catch (Exception $e) {
                Log::error("Failed to clean up file after supplier force delete: {$file}", ['exception' => $e->getMessage()]);
            }
        }
    }
}
