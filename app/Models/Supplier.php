<?php

namespace App\Models;

use App\Services\CategoryService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

#[Fillable(['manager', 'name', 'logo', 'cover', 'description', 'is_visible', 'is_verified'])]
class Supplier extends Model
{
    use HasFactory, SoftDeletes;

    protected $with = ['contacts'];

    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
            'is_verified' => 'boolean',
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

    // public function scopeApplyIndexFilters($query, $request, $isPublic = true)
    public function scopeApplyIndexFilters($query, $request, string $context = 'public')
    {
        $isPublic = $context === 'public';
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search, $isPublic) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('manager', 'like', "%{$search}%")
                    ->orWhereHas('products', function ($pq) use ($search, $isPublic) {
                        if ($isPublic) {
                            $pq->publiclyEligible();
                        }
                        $pq->whereHas('category', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%")
                                ->orWhereHas('parent', function ($pq2) use ($search) {
                                    $pq2->where('name', 'like', "%{$search}%");
                                });
                        });
                    });
            });
        }

        if ($request->has('category_ids') && is_array($request->category_ids)) {
            $categoryService = app(CategoryService::class);
            $expandedCategoryIds = $categoryService->getExpandedCategoryIds($request->category_ids);

            $query->whereHas('products', function ($q) use ($expandedCategoryIds, $isPublic) {
                if ($isPublic) {
                    $q->publiclyEligible();
                }
                $q->whereIn('category_id', $expandedCategoryIds);
            });
        }

        if ($request->has('includes') && is_array($request->includes)) {
            $includes = [];

            foreach ($request->includes as $include) {
                if ($include !== 'categories') {
                    $includes[] = $include;
                }
            }

            $query->prepareResourceContext(
                $context,
                $includes
            );
        } else {
            $query->prepareResourceContext($context);
        }

        return $query;
    }

    public function scopePrepareResourceContext($query, $context = 'public', $includes = [])
    {
        $isPublic = ($context === 'public');
        $isTrashed = ($context === 'trashed');

        if (! empty($includes)) {
            $query->with($includes);
        }

        $parentCountQuery = Category::selectRaw('COUNT(DISTINCT IFNULL(categories.parent_id, categories.id))')
            ->join('products', 'products.category_id', '=', 'categories.id')
            ->whereColumn('products.supplier_id', 'suppliers.id');

        if ($isTrashed) {
            // Trashed Supplier: Count products that were deleted by this supplier
            $parentCountQuery->where(function ($q) {
                $q->whereNull('products.deleted_at')
                    ->orWhereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('deletion_blocks')
                            ->whereColumn('deletion_blocks.target_id', 'products.id')
                            ->where('deletion_blocks.target_type', Product::class)
                            ->whereColumn('deletion_blocks.source_id', 'suppliers.id')
                            ->where('deletion_blocks.source_type', self::class);
                    });
            });
            // Categories themselves don't cascade delete from supplier, so they must be active or we don't count them?
            // Actually, just ignore category deleted_at for trashed supplier since they are independent.
        } else {
            $parentCountQuery->whereNull('products.deleted_at')
                ->whereNull('categories.deleted_at');
        }

        if ($isPublic) {
            $parentCountQuery->where('products.is_visible', true)
                ->where('categories.is_visible', true);
        }

        // 1. MUST select before withCount to preserve column overwriting
        $query->select('suppliers.*')->selectSub($parentCountQuery, 'parent_categories_count');

        // 2. Then apply withCount
        if ($isPublic) {
            $query->withCount(['products' => function ($q) {
                $q->publiclyEligible();
            }]);
        } elseif ($isTrashed) {
            $query->withCount(['products' => function ($q) {
                // Count active products + products deleted by this supplier
                $q->withTrashed()->where(function ($query) {
                    $query->whereNull('products.deleted_at')
                        ->orWhereExists(function ($sub) {
                            $sub->select(DB::raw(1))
                                ->from('deletion_blocks')
                                ->whereColumn('deletion_blocks.target_id', 'products.id')
                                ->where('deletion_blocks.target_type', Product::class)
                                ->whereColumn('deletion_blocks.source_id', 'suppliers.id')
                                ->where('deletion_blocks.source_type', self::class);
                        });
                });
            }]);
        } else {
            $query->withCount('products');
        }

        return $query;
    }

    public function scopeApplyIndexSort($query, $isPublic = true)
    {
        if ($isPublic) {
            return $query->orderByDesc('is_verified')
                ->orderByDesc('created_at')
                ->orderByDesc('id');
        }

        // Trashed endpoints override the sorting (deleted_at), but regular admin uses this:
        return $query->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function scopePaginateOrLimit($query, $request, $defaultLimit = 16)
    {
        $limit = $request->input('limit', $defaultLimit);
        $paginate = filter_var($request->input('paginate', true), FILTER_VALIDATE_BOOLEAN);

        if ($paginate) {
            return $query->cursorPaginate($limit)->appends($request->query());
        }

        $limit = min((int) $limit, 50); // Hard cap for unpaginated

        return $query->limit($limit)->get();
    }
}
