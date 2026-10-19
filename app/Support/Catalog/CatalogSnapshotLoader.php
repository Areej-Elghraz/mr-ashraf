<?php

namespace App\Support\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Support\Catalog\Images\SourceIdentity;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loads one Supplier's catalog data as an immutable CatalogSnapshot at evaluation time T.
 *
 * Consistency: all database reads (Supplier + contacts, publicly eligible Products with their
 * Parent mapping, Parent Categories, image rows — a fixed number of queries, no N+1) run in ONE
 * short read-only transaction. On MySQL / MariaDB it is explicitly REPEATABLE READ, READ ONLY
 * when no transaction is open yet, so every read sees the same InnoDB snapshot (taken at the
 * first read) whatever the server default is; on SQLite a read transaction sees one database
 * state; on PostgreSQL the transaction is set to REPEATABLE READ, READ ONLY. When called inside
 * an already open transaction its isolation cannot be changed and that transaction's guarantees
 * apply. Featured state and membership years are evaluated in PHP from the loaded rows at T.
 *
 * Not covered by the transaction: file identities (size, mtime, ctime, inode — one stat() per
 * file, SourceIdentity) are read from the public disk AFTER the commit — no transaction is held
 * during file access. A stored path is resolved only when CatalogImagePath allows it (otherwise
 * the ImageRef is marked invalid and the disk is never touched). Stored images get random names
 * and are never overwritten (ImageStorage), so a path's identity only changes through outside
 * tampering; a file deleted in between shows as missing (readiness then fails safely). Changes
 * committed after the snapshot point are simply not part of it — callers must re-load and compare
 * the content key (CatalogContentFingerprint) before publishing or delivering a PDF.
 *
 * validUntil: the earliest time after T at which the rendered catalog changes WITHOUT a database
 * write (a Featured start / end, a membership anniversary, the Cairo calendar year). It is an upper
 * bound only — never proof that nothing changed before it.
 */
class CatalogSnapshotLoader
{
    public function load(int $supplierId, ?CarbonInterface $at = null): ?CatalogSnapshot
    {
        // Whole seconds, like featured_reference_time and the datetime columns: the catalog and the
        // Featured listings agree at every boundary.
        $at = CarbonImmutable::instance($at ?? now())->startOfSecond();
        $rows = $this->readConsistently(fn () => $this->readRows($supplierId));

        if ($rows === null) {
            return null;
        }

        return $this->materialize($rows, $at);
    }

    private function readConsistently(Closure $read): mixed
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        // Applies to the next transaction only; illegal (and skipped) inside an open one.
        if (in_array($driver, ['mysql', 'mariadb'], true) && $connection->transactionLevel() === 0) {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        }

