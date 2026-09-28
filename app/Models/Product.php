<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
    use HasFactory, SoftDeletes;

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
            'is_visible' => 'boolean',
        ];
    }

    public function scopePubliclyEligible($query)
    {
        return $query->where('products.is_visible', true)
            ->whereNull('products.deleted_at')
            ->whereHas('supplier', function ($q) {
                $q->where('suppliers.is_visible', true)->whereNull('suppliers.deleted_at');
            })
            ->whereHas('category', function ($q) {
                $q->where('categories.is_visible', true)->whereNull('categories.deleted_at')
                    ->where(function ($sub) {
                        $sub->whereNull('categories.parent_id')
                            ->orWhereHas('parent', function ($p) {
                                $p->where('categories.is_visible', true)->whereNull('categories.deleted_at');
                            });
                    });
            });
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
        $days = config('mr_ashraf.product_new_duration_days', 3);

        return $this->created_at ? $this->created_at->copy()->addDays($days)->isFuture() : false;
    }

    public function scopeIsNew($query)
    {
        $days = config('mr_ashraf.product_new_duration_days', 3);

        return $query->where('created_at', '>=', now()->subDays($days));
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
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search, $isPublic) {
                $q->where('products.name', 'like', "%{$search}%")
                    ->orWhereHas('supplier', function ($sup) use ($search, $isPublic) {
                        if ($isPublic) {
                            $sup->public();
                        }
                        $sup->where(function ($s2) use ($search) {
                            $s2->where('name', 'like', "%{$search}%")
                                ->orWhere('manager', 'like', "%{$search}%");
                        });
                    })
                    ->orWhereHas('category', function ($cat) use ($search, $isPublic) {
                        if ($isPublic) {
                            $cat->public();
                        }
                        $cat->where(function ($c2) use ($search, $isPublic) {
                            $c2->where('name', 'like', "%{$search}%")
                                ->orWhereHas('parent', function ($parent) use ($search, $isPublic) {
                                    if ($isPublic) {
                                        $parent->public();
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
            $query->where(function ($q) use ($categoryIds) {
                $q->whereIn('category_id', $categoryIds)
                    ->orWhereHas('category', function ($c) use ($categoryIds) {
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
                $days = config('mr_ashraf.product_new_duration_days', 3);
                $query->where('created_at', '<', now()->subDays($days));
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
                        ->selectRaw('products.*, (CASE WHEN products.featured_from <= ? AND products.featured_until >= ? AND products.featured_cancelled_at IS NULL THEN 1 ELSE 0 END) as current_featured_sort', [$timeObj, $timeObj]);
                }, 'products')
        );

        return $query->orderByDesc('current_featured_sort')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function scopePaginateOrLimit($query, $request)
    {
        $limit = $request->input('limit', 16);
        $paginate = $request->input('paginate', true);

        // Ensure paginate is treated as a boolean
        $paginate = filter_var($paginate, FILTER_VALIDATE_BOOLEAN);

        if ($paginate) {
            return $query->cursorPaginate($limit)->appends($request->query());
        }

        $limit = min((int) $limit, 50); // Hard cap for unpaginated

        return $query->limit($limit)->get();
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

    public function scopeWithResourceRelations(
        $query,
        array $includes,
        string $context = 'public'
    ) {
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

                    // لو عندك Supplier prepareResourceContext
                    // استخدميه هنا حسب الـcontext.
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
