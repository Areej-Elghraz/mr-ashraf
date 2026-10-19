<?php

namespace App\Support\Catalog;

use App\Support\ImageStorage;
use Illuminate\Support\Facades\Storage;

/**
 * Safety rules for stored image paths before any filesystem access.
 *
 * - isSafe(): relative, only [A-Za-z0-9._-] segments separated by "/", no "." / ".." / empty
 *   segment, no leading "/", backslash, ":" (drive / URL scheme) or NUL.
 * - isAllowed(): isSafe() and inside one of the application's upload directories
 *   (ImageStorage::directories(), the list files:clean-orphans also uses — including the legacy
 *   `products/{id}/…` layout); subdirectories are allowed. The snapshot loader applies this rule.
 * - resolve(): enforces isAllowed() — every resolution (snapshot loader, CatalogImagePreparer and
 *   any future caller) applies the same upload-directory policy — then the real path on the
 *   public disk via realpath(), which must stay inside the real disk root (a symlink pointing
 *   outside is rejected); null when the file does not exist.
 *
 * realpath() does not remove every race: a path component could be swapped between the check
 * and a later read. Callers therefore use the resolved real path for every later access and
 * compare file identities before and after reading (CatalogImagePreparer), failing as stale
 * when anything changed. Raw source bytes are never embedded, only decoded derivatives.
 */
final class CatalogImagePath
{
    private const MAX_LENGTH = 1024;

    private const SEGMENT = '[A-Za-z0-9_-][A-Za-z0-9._-]*';

    public static function isSafe(string $path): bool
    {
        if ($path === '' || strlen($path) > self::MAX_LENGTH) {
            return false;
        }
        if (! preg_match('#^'.self::SEGMENT.'(/'.self::SEGMENT.')*$#D', $path)) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '.' || $segment === '..' || str_contains($segment, '..')) {
                return false;
            }
        }

        return true;
    }

    public static function isAllowed(string $path): bool
    {
        if (! self::isSafe($path)) {
            return false;
        }

        foreach (ImageStorage::directories() as $directory) {
            if (str_starts_with($path, $directory.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string|null the real absolute path, or null when the file does not exist
     *
     * @throws UnsafeImagePathException when the path is not allowed or resolves outside the disk
     */
    public static function resolve(string $path): ?string
    {
        if (! self::isAllowed($path)) {
            throw new UnsafeImagePathException($path);
        }

        $root = realpath(Storage::disk(ImageStorage::DISK)->path(''));
        if ($root === false) {
            return null;
        }

        $real = realpath($root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path));
        if ($real === false) {
            return null;
        }
        if (! str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            throw new UnsafeImagePathException($path);
        }

        return is_file($real) ? $real : null;
    }
}
