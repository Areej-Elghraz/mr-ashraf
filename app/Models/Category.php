<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['parent_id', 'name', 'image', 'is_visible'])]
class Category extends Model
{
    use HasFactory, SoftDeletes;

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

    public function scopePublic($query)
    {
        return $query->where('is_visible', true);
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

    public function scopeApplyIndexFilters($query, $request, $isPublic = true, $withTrashedRelations = false)
    {
        $includes = [];
        if ($request->has('includes') && is_array($request->includes)) {
            $includes = $request->includes;
        }

        if ($withTrashedRelations) {
            $context = 'trashed';
        } elseif ($isPublic) {
            $context = 'public';
        } else {
            $context = 'admin';
        }

        $query->prepareResourceContext($context, $includes);

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('parent', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('children', function ($cq) use ($search) {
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

    public function scopeApplyIndexSort($query, $isPublic = true)
    {
        if ($isPublic) {
            return $query->orderByDesc('products_count')->orderByDesc('id');
        }

        return $query;
    }

    public function scopePaginateOrLimit($query, $request, $defaultLimit = 16)
    {
        $limit = $request->input('limit', $defaultLimit);
        $paginate = filter_var($request->input('paginate', true), FILTER_VALIDATE_BOOLEAN);

        if ($paginate) {
            return $query->cursorPaginate($limit)->appends($request->query());
        }

        $limit = min((int) $limit, 50);

        return $query->limit($limit)->get();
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

    public function scopePrepareResourceContext($query, string $context = 'public', array $includes = [])
    {
        $isPublic = $context === 'public';
        $isTrashed = $context === 'trashed';

        /*
            |--------------------------------------------------------------------------
            | Relationships
            |--------------------------------------------------------------------------
        */
        $includesToLoad = [];

        foreach ($includes as $include) {
            if ($include === 'children') {
                $includesToLoad['children'] = function ($q) use ($context) {
                    if ($context === 'trashed') {
                        $q->onlyTrashed();
                    } elseif ($context === 'public') {
                        $q->public();
                    }

                    $q->prepareResourceContext($context);
                };
            } elseif ($include === 'parent') {
                $includesToLoad['parent'] = function ($q) use ($context) {
                    if ($context === 'trashed') {
                        $q->withTrashed();
                    } elseif ($context === 'public') {
                        $q->public();
                    }

                    $q->prepareResourceContext($context);
                };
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
                    $q->public();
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
            /*
            * Direct Products in Trash context.
            *
            * withTrashed() means both active and soft-deleted Products assigned
            * directly to the Category are counted.
            */
            $query->withCount([
                'products' => function ($q) {
                    $q->withTrashed();
                },

                'children' => function ($q) {
                    $q->onlyTrashed();
                },
            ]);

            /*
            * Products assigned to direct soft-deleted children.
            *
            * This intentionally avoids hasManyThrough because its intermediate
            * Category SoftDelete scope would exclude the deleted children.
            */
            $query->addSelect([
                'children_products_count' => Product::query()
                    ->withTrashed()
                    ->selectRaw('COUNT(*)')
                    ->whereIn('products.category_id', function ($subQuery) {
                        $subQuery
                            ->select('child_categories.id')
                            ->from('categories as child_categories')
                            ->whereColumn(
                                'child_categories.parent_id',
                                'categories.id'
                            )
                            ->whereNotNull(
                                'child_categories.deleted_at'
                            );
                    }),
            ]);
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
