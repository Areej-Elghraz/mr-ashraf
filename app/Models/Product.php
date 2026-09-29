<?php

namespace App\Models;

use App\Support\QueryContext;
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
    'width',
    'height',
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

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'delivery_available' => 'boolean',
            'delivery_from_days' => 'integer',
            'delivery_to_days' => 'integer',
            'width' => 'decimal:2',
            'height' => 'decimal:2',
            'pieces_count' => 'integer',
            'base_material_visible' => 'boolean',
            'color_visible' => 'boolean',
            'size_visible' => 'boolean',
            'style_pattern_visible' => 'boolean',
            'pieces_count_visible' => 'boolean',
            'manufacturing_origin_country_visible' => 'boolean',
            'featured_from' => 'datetime',
            'featured_until' => 'datetime',
            'featured_cancelled_at' => 'datetime',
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

    public function scopeSearch($query, $search)
    {
        if (empty($search)) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('products.name', 'like', "%{$search}%")
                ->orWhereHas('supplier', function ($sup) use ($search) {
                    $sup->where('name', 'like', "%{$search}%")
                        ->orWhere('manager', 'like', "%{$search}%");
                })
                ->orWhereHas('category', function ($cat) use ($search) {
                    $cat->where('name', 'like', "%{$search}%")
                        ->orWhereHas('parent', function ($parent) use ($search) {
                            $parent->where('name', 'like', "%{$search}%");
                        });
                });
        });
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

    public static function resolveFeaturedReferenceTime($request)
    {
        if ($request->has('featured_reference_time')) {
            return (int) $request->input('featured_reference_time');
        }
        $time = now()->timestamp;
        $request->merge(['featured_reference_time' => $time]);

        return $time;
    }

    // public function scopeApplyIndexFilters($query, $request, $isPublic = false, $referenceTime = null)
    // {
    public function scopeApplyIndexFilters($query, $request, $context = 'admin', $referenceTime = null)
    {
        $isPublic = $context === 'public';
        // Trashed context: soft-deleted dependencies must stay matchable (query-enabling only).
        $isTrashed = $context === 'trashed';
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search, $isPublic, $isTrashed) {
                $q->where('products.name', 'like', "%{$search}%")
                    ->orWhereHas('supplier', function ($sup) use ($search, $isPublic, $isTrashed) {
                        if ($isPublic) {
                            $sup->public();
                        } elseif ($isTrashed) {
                            $sup->withTrashed();
                        }
                        $sup->where(function ($s2) use ($search) {
                            $s2->where('name', 'like', "%{$search}%")
                                ->orWhere('manager', 'like', "%{$search}%");
                        });
                    })
                    ->orWhereHas('category', function ($cat) use ($search, $isPublic, $isTrashed) {
                        if ($isPublic) {
                            $cat->publiclyEligible();
                        } elseif ($isTrashed) {
                            $cat->withTrashed();
                        }
                        $cat->where(function ($c2) use ($search, $isPublic, $isTrashed) {
                            $c2->where('name', 'like', "%{$search}%")
                                ->orWhereHas('parent', function ($parent) use ($search, $isPublic, $isTrashed) {
                                    if ($isPublic) {
                                        $parent->publiclyEligible();
                                    } elseif ($isTrashed) {
                                        $parent->withTrashed();
                                    }
                                    $parent->where('name', 'like', "%{$search}%");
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

        // if ($request->has('featured')) {
        //     $isFeatured = filter_var($request->featured, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        //     if ($isFeatured !== null) {
        //         if ($isFeatured) {
        //             $query->featured($referenceTime);
        //         } else {
        //             $timeObj = Carbon::createFromTimestamp($referenceTime);
        //             $query->where(function ($q) use ($timeObj) {
        //                 $q->whereNull('featured_from')
        //                     ->orWhere('featured_from', '>', $timeObj)
        //                     ->orWhere('featured_until', '<', $timeObj)
        //                     ->orWhereNotNull('featured_cancelled_at');
        //             });
        //         }
        //     }
        // }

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
            // $query->with($request->includes);
            // $context = $isPublic ? 'public' : 'admin';

            $query->withResourceRelations(
                $request->includes,
                $context
            );
        }
        // else {
        //     $query->with(['category.parent', 'supplier']);
        // }

        return $query;
    }

    public function scopeApplyIndexSort($query, $request, $referenceTime = null)
    {
        $referenceTime = $referenceTime ?? self::resolveFeaturedReferenceTime($request);
        $timeObj = Carbon::createFromTimestamp($referenceTime);

        // Extract the base query to preserve existing conditions (e.g. publiclyEligible, category filter, etc)
        $baseQuery = clone $query->getQuery();

        // Wrap it in a subquery to make `current_featured_sort` a real column for CursorPaginator
        $query->setQuery(
            $query->getQuery()->newQuery()
                ->fromSub(function ($q) use ($baseQuery, $timeObj) {
                    $q->from('products')
                        ->mergeWheres($baseQuery->wheres ?: [], $baseQuery->bindings['where'] ?? [])
                        ->selectRaw('products.*, '.self::CURRENTLY_FEATURED_SQL.' as current_featured_sort', [$timeObj, $timeObj]);
                }, 'products')
        );

        return $query->orderByDesc('current_featured_sort')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * 1 when the Product is currently Featured at the bound reference time (bind it twice), else 0.
     */
    public const CURRENTLY_FEATURED_SQL = '(CASE WHEN products.featured_from <= ? AND products.featured_until >= ? AND products.featured_cancelled_at IS NULL THEN 1 ELSE 0 END)';

    /**
     * Canonical Product listing order as plain ORDER BY expressions (currently Featured,
     * latest created_at, id) for queries that cannot be wrapped, e.g. per-parent eager-load
     * previews. One consistent internal reference time is used; it is not exposed.
     */
    public function scopeOrderByCanonicalListing($query, Carbon $referenceTime)
    {
        return $query->orderByRaw(self::CURRENTLY_FEATURED_SQL.' desc', [$referenceTime, $referenceTime])
            ->orderByDesc('products.created_at')
            ->orderByDesc('products.id');
    }

    // public function scopeWithResourceRelations($query, array $includes, string $context = 'public')
    // {
    //     $relations = [];

    //     foreach ($includes as $include) {
    //         // if ($include === 'category') {
    //         //     $relations['category'] = function ($q) use ($context) {
    //         //         $q->prepareResourceContext(
    //         //             $context,
    //         //             ['parent']
    //         //         );
    //         //     };
    //         // }
    //         if ($include === 'category') {
    //             $relations['category'] = function ($q) use ($context) {
    //                 if ($context === 'trashed') {
    //                     $q->withTrashed();
    //                 }

    //                 $q->prepareResourceContext(
    //                     $context,
    //                     ['parent']
    //                 );
    //             };
    //         } elseif ($include === 'supplier') {
    //             $relations[] = 'supplier';
    //         } elseif (in_array($include, [
    //             'images',
    //             'mainImage',
    //             'galleryImages',
    //             'deliveryAreas',
    //         ], true)) {
    //             $relations[] = $include;
    //         }
    //     }

    //     if (! empty($relations)) {
    //         $query->with($relations);
    //     }

    //     return $query;
    // }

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
