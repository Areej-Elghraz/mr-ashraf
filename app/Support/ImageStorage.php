<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Canonical image file storage on the `public` disk.
 *
 * - Stores the ORIGINAL uploaded bytes (no compression/resizing/re-encoding/conversion).
 * - Random hashed filename; extension derived from the validated MIME type.
 * - A failed write throws instead of silently persisting an invalid path.
 * - Deletions are meant to run after a successful DB commit (or to clean up a
 *   newly stored file after a failure) and never break the request.
 */
final class ImageStorage
{
    public const DISK = 'public';

    public const PRODUCT_IMAGES = 'product_images';

    public const CATEGORIES = 'categories';

    public const SUPPLIER_LOGOS = 'suppliers/logos';

    public const SUPPLIER_COVERS = 'suppliers/covers';

    public const SUPPLIER_CATALOG_COVERS = 'suppliers/catalog_covers';

    public const CATEGORY_CATALOG_COVERS = 'categories/catalog_covers';

    public const ABOUT = 'about';

    public const HEROES = 'heroes';

    /**
     * Every directory the application writes images to (used by files:clean-orphans).
     * `products` is a legacy directory from an earlier primary-replacement implementation.
     * CATEGORY_CATALOG_COVERS is not listed: the recursive `categories` scan covers it.
     *
     * @return array<int, string>
     */
    public static function directories(): array
    {
        return [
            self::PRODUCT_IMAGES,
            self::CATEGORIES,
            self::SUPPLIER_LOGOS,
            self::SUPPLIER_COVERS,
            self::SUPPLIER_CATALOG_COVERS,
            self::ABOUT,
            self::HEROES,
            'products',
        ];
    }

    /**
     * Every database column holding a public image path (files:clean-orphans). Read with the
     * query builder, so soft-deleted rows are always included.
     *
     * @return list<array{0: string, 1: string}> [table, column]
     */
    public static function referenceColumns(): array
    {
        return [
            ['categories', 'image'],
            ['categories', 'catalog_cover'],
            ['suppliers', 'logo'],
            ['suppliers', 'cover'],
            ['suppliers', 'catalog_cover'],
            ['product_images', 'path'],
            ['abouts', 'image'],
            ['heroes', 'image'],
        ];
    }

    public static function store(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, self::DISK);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('تعذر حفظ ملف الصورة.');
        }

        return $path;
    }

    /**
     * Best-effort physical deletion (after commit / failure cleanup); failures are logged.
     *
     * @param  string|array<int, string|null>|null  $paths
     */
    public static function delete(string|array|null $paths, string $context = 'image cleanup'): void
    {
        foreach ((array) $paths as $path) {
            if (! is_string($path) || $path === '') {
                continue;
            }

            try {
                Storage::disk(self::DISK)->delete($path);
            } catch (Throwable $e) {
                Log::error("Failed to delete image file during {$context}: {$path}", ['exception' => $e->getMessage()]);
            }
        }
    }

    /**
     * Delete files only after the OUTERMOST database transaction commits (immediately when
     * none is open). If any enclosing transaction rolls back, the callback is discarded and
     * no file is deleted. Registered once per call; delete() never throws, so the
     * post-commit callback cannot fail the request.
     *
     * @param  string|array<int, string|null>|null  $paths
     */
    public static function deleteAfterCommit(string|array|null $paths, string $context = 'image cleanup'): void
    {
        if (array_filter((array) $paths) === []) {
            return;
        }

        DB::afterCommit(fn () => self::delete($paths, $context));
    }
}
