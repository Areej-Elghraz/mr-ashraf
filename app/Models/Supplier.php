<?php

namespace App\Models;

use App\Services\CategoryService;
use App\Support\LikeSearch;
use App\Support\LimitPolicy;
use App\Support\QueryContext;
use App\Support\SearchRelevance;
use App\Traits\PaginatesCollections;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['manager', 'name', 'logo', 'cover', 'catalog_cover', 'description', 'is_visible', 'is_verified'])]
class Supplier extends Model
{
    use HasFactory, PaginatesCollections, SoftDeletes;

    protected $with = ['contacts'];

    /**
     * Re-read a Supplier's final persisted state prepared for SupplierResource in the
     * given context (counts + requested `products` preview via prepareResourceContext;
     * contacts via $with).
     *
     * @param  array<int, string>  $includes
     * @param  array<string, int>  $previewLimits
     */
    public static function findForResource(int $id, string $context, array $includes = [], array $previewLimits = []): self
    {
        QueryContext::ensureValid($context);

        $query = match ($context) {
            QueryContext::PUBLIC => static::public(),
            QueryContext::ADMIN => static::query(),
            QueryContext::TRASHED => static::onlyTrashed(),
        };

        return $query->prepareResourceContext($context, $includes, $previewLimits)->findOrFail($id);
    }

    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
            'is_verified' => 'boolean',
            'verification_seq' => 'integer',
        ];
    }

    public function scopePublic($query)
    {
        return $query->where('is_visible', true);
    }

    public function contacts()
    {
        return $this->hasMany(SupplierContact::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function scopeApplyIndexFilters($query, $request, string $context)
    {
        QueryContext::ensureValid($context);

        $isTrashed = $context === 'trashed';

        if (($search = self::activeSearchTerm($request)) !== null) {
            $query->where(function ($q) use ($search, $context, $isTrashed) {
                $q->whereContains('name', $search)
                    ->orWhereContains('manager', $search)
                    ->orWhereHas('products', function ($pq) use ($search, $context, $isTrashed) {
                        $pq->forSupplierContext($context)
                            ->whereHas('category', function ($cq) use ($search, $isTrashed) {
                                if ($isTrashed) {
                                    $cq->withTrashed();
                                }

                                $cq->where(function ($nameQuery) use ($search, $isTrashed) {
                                    $nameQuery->whereContains('name', $search)
                                        ->orWhereHas('parent', function ($pq2) use ($search, $isTrashed) {
                                            if ($isTrashed) {
                                                $pq2->withTrashed();
                                            }

                                            $pq2->whereContains('name', $search);
                                        });
                                });
                            });
                    });
            });
        }

        if ($request->has('category_ids') && is_array($request->category_ids)) {
            $categoryService = app(CategoryService::class);
            $expandedCategoryIds = $categoryService->getExpandedCategoryIds($request->category_ids, $isTrashed);

            $query->whereHas('products', function ($q) use ($expandedCategoryIds, $context) {
                $q->forSupplierContext($context)
                    ->whereIn('products.category_id', $expandedCategoryIds);
            });
        }

        // `categories` is derived through Products (SupplierService::loadDerivedCategories).
        $includes = [];

        if ($request->has('includes') && is_array($request->includes)) {
            $includes = array_values(array_diff($request->includes, ['categories']));
        }

        $query->prepareResourceContext(
            $context,
            $includes,
            LimitPolicy::previewLimits($request, ['products'])
        );

        return $query;
    }

    /**
     * Prepare counts and eager loads for the given context.
     *
     * products_count          = Products applicable to the Supplier in this context.
     * parent_categories_count = DISTINCT Parent Categories mapped from those Products
     *                           (Product on Parent => Parent, Product on Child => Child.parent).
     *
     * `products` include = bounded per-Supplier preview of the same applicable Products,
     * in canonical Product listing order. The counts above always describe the full set.
     *
     * @param  array<int, string>  $includes
     * @param  array<string, int>  $previewLimits  e.g. ['products' => 4]
     */
    public function scopePrepareResourceContext($query, string $context, array $includes = [], array $previewLimits = [])
    {
        QueryContext::ensureValid($context);

        if (in_array('products', $includes, true)) {
            $productsLimit = $previewLimits['products'] ?? LimitPolicy::defaultPreviewLimit();
            $referenceTime = now();

            $query->with(['products' => function ($q) use ($context, $productsLimit, $referenceTime) {
                $q->forSupplierContext($context)
                    // Serialized is_featured uses the same internal evaluation time as the order.
                    ->select('products.*')
                    ->selectRaw(Product::CURRENTLY_FEATURED_SQL.' as current_featured_sort', [$referenceTime, $referenceTime])
                    ->withAllGovernoratesFlag()
                    ->orderByCanonicalListing()
                    ->limit($productsLimit);
            }]);
        }

        $parentCountQuery = Product::query()
            ->forSupplierContext($context)
            ->join('categories as mapped_categories', 'mapped_categories.id', '=', 'products.category_id')
            ->whereColumn('products.supplier_id', 'suppliers.id')
            ->selectRaw('COUNT(DISTINCT COALESCE(mapped_categories.parent_id, mapped_categories.id))');

        if ($context === 'admin') {
            $parentCountQuery->whereNull('mapped_categories.deleted_at');
        }

        // Select before withCount so the count column is not overwritten.
        $query->select('suppliers.*')->selectSub($parentCountQuery, 'parent_categories_count');

        $query->withCount(['products' => function ($q) use ($context) {
            $q->forSupplierContext($context);
        }]);

        return $query;
    }

    public function scopeVerified($query)
    {
        return $query->where('suppliers.is_verified', true);
    }

    /**
     * The search term the index filter applies (present and truthy), else null.
     */
    private static function activeSearchTerm($request): ?string
    {
        return $request !== null && $request->has('search') && $request->search ? (string) $request->search : null;
    }

    /**
     * Public ordering: publicly eligible products_count DESC, created_at DESC, id DESC
     * (verification does not affect the order). The query must already carry the prepared
     * products_count (prepareResourceContext); it is wrapped so the count becomes a plain
     * column, keeping cursor pagination on real columns (as Category::scopeApplyIndexSort).
     * Admin ordering: created_at DESC, id DESC. Trashed ordering: deleted_at DESC, id DESC.
     *
     * With an active search term (pass the index request), every context puts search_relevance
     * DESC first: 5 exact name, 4 name prefix, 3 name contains, 2 manager contains, 1 the
     * remaining matches (Category / Parent Category names through Products).
     */
    public function scopeApplyIndexSort($query, string $context, $request = null)
    {
        QueryContext::ensureValid($context);

        $baseQuery = $query->getQuery();
        $search = self::activeSearchTerm($request);

        if ($search !== null) {
            [$sql, $bindings] = SearchRelevance::expression([
                ...SearchRelevance::nameConditions('suppliers.name', $search),
                [LikeSearch::condition('suppliers.manager'), LikeSearch::containsPattern($search)],
            ]);

            // Selected below the wrapper, so the cursor compares a real column.
            $baseQuery->selectRaw("{$sql} as ".SearchRelevance::COLUMN, $bindings);
        }

        if ($context === QueryContext::PUBLIC || $search !== null) {
            $query->setQuery(
                $baseQuery->newQuery()
                    ->fromSub($baseQuery, 'suppliers')
                    ->select('suppliers.*')
            );
        }

        if ($search !== null) {
            $query->orderByDesc(SearchRelevance::COLUMN);
        }

        if ($context === QueryContext::PUBLIC) {
            $query->orderByDesc('products_count');
        }

        return $query->orderByDesc($context === QueryContext::TRASHED ? 'deleted_at' : 'created_at')
            ->orderByDesc('id');
    }

    public function scopeUnverified($query)
    {
        return $query->where('suppliers.is_verified', false);
    }
}