        return $connection->transaction(function () use ($connection, $driver, $read) {
            if ($driver === 'pgsql' && $connection->transactionLevel() === 1) {
                $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }

            return $read();
        });
    }

    /**
     * @return array{supplier: Supplier, products: Collection<int, Product>, categories: Collection<int, Category>, images: Collection<int, Collection<int, ProductImage>>}|null
     */
    private function readRows(int $supplierId): ?array
    {
        // Supplier::$with eager loads the contacts (one query).
        $supplier = Supplier::public()->whereKey($supplierId)
            ->first(['id', 'name', 'manager', 'description', 'is_verified', 'logo', 'catalog_cover', 'created_at']);

        if (! $supplier) {
            return null;
        }

        $products = Product::query()
            ->publiclyEligible()
            ->where('products.supplier_id', $supplier->id)
            ->join('categories as catalog_categories', 'catalog_categories.id', '=', 'products.category_id')
            ->select([
                'products.id', 'products.category_id', 'products.name', 'products.price',
                'products.featured_from', 'products.featured_until', 'products.featured_cancelled_at',
                ...array_map(fn ($field) => "products.{$field}", SpecSlot::FIELDS),
                ...array_map(fn ($field) => "products.{$field}_visible", SpecSlot::FIELDS),
            ])
            ->selectRaw('COALESCE(catalog_categories.parent_id, catalog_categories.id) as catalog_parent_id')
            ->orderByDesc('products.created_at')
            ->orderByDesc('products.id')
            ->get();

        $categories = $products->isEmpty() ? collect() : Category::query()
            ->whereIn('id', $products->pluck('catalog_parent_id')->unique()->values())
            ->get(['id', 'name', 'image', 'catalog_cover'])
            ->keyBy('id');

        $images = $products->isEmpty() ? collect() : ProductImage::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->orderBy('product_id')
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get(['id', 'product_id', 'path', 'is_primary'])
            ->groupBy('product_id');

        return compact('supplier', 'products', 'categories', 'images');
    }

    /**
     * @param  array{supplier: Supplier, products: Collection<int, Product>, categories: Collection<int, Category>, images: Collection<int, Collection<int, ProductImage>>}  $rows
     */
    private function materialize(array $rows, CarbonImmutable $at): CatalogSnapshot
    {
        $refs = [];
        $ref = function (?string $path) use (&$refs): ?ImageRef {
            if ($path === null || $path === '') {
                return null;
            }

            return $refs[$path] ??= $this->imageRef($path);
        };

        $supplier = $rows['supplier'];
        // The suppliers table has no joined_at column any more: membership counts from created_at
        // (as SupplierResource's `joined_at ?? created_at` resolves today). Completed years between
        // the two exact instants, explicitly in UTC (the same count as the API's membership_years).
        $since = $supplier->created_at ? CarbonImmutable::instance($supplier->created_at)->utc() : null;
        $membershipYears = $since ? self::membershipYears($since, $at) : 0;
        $supplierData = new SupplierData(
            id: $supplier->id,
            name: $supplier->name,
            manager: $supplier->manager,
            description: $supplier->description,
            isVerified: (bool) $supplier->is_verified,
            phone: $supplier->contacts->firstWhere('type', 'phone')?->value,
            whatsapp: $supplier->contacts->firstWhere('type', 'whatsapp')?->value,
            membershipYears: $membershipYears,
            logo: $ref($supplier->logo),
            catalogCover: $ref($supplier->catalog_cover),
        );

        $maxFeaturedImages = (int) config('mr_ashraf.catalog.featured_max_images');
        $byParent = [];
        $changes = [self::nextCalendarYear($at)];
        if ($since) {
            $changes[] = self::nextAnniversary($since, $membershipYears, $at);
        }
        foreach ($rows['products'] as $product) {
            $isFeatured = $product->isFeaturedAt($at);
            $changes[] = self::nextFeaturedChange($product, $at);

            // Image 1 (primary first) is mandatory and kept even when its file is missing, so
            // readiness reports it. A Featured gallery takes the next images whose files exist, in
            // the same order, up to featured_max_images in total; missing ones are skipped (and
            // reported as non-blocking warnings), later ones fill their place. Images past a full
            // gallery are not inspected.
            $images = [];
            $skipped = [];
            foreach ($rows['images'][$product->id] ?? [] as $image) {
                if ($images === []) {
                    $images[] = $ref($image->path);
                    if (! $isFeatured) {
                        break;
                    }

                    continue;
                }
                if (count($images) >= $maxFeaturedImages) {
                    break;
                }

                $candidate = $ref($image->path);
                if ($candidate?->exists) {
                    $images[] = $candidate;
                } else {
                    $skipped[] = $image->path;
                }
            }
            $images = array_values(array_filter($images));

            $byParent[(int) $product->catalog_parent_id][] = new ProductData(
                id: $product->id,
                categoryId: (int) $product->category_id,
                name: $product->name,
                price: (string) $product->price,
                isFeatured: $isFeatured,
                images: $images,
                skippedGalleryImages: $skipped,
                specSlots: array_map(
                    fn (string $field) => new SpecSlot($field, $product->{$field} !== null && $product->{"{$field}_visible"} ? (string) $product->{$field} : null),
                    SpecSlot::FIELDS,
                ),
            );
        }

        $sections = [];
        foreach ($byParent as $parentId => $products) {
            $category = $rows['categories'][$parentId];
            $sections[] = new CategorySection(
                categoryId: $parentId,
                name: $category->name,
                image: $ref($category->image),
                catalogCover: $ref($category->catalog_cover),
                products: $products,
            );
        }

        // Eligible product count DESC, then Parent Category id ASC (deterministic).
        usort($sections, fn (CategorySection $a, CategorySection $b) => [$b->productsCount(), $a->categoryId] <=> [$a->productsCount(), $b->categoryId]);

        return new CatalogSnapshot($at, $supplierData, $sections, min(array_filter($changes)));
    }

    private function imageRef(string $path): ImageRef
    {
        if (! CatalogImagePath::isAllowed($path)) {
            return new ImageRef($path, false, null, null, pathIsValid: false);
        }

        try {
            $real = CatalogImagePath::resolve($path);
        } catch (UnsafeImagePathException) {
            return new ImageRef($path, false, null, null, pathIsValid: false); // e.g. a symlink out of the disk
        }
        $identity = $real === null ? null : SourceIdentity::of($real);

        return $identity === null ? new ImageRef($path, false, null, null) : ImageRef::of($path, $identity);
    }

    /** Completed years from $since to $at between exact instants (UTC), never negative. */
    public static function membershipYears(CarbonImmutable $since, CarbonImmutable $at): int
    {
        return max(0, (int) $since->utc()->diffInYears($at->utc()));
    }

    /**
     * The first second after $at at which membershipYears() exceeds $years, searched with that same
     * function so it can never disagree with the displayed count (e.g. for a 29 February start).
     */
    private static function nextAnniversary(CarbonImmutable $since, int $years, CarbonImmutable $at): CarbonImmutable
    {
        $exceeds = fn (int $t) => self::membershipYears($since, CarbonImmutable::createFromTimestampUTC($t)) > $years;
        $guess = $since->addYearsNoOverflow($years + 1)->getTimestamp();
        $low = max($at->getTimestamp(), $guess - 3 * 86400); // not exceeded at $at
        $high = $guess + 3 * 86400;
        while ($exceeds($low) && $low > $at->getTimestamp()) {
            $low = max($at->getTimestamp(), $low - 86400);
        }
        while (! $exceeds($high)) {
            $high += 86400;
        }
        while ($high - $low > 1) { // not exceeded at $low, exceeded at $high
            $mid = intdiv($low + $high, 2);
            if ($exceeds($mid)) {
                $high = $mid;
            } else {
                $low = $mid;
            }
        }

        return CarbonImmutable::createFromTimestampUTC($high);
    }

    /** 1 January 00:00:00 of the next year in the catalog timezone (the cover year changes). */
    private static function nextCalendarYear(CarbonImmutable $at): CarbonImmutable
    {
        return $at->setTimezone((string) config('mr_ashraf.catalog.timezone'))->startOfYear()->addYear()->utc();
    }

    /**
     * When this product's Featured state at $at changes without a database write: its start while
     * still ahead, or the second after its end (featured_until is inclusive). Cancelled and inverted
     * schedules never change by themselves.
     */
    private static function nextFeaturedChange(Product $product, CarbonImmutable $at): ?CarbonImmutable
    {
        if ($product->featured_from === null || $product->featured_until === null || $product->featured_cancelled_at !== null) {
            return null;
        }
        $from = CarbonImmutable::instance($product->featured_from)->startOfSecond();
        $until = CarbonImmutable::instance($product->featured_until)->startOfSecond();
        if ($from->gt($until)) {
            return null;
        }
        if ($from->gt($at)) {
            return $from;
        }

        return $until->gte($at) ? $until->addSecond() : null;
    }
}
