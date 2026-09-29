<?php

namespace App\Models;

use App\Support\LimitPolicy;
use App\Support\QueryContext;
use App\Traits\PaginatesCollections;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

#[Fillable(['parent_id', 'name', 'image', 'is_visible'])]
class Category extends Model
{
    use HasFactory, PaginatesCollections, SoftDeletes;

    public function deletionBlocks()
    {
        return $this->morphMany(DeletionBlock::class, 'blockable');
    }

    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
        ];
    }

    /**
     * Canonical Public eligibility for a Category row itself.
     *
     * Parent: visible and not soft-deleted.
     * Child:  visible and not soft-deleted, AND its Parent visible and not soft-deleted.
     *
     * Columns are qualified with the query's actual table alias so the scope is also
     * correct inside self-referencing relation subqueries (parent/children).
     */
    public function scopePubliclyEligible($query)
    {
        $table = self::queryTableAlias($query);

        return $query->where("{$table}.is_visible", true)
            ->whereNull("{$table}.deleted_at")
            ->where(function ($sub) use ($table) {
                $sub->whereNull("{$table}.parent_id")
                    ->orWhereIn("{$table}.parent_id", function ($parents) {
                        $parents->select('eligible_parent_categories.id')
                            ->from('categories as eligible_parent_categories')
                            ->where('eligible_parent_categories.is_visible', true)
                            ->whereNull('eligible_parent_categories.deleted_at');
                    });
            });
    }

    /**
     * Validation rule for `parent_id` (hierarchy is exactly Parent -> Child): the referenced
     * Category must exist, not be soft-deleted, and be top-level itself. Hidden-but-active
     * Parents are valid (visibility is not hierarchy eligibility).
     */
    public static function validParentRule(): Exists
    {
        return Rule::exists('categories', 'id')
            ->whereNull('deleted_at')
            ->whereNull('parent_id');
    }

    /**
     * Re-read a Category's final persisted state prepared for CategoryResource in the
     * given context (counts + requested relationships via prepareResourceContext).
     *
     * @param  array<int, string>  $includes
     * @param  array<string, int>  $previewLimits
     */
    public static function findForResource(int $id, string $context, array $includes = [], array $previewLimits = []): self
    {
        QueryContext::ensureValid($context);

        $query = match ($context) {
            QueryContext::PUBLIC => static::query()->publiclyEligible(),
            QueryContext::ADMIN => static::query(),
            QueryContext::TRASHED => static::onlyTrashed(),
        };

        return $query->prepareResourceContext($context, $includes, $previewLimits)->findOrFail($id);
    }

    /**
     * Wrap a prepared Category query so the effective Product count is a plain column:
     * products_count + children_products_count (the latter is 0 for Child rows), i.e. the
     * same aggregates CategoryResource combines.
     */
    public static function withEffectiveProductsCount(QueryBuilder $preparedQuery): QueryBuilder
    {
        return $preparedQuery->newQuery()
            ->fromSub($preparedQuery, 'categories')
            ->select('categories.*')
            ->selectRaw('(categories.products_count + categories.children_products_count) as effective_products_count');
    }

    /**
     * Trashed-context counts, row-state based (one correlated subquery per count, no N+1).
     *
     * Active row (deleted_at IS NULL) => Admin-active definitions.
     * Trashed row => deletion provenance, DISTINCT records via EXISTS:
     *   children_count          = direct Children carrying a deletion cause sourced by this Category;
     *   products_count          = direct Products carrying a Category cause sourced by this Category
     *                             or by its Parent (same count whether a Child is nested or standalone);
     *   children_products_count = Products of those Children carrying this Category's cause.
     */
    private static function selectTrashedContextCounts($query): void
    {
        $categoryMorph = (new self)->getMorphClass();
        $productMorph = (new Product)->getMorphClass();

        $childCausedByThisCategory = function ($exists) use ($categoryMorph) {
            $exists->selectRaw('1')
                ->from('deletion_blocks')
                ->where('deletion_blocks.blockable_type', $categoryMorph)
                ->whereColumn('deletion_blocks.blockable_id', 'ctx_children.id')
                ->where('deletion_blocks.source_type', $categoryMorph)
                ->whereColumn('deletion_blocks.source_id', 'categories.id');
        };

        $productCausedBy = function (bool $includeParentCause) use ($categoryMorph, $productMorph) {
            return function ($exists) use ($categoryMorph, $productMorph, $includeParentCause) {
                $exists->selectRaw('1')
                    ->from('deletion_blocks')
                    ->where('deletion_blocks.blockable_type', $productMorph)
                    ->whereColumn('deletion_blocks.blockable_id', 'ctx_products.id')
                    ->where('deletion_blocks.source_type', $categoryMorph)
                    ->where(function ($source) use ($includeParentCause) {
                        $source->whereColumn('deletion_blocks.source_id', 'categories.id');

                        if ($includeParentCause) {
                            $source->orWhereColumn('deletion_blocks.source_id', 'categories.parent_id');
                        }
                    });
            };
        };

        $counts = [
            'children_count' => [
                DB::table('categories as ctx_children')->selectRaw('COUNT(*)')
                    ->whereColumn('ctx_children.parent_id', 'categories.id')
                    ->whereNull('ctx_children.deleted_at'),
                DB::table('categories as ctx_children')->selectRaw('COUNT(*)')
                    ->whereColumn('ctx_children.parent_id', 'categories.id')
                    ->whereExists($childCausedByThisCategory),
            ],
            'products_count' => [
                DB::table('products as ctx_products')->selectRaw('COUNT(*)')
                    ->whereColumn('ctx_products.category_id', 'categories.id')
                    ->whereNull('ctx_products.deleted_at'),
                DB::table('products as ctx_products')->selectRaw('COUNT(*)')
                    ->whereColumn('ctx_products.category_id', 'categories.id')
                    ->whereExists($productCausedBy(true)),
            ],
            'children_products_count' => [
                DB::table('products as ctx_products')->selectRaw('COUNT(*)')
                    ->whereNull('ctx_products.deleted_at')
                    ->whereIn('ctx_products.category_id', function ($children) {
                        $children->select('ctx_children.id')
                            ->from('categories as ctx_children')
                            ->whereColumn('ctx_children.parent_id', 'categories.id')
                            ->whereNull('ctx_children.deleted_at');
                    }),
                DB::table('products as ctx_products')->selectRaw('COUNT(*)')
                    ->whereIn('ctx_products.category_id', function ($children) use ($childCausedByThisCategory) {
                        $children->select('ctx_children.id')
                            ->from('categories as ctx_children')
                            ->whereColumn('ctx_children.parent_id', 'categories.id')
                            ->whereExists($childCausedByThisCategory);
                    })
                    ->whereExists($productCausedBy(false)),
            ],
        ];

        if ($query->getQuery()->columns === null) {
            $query->select('categories.*');
        }

        foreach ($counts as $alias => [$active, $trashed]) {
            $query->selectRaw(
                "CASE WHEN categories.deleted_at IS NULL THEN ({$active->toSql()}) ELSE ({$trashed->toSql()}) END as {$alias}",
                array_merge($active->getBindings(), $trashed->getBindings())
            );
        }
    }

    /**
     * Deterministic Children preview order (window-safe expressions, no select aliases).
     *
     * Public: effective public Product count DESC (for a Child: its direct publicly eligible
     * Products), then id DESC — the Public Category order. Admin/Trashed: id ASC.
     */
    private static function orderChildrenPreview($query, string $context): void
    {
        if ($context === QueryContext::PUBLIC) {
            $query->orderByDesc(
                Product::query()
                    ->publiclyEligible()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('products.category_id', 'categories.id')
            )->orderByDesc('categories.id');

            return;
        }

        $query->orderBy('categories.id');
    }

    /**
     * Attach the bounded `products` preview to each Category (relation `products`).
     *
     * Same Product set as the prepared products_count / children_products_count for the
     * context, so a Parent previews its direct Products + Products of its applicable direct
     * Children (no grandchildren) and a Child previews its direct Products only:
     *
     * public  => canonical publicly eligible Products (eligible direct Children only);
     * admin   => non-soft-deleted Products (hidden included) of the Category and of its
     *            non-soft-deleted direct Children;
     * trashed => row-state based like the Trashed counts: an active row uses the Admin
     *            definition; a trashed row uses deletion provenance (direct Products caused by
     *            this Category or its Parent; Children and their Products caused by this Category).
     *
     * Canonical Product order (currently Featured, created_at DESC, id DESC) evaluated at one
     * internal reference time (not exposed), limited per Category with ROW_NUMBER() in ONE query.
     */
    public static function loadProductsPreview(EloquentCollection $categories, string $context, int $limit): void
    {
        QueryContext::ensureValid($context);

        $categories = $categories->filter(fn ($category) => $category instanceof self);

        if ($categories->isEmpty()) {
            return;
        }

        $candidateQueries = [];

        if ($context === QueryContext::TRASHED) {
            [$trashedRows, $activeRows] = $categories->partition(fn (self $category) => $category->deleted_at !== null);

            if ($activeRows->isNotEmpty()) {
                $candidateQueries = self::productPreviewCandidates(QueryContext::ADMIN, $activeRows->modelKeys());
            }

            if ($trashedRows->isNotEmpty()) {
                $candidateQueries = array_merge($candidateQueries, self::trashedProductPreviewCandidates($trashedRows->modelKeys()));
            }
        } else {
            $candidateQueries = self::productPreviewCandidates($context, $categories->modelKeys());
        }

        $candidates = array_shift($candidateQueries);

        foreach ($candidateQueries as $candidateQuery) {
            $candidates->unionAll($candidateQuery);
        }

        $referenceTime = now();
        $featured = Product::CURRENTLY_FEATURED_SQL;

        $ranked = Product::query()
            ->withTrashed()
            ->joinSub($candidates, 'preview_candidates', 'preview_candidates.preview_product_id', '=', 'products.id')
            ->select('products.*', 'preview_candidates.preview_owner_id')
            // Serialized is_featured uses the same internal evaluation time as the order.
            ->selectRaw("{$featured} as current_featured_sort", [$referenceTime, $referenceTime])
            ->selectRaw(
                "ROW_NUMBER() OVER (PARTITION BY preview_candidates.preview_owner_id ORDER BY {$featured} DESC, products.created_at DESC, products.id DESC) as preview_rank",
                [$referenceTime, $referenceTime]
            );

        $previews = Product::query()
            ->withTrashed()
            ->fromSub($ranked, 'products')
            ->where('preview_rank', '<=', $limit)
            ->orderBy('preview_owner_id')
            ->orderBy('preview_rank')
            ->get()
            ->groupBy(fn (Product $product) => (int) $product->preview_owner_id);

        foreach ($categories as $category) {
            $category->setRelation(
                'products',
                (new Product)->newCollection($previews->get($category->getKey(), collect())->values()->all())
            );
        }
    }

    /**
     * Public / Admin preview candidates: (preview_owner_id, preview_product_id) rows.
     *
     * @param  array<int, int>  $categoryIds
     * @return array<int, QueryBuilder>
     */
    private static function productPreviewCandidates(string $context, array $categoryIds): array
    {
        $isPublic = $context === QueryContext::PUBLIC;

        $direct = Product::query()
            ->whereIn('products.category_id', $categoryIds)
            ->select('products.category_id as preview_owner_id', 'products.id as preview_product_id');

        $viaChildren = Product::query()
            ->join('categories as preview_children', 'preview_children.id', '=', 'products.category_id')
            ->whereIn('preview_children.parent_id', $categoryIds)
            ->whereNull('preview_children.deleted_at')
            ->select('preview_children.parent_id as preview_owner_id', 'products.id as preview_product_id');

        if ($isPublic) {
            $direct->publiclyEligible();
            $viaChildren->publiclyEligible()->where('preview_children.is_visible', true);
        }

        return [$direct->toBase(), $viaChildren->toBase()];
    }

    /**
     * Trashed-row preview candidates by deletion provenance (mirrors selectTrashedContextCounts).
     *
     * @param  array<int, int>  $categoryIds
     * @return array<int, QueryBuilder>
     */
    private static function trashedProductPreviewCandidates(array $categoryIds): array
    {
        $categoryMorph = (new self)->getMorphClass();
        $productMorph = (new Product)->getMorphClass();

        $productCausedBy = function (string $sourceColumn, ?string $alternativeSourceColumn = null) use ($categoryMorph, $productMorph) {
            return function ($exists) use ($categoryMorph, $productMorph, $sourceColumn, $alternativeSourceColumn) {
                $exists->selectRaw('1')
                    ->from('deletion_blocks')
                    ->where('deletion_blocks.blockable_type', $productMorph)
                    ->whereColumn('deletion_blocks.blockable_id', 'products.id')
                    ->where('deletion_blocks.source_type', $categoryMorph)
                    ->where(function ($source) use ($sourceColumn, $alternativeSourceColumn) {
                        $source->whereColumn('deletion_blocks.source_id', $sourceColumn);

                        if ($alternativeSourceColumn !== null) {
                            $source->orWhereColumn('deletion_blocks.source_id', $alternativeSourceColumn);
                        }
                    });
            };
        };

        // Direct Products carrying a Category cause sourced by this Category or by its Parent.
        $direct = Product::query()
            ->withTrashed()
            ->join('categories as preview_owner', 'preview_owner.id', '=', 'products.category_id')
            ->whereIn('preview_owner.id', $categoryIds)
            ->whereExists($productCausedBy('preview_owner.id', 'preview_owner.parent_id'))
            ->select('preview_owner.id as preview_owner_id', 'products.id as preview_product_id');

        // Products of Children deleted by this Category, carrying this Category's cause.
        $viaChildren = Product::query()
            ->withTrashed()
            ->join('categories as preview_children', 'preview_children.id', '=', 'products.category_id')
            ->whereIn('preview_children.parent_id', $categoryIds)
            ->whereExists(function ($exists) use ($categoryMorph) {
                $exists->selectRaw('1')
                    ->from('deletion_blocks')
                    ->where('deletion_blocks.blockable_type', $categoryMorph)
                    ->whereColumn('deletion_blocks.blockable_id', 'preview_children.id')
                    ->where('deletion_blocks.source_type', $categoryMorph)
                    ->whereColumn('deletion_blocks.source_id', 'preview_children.parent_id');
            })
            ->whereExists($productCausedBy('preview_children.parent_id'))
            ->select('preview_children.parent_id as preview_owner_id', 'products.id as preview_product_id');

        return [$direct->toBase(), $viaChildren->toBase()];
    }

    /**
     * The table name or alias the given Category query selects from.
     */
    private static function queryTableAlias($query): string
    {
        $from = $query->getQuery()->from;

        return ($position = strripos($from, ' as ')) !== false
            ? trim(substr($from, $position + 4))
            : $from;
    }

    /**
     * Constrain a related (parent/children) Category query to the given context.
     */
    private static function constrainRelatedToContext($query, string $context): void
    {
        if ($context === QueryContext::PUBLIC) {
            $query->publiclyEligible();
        } elseif ($context === QueryContext::TRASHED) {
            $query->withTrashed();
        }
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function childrenProducts()
    {
        return $this->hasManyThrough(Product::class, Category::class, 'parent_id', 'category_id', 'id', 'id');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function allProducts()
    {
        return $this->hasMany(Product::class, 'category_id', 'id')
            ->orWhereHas('category', function ($q) {
                $q->whereColumn('parent_id', 'categories.id');
            });
    }

    public function scopeApplyIndexFilters($query, $request, string $context)
    {
        QueryContext::ensureValid($context);

        $isPublic = $context === QueryContext::PUBLIC;

        $includes = [];
        if ($request->has('includes') && is_array($request->includes)) {
            $includes = $request->includes;
        }

        $query->prepareResourceContext($context, $includes, LimitPolicy::previewLimits($request, ['children', 'products']));

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search, $context) {
                $q->where('categories.name', 'like', "%{$search}%")
                    ->orWhereHas('parent', function ($pq) use ($search, $context) {
                        self::constrainRelatedToContext($pq, $context);
                        $pq->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('children', function ($cq) use ($search, $context) {
                        self::constrainRelatedToContext($cq, $context);
                        $cq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $isParentQuery = false;

        // Admin sometimes uses parent_only=1 or parent_id
        // Public uses them too.
        if ($request->input('parent_only', false)) {
            $query->whereNull('parent_id');
            $isParentQuery = true;
        }

        if ($request->has('parent_id')) {
            if ($request->parent_id === 'null' || $request->parent_id === null) {
                $query->whereNull('parent_id');
                $isParentQuery = true;
            } else {
                $query->where('parent_id', $request->parent_id);
                $isParentQuery = false;
            }
        }
        // elseif (! $request->input('parent_only', false) && ! $request->has('supplier_id')) {
        //     // Default behavior if neither parent_id nor parent_only is provided,
        //     // EXCEPT if we are filtering by supplier (then we shouldn't force parent_id to null).
        //     // Actually, in Public API, it was forced to null.
        //     // Wait, what if we use supplier constraint via NestedProductController?
        //     // NestedProductController uses Category::whereHas(...) directly but if we use this scope...
        //     // So if `categoriesBySupplier` sets a supplier_id we can skip this default.
        //     $query->whereNull('parent_id');
        //     $isParentQuery = true;
        // }

        // Supplier filter for nested controller `categoriesBySupplier`
        if ($request->has('supplier_id')) {
            $supplierId = $request->supplier_id;

            // Only return top-level parents
            $query->whereNull('parent_id');

            $query->where(function ($q) use ($supplierId, $isPublic) {
                // Direct products on parent
                $q->whereHas('products', function ($pq) use ($supplierId, $isPublic) {
                    if ($isPublic) {
                        $pq->publiclyEligible();
                    }
                    $pq->where('supplier_id', $supplierId);
                })
                    // Or products on child categories
                    ->orWhereHas('children.products', function ($cpq) use ($supplierId, $isPublic) {
                        if ($isPublic) {
                            $cpq->publiclyEligible();
                        }
                        $cpq->where('supplier_id', $supplierId);
                    });
            });
        }

        return $query;
    }

    /**
     * Public ordering: greatest EFFECTIVE public Product count, then id DESC.
     *
     * The effective count is derived from the same prepared aggregates CategoryResource uses
     * (products_count + children_products_count; the latter is 0 for Child rows). The query is
     * wrapped so the sum becomes a plain column, keeping cursor pagination on real columns.
     */
    public function scopeApplyIndexSort($query, string $context)
    {
        QueryContext::ensureValid($context);

        if ($context !== QueryContext::PUBLIC) {
            return $query;
        }

        $baseQuery = $query->getQuery();

        $withEffectiveCount = self::withEffectiveProductsCount($baseQuery);

        $query->setQuery(
            $baseQuery->newQuery()
                ->fromSub($withEffectiveCount, 'categories')
                ->select('categories.*')
        );

        return $query->orderByDesc('effective_products_count')->orderByDesc('id');
    }

    // public function scopePrepareResourceContext($query, $context = 'public', $includes = [])
    // {
    //     $isPublic = ($context === 'public');
    //     $isTrashed = ($context === 'trashed');

    //     // $includesToLoad = [];
    //     // foreach ($includes as $include) {
    //     //     if ($include === 'children') {
    //     //         $includesToLoad['children'] = function ($q) use ($context) {
    //     //             $q->prepareResourceContext($context);
    //     //         };
    //     //     } elseif ($include === 'parent') {
    //     //         $includesToLoad['parent'] = function ($q) use ($context) {
    //     //             $q->prepareResourceContext($context);
    //     //         };
    //     //     } else {
    //     //         $includesToLoad[] = $include;
    //     //     }
    //     // }

    //     $includesToLoad = [];

    //     foreach ($includes as $include) {
    //         if ($include === 'children') {
    //             $includesToLoad['children'] = function ($q) use ($context) {
    //                 $q->prepareResourceContext($context);

    //                 if ($context === 'trashed') {
    //                     $q->onlyTrashed()
    //                         ->whereHas('deletionBlocks', function ($blockQuery) {
    //                             $blockQuery
    //                                 ->where('source_type', 'category')
    //                                 ->whereColumn(
    //                                     'source_id',
    //                                     'categories.parent_id'
    //                                 );
    //                         });
    //                 }
    //             };
    //         } elseif ($include === 'parent') {
    //             $includesToLoad['parent'] = function ($q) use ($context) {
    //                 if ($context === 'trashed') {
    //                     $q->withTrashed();
    //                 }

    //                 $q->prepareResourceContext($context);
    //             };
    //         } else {
    //             $includesToLoad[] = $include;
    //         }
    //     }

    //     if (! empty($includesToLoad)) {
    //         $query->with($includesToLoad);
    //     }

    //     if ($isPublic) {
    //         $query->withCount([
    //             'products' => fn($q) => $q->publiclyEligible(),
    //             'childrenProducts' => fn($q) => $q->publiclyEligible(),
    //             'children' => fn($q) => $q->public(),
    //         ]);
    //     } else {
    //         $query->withCount([
    //             'products' => function ($q) use ($isTrashed) {
    //                 if ($isTrashed) {
    //                     $q->withTrashed();
    //                 }
    //             },

    //             'childrenProducts' => function ($q) use ($isTrashed) {
    //                 if ($isTrashed) {
    //                     $q->withTrashed();
    //                 }
    //             },

    //             'children' => function ($q) use ($isTrashed) {
    //                 if ($isTrashed) {
    //                     $q->onlyTrashed()
    //                         ->whereHas('deletionBlocks', function ($blockQuery) {
    //                             $blockQuery
    //                                 ->where('source_type', 'category')
    //                                 ->whereColumn(
    //                                     'source_id',
    //                                     'categories.parent_id'
    //                                 );
    //                         });
    //                 }
    //             },
    //         ]);
    //     }
    //     // } else {
    //     //     $query->withCount([
    //     //         'products' => function ($q) use ($isTrashed) {
    //     //             if ($isTrashed) {
    //     //                 $q->withTrashed();
    //     //             }
    //     //         },
    //     //         'childrenProducts' => function ($q) use ($isTrashed) {
    //     //             if ($isTrashed) {
    //     //                 $q->withTrashed();
    //     //             }
    //     //         },
    //     //         'children' => function ($q) use ($isTrashed) {
    //     //             if ($isTrashed) {
    //     //                 $q->withTrashed();
    //     //             }
    //     //         },
    //     //     ]);
    //     // }

    //     return $query;
    // }

    /**
     * @param  array<int, string>  $includes
     * @param  array<string, int>  $previewLimits  e.g. ['children' => 4]
     */
    public function scopePrepareResourceContext($query, string $context, array $includes = [], array $previewLimits = [])
    {
        QueryContext::ensureValid($context);

        $isPublic = $context === QueryContext::PUBLIC;
        $isTrashed = $context === 'trashed';

        /*
            |--------------------------------------------------------------------------
            | Relationships
            |--------------------------------------------------------------------------
        */
        $includesToLoad = [];

        foreach ($includes as $include) {
            if ($include === 'children') {
                $childrenLimit = $previewLimits['children'] ?? LimitPolicy::defaultPreviewLimit();

                // Bounded per-Parent preview (direct Children only, never recursive).
                $includesToLoad['children'] = function ($q) use ($context, $childrenLimit) {
                    if ($context === 'trashed') {
                        // Nested under a trashed Parent = Children carrying that Parent's deletion
                        // cause (Case A and Case C), by provenance, not by deleted_at.
                        $q->withTrashed()->whereExists(function ($exists) {
                            $exists->selectRaw('1')
                                ->from('deletion_blocks')
                                ->where('deletion_blocks.blockable_type', (new self)->getMorphClass())
                                ->whereColumn('deletion_blocks.blockable_id', 'categories.id')
                                ->where('deletion_blocks.source_type', (new self)->getMorphClass())
                                ->whereColumn('deletion_blocks.source_id', 'categories.parent_id');
                        });
                    } elseif ($context === 'public') {
                        $q->publiclyEligible();
                    }

                    $q->prepareResourceContext($context);
                    self::orderChildrenPreview($q, $context);
                    $q->limit($childrenLimit);
                };
            } elseif ($include === 'parent') {
                $includesToLoad['parent'] = function ($q) use ($context) {
                    if ($context === 'trashed') {
                        $q->withTrashed();
                    } elseif ($context === 'public') {
                        $q->publiclyEligible();
                    }

                    $q->prepareResourceContext($context);
                };
            } elseif ($include === 'products') {
                $productsLimit = $previewLimits['products'] ?? LimitPolicy::defaultPreviewLimit();

                // Bounded per-Category Products preview, attached once the Categories are
                // retrieved (one windowed query for the whole page; never per Category).
                $query->afterQuery(function ($categories) use ($context, $productsLimit) {
                    if ($categories instanceof EloquentCollection) {
                        self::loadProductsPreview($categories, $context, $productsLimit);
                    }

                    return $categories;
                });
            }
        }

        if (! empty($includesToLoad)) {
            $query->with($includesToLoad);
        }

        /*
        |--------------------------------------------------------------------------
        | Counts
        |--------------------------------------------------------------------------
        |
        | products_count
        | = products assigned directly to this Category.
        |
        | children_products_count
        | = products assigned to direct Child Categories.
        |
        | CategoryResource combines both only when the current Category is Parent.
        |
        */

        if ($isPublic) {
            /*
            * Direct publicly eligible Products.
            */
            $query->withCount([
                'products' => function ($q) {
                    $q->publiclyEligible();
                },

                'children' => function ($q) {
                    $q->publiclyEligible();
                },
            ]);

            /*
            * Publicly eligible Products belonging to eligible direct children.
            *
            * Do not use childrenProducts here because we want the count semantics
            * to be explicit and consistent across all Category entry points.
            */
            $query->addSelect([
                'children_products_count' => Product::query()
                    ->selectRaw('COUNT(*)')
                    ->publiclyEligible()
                    ->whereIn('products.category_id', function ($subQuery) {
                        $subQuery
                            ->select('child_categories.id')
                            ->from('categories as child_categories')
                            ->whereColumn(
                                'child_categories.parent_id',
                                'categories.id'
                            )
                            ->whereNull('child_categories.deleted_at')
                            ->where(
                                'child_categories.is_visible',
                                true
                            );
                    }),
            ]);
        } elseif ($isTrashed) {
            self::selectTrashedContextCounts($query);
        } else {
            /*
            * Admin active context:
            * hidden Categories/Products are allowed,
            * soft-deleted records are excluded.
            */
            $query->withCount([
                'products',
                'children',
            ]);

            $query->addSelect([
                'children_products_count' => Product::query()
                    ->selectRaw('COUNT(*)')
                    ->whereIn('products.category_id', function ($subQuery) {
                        $subQuery
                            ->select('child_categories.id')
                            ->from('categories as child_categories')
                            ->whereColumn(
                                'child_categories.parent_id',
                                'categories.id'
                            )
                            ->whereNull(
                                'child_categories.deleted_at'
                            );
                    }),
            ]);
        }

        return $query;
    }

    // public function scopePrepareResourceContext(
    //     $query,
    //     string $context = 'public',
    //     array $includes = []
    // ) {
    //     $isPublic = $context === 'public';
    //     $isTrashed = $context === 'trashed';

    //     /*
    //  * Counts for the Category itself.
    //  */
    //     if ($isPublic) {
    //         $query->withCount([
    //             'products' => function ($q) {
    //                 $q->publiclyEligible();
    //             },

    //             'childrenProducts' => function ($q) {
    //                 $q->publiclyEligible();
    //             },

    //             'children' => function ($q) {
    //                 $q->public();
    //             },
    //         ]);
    //     } else {
    //         $query->withCount([
    //             'products' => function ($q) use ($isTrashed) {
    //                 if ($isTrashed) {
    //                     $q->withTrashed();
    //                 }
    //             },

    //             'childrenProducts' => function ($q) use ($isTrashed) {
    //                 if ($isTrashed) {
    //                     $q->withTrashed();
    //                 }
    //             },

    //             'children' => function ($q) use ($isTrashed) {
    //                 if ($isTrashed) {
    //                     $q->withTrashed();
    //                 }
    //             },
    //         ]);
    //     }

    //     /*
    //  * Relationships.
    //  *
    //  * IMPORTANT:
    //  * Every related Category must prepare its own counts too.
    //  */
    //     if (in_array('children', $includes, true)) {
    //         $query->with([
    //             'children' => function ($q) use ($context, $isPublic, $isTrashed) {
    //                 if ($isTrashed) {
    //                     $q->withTrashed();
    //                 } elseif ($isPublic) {
    //                     $q->public();
    //                 }

    //                 $q->prepareResourceContext($context);
    //             },
    //         ]);
    //     }

    //     if (in_array('parent', $includes, true)) {
    //         $query->with([
    //             'parent' => function ($q) use ($context, $isPublic, $isTrashed) {
    //                 if ($isTrashed) {
    //                     $q->withTrashed();
    //                 } elseif ($isPublic) {
    //                     $q->public();
    //                 }

    //                 $q->prepareResourceContext($context);
    //             },
    //         ]);
    //     }

    //     return $query;
    // }
}
