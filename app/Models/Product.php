<?php

namespace App\Models;

use App\Support\LikeSearch;
use App\Support\ProductPrice;
use App\Support\QueryContext;
use App\Support\SearchRelevance;
use App\Traits\PaginatesCollections;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'supplier_id',
    'category_id',
    'name',
    'price',
    'description',
    'delivery_available',
    'delivery_from_days',
    'delivery_to_days',
    'base_material',
    'color',
    'size',
    'style_pattern',
    'pieces_count',
    'manufacturing_origin_country',
    'base_material_visible',
    'color_visible',
    'size_visible',
    'style_pattern_visible',
    'pieces_count_visible',
    'manufacturing_origin_country_visible',
    'featured_from',
    'featured_until',
    'featured_cancelled_at',
    'is_visible',
])]
class Product extends Model
{
    use HasFactory, PaginatesCollections, SoftDeletes;

    /**
     * The fixed specification value columns (each has a `{field}_visible` flag).
     */
    public const SPECIFICATION_FIELDS = [
        'base_material',
        'color',
        'size',
        'style_pattern',
        'pieces_count',
        'manufacturing_origin_country',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'delivery_available' => 'boolean',
            'delivery_from_days' => 'integer',
            'delivery_to_days' => 'integer',
            'base_material_visible' => 'boolean',
            'color_visible' => 'boolean',
            'size_visible' => 'boolean',
            'style_pattern_visible' => 'boolean',
            'pieces_count_visible' => 'boolean',
            'manufacturing_origin_country_visible' => 'boolean',
            'featured_from' => 'datetime',
            'featured_until' => 'datetime',
            'featured_cancelled_at' => 'datetime',
            'featured_activation_seq' => 'integer',
            'new_started_at' => 'datetime',
            'is_visible' => 'boolean',
        ];
    }

    /*
    | Featured schedule persistence: every input is stored as the same INSTANT in the
    | application timezone (UTC). Offset-aware ISO-8601 values are converted
    | (2026-10-01T10:00:00+03:00 => 2026-10-01 07:00:00); naive values keep meaning
    | application-timezone wall time. Eloquent's datetime cast alone formats a parsed
    | value in its OWN offset, which silently dropped the offset before.
    */

    protected function featuredFrom(): Attribute
    {
        return Attribute::make(set: fn ($value) => $this->normalizeDateTimeInput($value));
    }

    protected function featuredUntil(): Attribute
    {
        return Attribute::make(set: fn ($value) => $this->normalizeDateTimeInput($value));
    }

    private function normalizeDateTimeInput(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->asDateTime($value)
            ->setTimezone(config('app.timezone'))
            ->format($this->getDateFormat());
    }

    /**
     * New on create: the New window starts at the creation time. `new_started_at` is not
     * fillable; afterwards only ProductService::restartNewWindowIfStillNew moves it.
     */
    protected static function booted(): void
    {
        static::creating(function (self $product) {
            if ($product->created_at === null) {
                $product->setCreatedAt($product->freshTimestamp());
            }

            $product->new_started_at ??= $product->created_at;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | "New" — the single canonical definition
    |--------------------------------------------------------------------------
    |
    | A Product is New at time T while T <= new_started_at + configured hours
    | (equivalently new_started_at >= T - hours). Serialization (is_new), the `new`
    | filter and the qualifying-edit restart all use this definition.
    */

    public static function newDurationHours(): int
    {
        return (int) config('mr_ashraf.product_new_duration_hours', 72);
    }

    /**
     * Earliest new_started_at that is still New at the given time.
     */
    public static function newWindowThreshold(CarbonInterface $at): Carbon
    {
        return Carbon::instance($at)->subHours(self::newDurationHours());
    }

    public function isNewAt(CarbonInterface $at): bool
    {
        return $this->new_started_at !== null
            && $this->new_started_at->gte(self::newWindowThreshold($at));
    }

    public function scopePubliclyEligible($query)
    {
        return $query->where('products.is_visible', true)
            ->whereNull('products.deleted_at')
            ->whereHas('supplier', function ($q) {
                $q->where('suppliers.is_visible', true)->whereNull('suppliers.deleted_at');
            })
            ->whereHas('category', function ($q) {
                // Canonical Category eligibility (Child requires an eligible Parent).
                $q->publiclyEligible();
            });
    }

    /**
     * Constrain Products to those applicable to their Supplier in the given context.
     *
     * public  => canonical publicly eligible Products.
     * admin   => non-soft-deleted Products, hidden included.
     * trashed => non-soft-deleted Products plus Products holding a deletion block
     *            sourced by their own Supplier (cascade provenance, overlapping causes kept).
     */
    public function scopeForSupplierContext($query, string $context)
    {
        QueryContext::ensureValid($context);

        if ($context === 'public') {
            return $query->publiclyEligible();
        }

        if ($context === 'trashed') {
            $productMorph = (new self)->getMorphClass();
            $supplierMorph = (new Supplier)->getMorphClass();

            return $query->withTrashed()->where(function ($q) use ($productMorph, $supplierMorph) {
                $q->whereNull('products.deleted_at')
                    ->orWhereExists(function ($sub) use ($productMorph, $supplierMorph) {
                        $sub->selectRaw('1')
                            ->from('deletion_blocks')
                            ->where('deletion_blocks.blockable_type', $productMorph)
                            ->whereColumn('deletion_blocks.blockable_id', 'products.id')
                            ->where('deletion_blocks.source_type', $supplierMorph)
                            ->whereColumn('deletion_blocks.source_id', 'products.supplier_id');
                    });
            });
        }

        return $query;
    }

    public function scopeFeatured($query, $referenceTime = null)
    {
        $time = $referenceTime ? Carbon::createFromTimestamp($referenceTime) : now();

        return $query->whereNotNull('featured_from')
            ->where('featured_from', '<=', $time)
            ->whereNotNull('featured_until')
            ->where('featured_until', '>=', $time)
            ->whereNull('featured_cancelled_at');
    }

    /**
     * The scopeFeatured() definition for this loaded row at $at (schedule contains $at and
     * not cancelled).
     */
    public function isFeaturedAt(CarbonInterface $at): bool
    {
        return $this->featured_from !== null
            && $this->featured_until !== null
            && $this->featured_cancelled_at === null
            && $this->featured_from->lte($at)
            && $this->featured_until->gte($at);
    }

    public function getIsNewAttribute(): bool
    {
        return $this->isNewAt(now());
    }

    public function scopeIsNew($query, ?CarbonInterface $at = null)
    {
        return $query->where('products.new_started_at', '>=', self::newWindowThreshold($at ?? now()));
    }

    public function scopeNotNew($query, ?CarbonInterface $at = null)
    {
        return $query->where('products.new_started_at', '<', self::newWindowThreshold($at ?? now()));
    }

    /**
     * Products whose price is announced (> 0; SQL already excludes NULL). The same rule as
     * ProductPrice::isAnnounced: used by `price_ranges` and the collection `filterable_count`.
     */
    public function scopeWithAnnouncedPrice($query)
    {
        return $query->where(ProductPrice::COLUMN, '>', 0);
    }

    /**
     * `meta.filterable_count` of a Product collection: the products of the SAME query (search and
     * every filter applied, before sorting and pagination) whose price is announced. Pass the
     * query before applyIndexSort, exactly like `total_count`.
     */
    public static function filterableCount($query): int
    {
        return (clone $query)->withAnnouncedPrice()->distinct()->count('products.id');
    }

    public static function resolveFeaturedReferenceTime($request)
    {
        $time = $request->has('featured_reference_time')
            ? (int) $request->input('featured_reference_time')
            : now()->timestamp;

        // Stored in the query bag (not merge(), which targets the JSON body for requests sent
        // with Content-Type: application/json): cursor links are built from $request->query(),
        // so links.next must carry it whatever the request content type.
        $request->query->set('featured_reference_time', $time);

        return $time;
    }

    public function scopeApplyIndexFilters($query, $request, $context = 'admin', $referenceTime = null)
    {
        $isPublic = $context === 'public';
        // Trashed context: soft-deleted dependencies must stay matchable (query-enabling only).
        $isTrashed = $context === 'trashed';
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search, $isPublic, $isTrashed) {
                $q->whereContains('products.name', $search)
                    ->orWhereHas('supplier', function ($sup) use ($search, $isPublic, $isTrashed) {
                        if ($isPublic) {
                            $sup->public();
                        } elseif ($isTrashed) {
                            $sup->withTrashed();
                        }
                        $sup->where(function ($s2) use ($search) {
                            $s2->whereContains('name', $search)
                                ->orWhereContains('manager', $search);
                        });
                    })
                    ->orWhereHas('category', function ($cat) use ($search, $isPublic, $isTrashed) {
                        if ($isPublic) {
                            $cat->publiclyEligible();
                        } elseif ($isTrashed) {
                            $cat->withTrashed();
                        }
                        $cat->where(function ($c2) use ($search, $isPublic, $isTrashed) {
                            $c2->whereContains('name', $search)
                                ->orWhereHas('parent', function ($parent) use ($search, $isPublic, $isTrashed) {
                                    if ($isPublic) {
                                        $parent->publiclyEligible();
                                    } elseif ($isTrashed) {
                                        $parent->withTrashed();
                                    }
                                    $parent->whereContains('name', $search);
                                });
                        });
                    });
            });
        }

        $referenceTime ??= self::resolveFeaturedReferenceTime($request);

        if ($request->has('supplier_ids')) {
            $query->whereIn('supplier_id', $request->supplier_ids);
        }

        if ($request->has('category_ids')) {
            $categoryIds = $request->category_ids;
            $query->where(function ($q) use ($categoryIds, $isTrashed) {
                $q->whereIn('category_id', $categoryIds)
                    ->orWhereHas('category', function ($c) use ($categoryIds, $isTrashed) {
                        if ($isTrashed) {
                            $c->withTrashed();
                        }

                        $c->whereIn('parent_id', $categoryIds);
                    });
            });
        }

        if ($request->has('price_ranges')) {
            // A price filter never matches an unannounced price (NULL or 0).
            if (is_array($request->price_ranges) && $request->price_ranges !== []) {
                $query->withAnnouncedPrice();
            }

            $query->where(function ($q) use ($request) {
                foreach ($request->price_ranges as $range) {
                    $q->orWhere(function ($priceQuery) use ($range) {
                        if (isset($range['min'])) {
                            $priceQuery->where('price', '>=', $range['min']);
                        }
                        if (isset($range['max'])) {
                            $priceQuery->where('price', '<=', $range['max']);
                        }
                    });
                }
            });
        }

        if ($request->has('new')) {
            $isNew = filter_var($request->new, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isNew === true) {
                $query->isNew();
            } elseif ($isNew === false) {
                $query->notNew();
            }
        }

        if ($request->has('featured')) {
            $isFeatured = filter_var($request->featured, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($isFeatured === true) {
                $query->featured($referenceTime);
            } elseif ($isFeatured === false) {
                $timeObj = Carbon::createFromTimestamp($referenceTime);
                $query->where(function ($q) use ($timeObj) {
                    $q->whereNull('featured_from')
                        ->orWhereNull('featured_until')
                        ->orWhere('featured_from', '>', $timeObj)
                        ->orWhere('featured_until', '<', $timeObj)
                        ->orWhereNotNull('featured_cancelled_at');
                });
            }
        }

        if ($request->has('includes')) {
            $query->withResourceRelations(
                $request->includes,
                $context
            );
        }

        return $query;
    }

    /**
     * Public and Admin order: created_at DESC -> id DESC (Featured does not lead, also for
     * `new=1`). Trashed order: deleted_at DESC -> id DESC. In every context an active search term
     * puts search_relevance DESC first (searchRelevance()).
     *
     * `current_featured_sort` is selected in every context: ProductResource serializes
     * is_featured from it at the same reference time as the Featured filter.
     */
    public function scopeApplyIndexSort($query, $request, $referenceTime = null, string $context = 'admin')
    {
        [$relevanceSql, $relevanceBindings] = self::searchRelevance($request);

        $referenceTime = $referenceTime ?? self::resolveFeaturedReferenceTime($request);
        $timeObj = Carbon::createFromTimestamp($referenceTime);

        // Extract the base query to preserve existing conditions (e.g. publiclyEligible, category filter, etc)
        $baseQuery = clone $query->getQuery();

        // Wrap it in a subquery so the computed sort values are real columns for CursorPaginator
        $query->setQuery(
            $query->getQuery()->newQuery()
                ->fromSub(function ($q) use ($baseQuery, $timeObj, $relevanceSql, $relevanceBindings) {
                    $relevance = $relevanceSql === null ? '' : ", {$relevanceSql} as ".SearchRelevance::COLUMN;

                    $q->from('products')
                        ->mergeWheres($baseQuery->wheres ?: [], $baseQuery->bindings['where'] ?? [])
                        ->selectRaw('products.*, '.self::CURRENTLY_FEATURED_SQL.' as current_featured_sort, '.self::ALL_GOVERNORATES_SQL.' as '.self::ALL_GOVERNORATES_ATTRIBUTE.$relevance, [$timeObj, $timeObj, ...$relevanceBindings]);
                }, 'products')
        );

        if ($relevanceSql !== null) {
            $query->orderByDesc(SearchRelevance::COLUMN);
        }

        return $query->orderByDesc($context === 'trashed' ? 'deleted_at' : 'created_at')
            ->orderByDesc('id');
    }

    /**
     * Search relevance over a `products` row, or [null, []] without an active term (absent, null
     * or empty: the filter then matches every row and the default order applies).
     *
     * 7 exact name, 6 name prefix, 5 name contains, 4 assigned Category name, 3 Parent Category
     * name, 2 Supplier name, 1 the remaining searched field (Supplier manager). The lookups need
     * no eligibility or trashed conditions to agree with applyIndexFilters(): it only ranks rows
     * the filter already matched, and a matched Product's Supplier / Category / Parent are the
     * ones the filter checked (public: eligible; admin: active; trashed: any).
     *
     * @return array{0: string|null, 1: array<int, string>}
     */
    private static function searchRelevance($request): array
    {
        $term = $request->input('search');

        if (! is_string($term) || $term === '') {
            return [null, []];
        }

        $contains = LikeSearch::containsPattern($term);

        return SearchRelevance::expression([
            ...SearchRelevance::nameConditions('products.name', $term),
            ['exists (select 1 from categories as relevance_categories where relevance_categories.id = products.category_id and '.LikeSearch::condition('relevance_categories.name').')', $contains],
            ['exists (select 1 from categories as relevance_categories inner join categories as relevance_parents on relevance_parents.id = relevance_categories.parent_id where relevance_categories.id = products.category_id and '.LikeSearch::condition('relevance_parents.name').')', $contains],
            ['exists (select 1 from suppliers as relevance_suppliers where relevance_suppliers.id = products.supplier_id and '.LikeSearch::condition('relevance_suppliers.name').')', $contains],
        ]);
    }

    /**
     * 1 when the Product is currently Featured at the bound reference time (bind it twice), else 0.
     */
    public const CURRENTLY_FEATURED_SQL = '(CASE WHEN products.featured_from <= ? AND products.featured_until >= ? AND products.featured_cancelled_at IS NULL THEN 1 ELSE 0 END)';

    /**
     * 1 when the Product's delivery areas cover EVERY existing Governorate (and at least one
     * exists), else 0. Not a column: ProductResource combines it with `delivery_available`.
     */
    public const ALL_GOVERNORATES_SQL = '(CASE WHEN EXISTS (SELECT 1 FROM governorates) AND NOT EXISTS (SELECT 1 FROM governorates AS all_gov WHERE NOT EXISTS (SELECT 1 FROM product_delivery_areas AS all_gov_areas WHERE all_gov_areas.product_id = products.id AND all_gov_areas.governorate_id = all_gov.id)) THEN 1 ELSE 0 END)';

    public const ALL_GOVERNORATES_ATTRIBUTE = 'delivers_to_all_governorates';

    /**
     * Add the ALL_GOVERNORATES_SQL flag to a Product query (keeps an existing select).
     */
    public function scopeWithAllGovernoratesFlag($query)
    {
        if ($query->getQuery()->columns === null) {
            $query->select('products.*');
        }

        return $query->selectRaw(self::ALL_GOVERNORATES_SQL.' as '.self::ALL_GOVERNORATES_ATTRIBUTE);
    }

    /**
     * Canonical Product listing order as plain ORDER BY expressions for queries that cannot be
     * wrapped, e.g. per-parent eager-load previews: latest created_at, id (every context;
     * Featured does not lead).
     */
    public function scopeOrderByCanonicalListing($query)
    {
        return $query->orderByDesc('products.created_at')
            ->orderByDesc('products.id');
    }

    /**
     * Canonical eager-load definitions for ProductResource relationships.
     *
     * Supplier and Category are prepared with their own context-aware counts
     * (Supplier::prepareResourceContext / Category::prepareResourceContext) so nested
     * Resources never fall back to missing counts. Used by both query eager loading
     * (scopeWithResourceRelations) and single-model loading (loadResourceRelations).
     *
     * @param  array<int, string>  $includes
     * @return array<int|string, mixed>
     */
    public static function resourceRelations(array $includes, string $context): array
    {
        QueryContext::ensureValid($context);

        $relations = [];

        foreach ($includes as $include) {
            if ($include === 'category') {
                $relations['category'] = function ($q) use ($context) {
                    if ($context === 'trashed') {
                        $q->withTrashed();
                    }

                    $q->prepareResourceContext(
                        $context,
                        ['parent']
                    );
                };

                continue;
            }

            if ($include === 'supplier') {
                $relations['supplier'] = function ($q) use ($context) {
                    if ($context === 'trashed') {
                        $q->withTrashed();
                    }

                    $q->prepareResourceContext($context);
                };

                continue;
            }

            if (in_array($include, [
                'images',
                'mainImage',
                'galleryImages',
                'deliveryAreas',
            ], true)) {
                $relations[] = $include;
            }
        }

        return $relations;
    }

    /**
     * Load ProductResource relationships on an already-retrieved Product.
     *
     * @param  array<int, string>  $includes
     */
    public function loadResourceRelations(array $includes, string $context): static
    {
        $relations = self::resourceRelations($includes, $context);

        if (! empty($relations)) {
            $this->load($relations);
        }

        // One query per Product (single-model responses only); kept out of the dirty set.
        $this->setAttribute(self::ALL_GOVERNORATES_ATTRIBUTE, (int) $this->getConnection()->table($this->getTable())
            ->where('products.id', $this->getKey())
            ->selectRaw(self::ALL_GOVERNORATES_SQL.' as flag')
            ->value('flag'));
        $this->syncOriginalAttribute(self::ALL_GOVERNORATES_ATTRIBUTE);

        return $this;
    }

    public function scopeWithResourceRelations(
        $query,
        array $includes,
        string $context
    ) {
        $relations = self::resourceRelations($includes, $context);

        if (! empty($relations)) {
            $query->with($relations);
        }

        // Collections are re-selected by applyIndexSort, which adds the same flag itself.
        $query->withAllGovernoratesFlag();

        return $query;
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class);
    }

    public function mainImage()
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    public function galleryImages()
    {
        return $this->hasMany(ProductImage::class)->where('is_primary', false);
    }

    public function deliveryAreas()
    {
        return $this->belongsToMany(Governorate::class, 'product_delivery_areas');
    }

    public function scopePrepareResourceContext($query, $context = 'public', $includes = [])
    {
        if ($context === 'public') {
            $query->publiclyEligible();
        } elseif ($context === 'trashed') {
            $query->withTrashed();
        }

        $includesToLoad = [];
        foreach ($includes as $include) {
            if ($include === 'category') {
                $includesToLoad['category'] = function ($q) use ($context) {
                    $q->prepareResourceContext($context);
                };
            } elseif ($include === 'category.parent') {
                $includesToLoad['category.parent'] = function ($q) use ($context) {
                    $q->prepareResourceContext($context);
                };
            } elseif ($include === 'supplier') {
                $includesToLoad['supplier'] = function ($q) use ($context) {
                    $q->prepareResourceContext($context);
                };
            } else {
                $includesToLoad[] = $include;
            }
        }

        if (! empty($includesToLoad)) {
            $query->with($includesToLoad);
        }

        return $query;
    }
}
