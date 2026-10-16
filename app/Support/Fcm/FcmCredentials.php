<?php

namespace App\Support\Fcm;

/**
 * Where the service-account JSON file may live: an existing, readable regular file OUTSIDE
 * the application directory (base_path(), which contains public/) and outside the public
 * directory (checked separately: it can be configured elsewhere, e.g. a public_html).
 *
 * Paths are compared canonically: realpath() resolves `..`, `.` and symlinks; separators
 * are normalized to `/`; on Windows the comparison is case-insensitive. The file content is
 * never read here and the path is never returned or logged — only a reason code.
 */
final class FcmCredentials
{
    public const UNREADABLE = 'credentials_unreadable';

    public const INSIDE_PROJECT = 'credentials_inside_project';

    /**
     * Null when the path is acceptable, otherwise a reason code (fail closed).
     */
    public static function problem(?string $path): ?string
    {
        if ($path === null || trim($path) === '' || str_contains($path, "\0")) {
            return self::UNREADABLE;
        }

        $real = realpath($path);

        if ($real === false || ! is_file($real) || ! is_readable($real)) {
            return self::UNREADABLE;
        }

        foreach ([base_path(), public_path()] as $protected) {
            $root = realpath($protected);

            if ($root !== false && self::isWithin($real, $root)) {
                return self::INSIDE_PROJECT;
            }
        }

        return null;
    }

    private static function isWithin(string $path, string $directory): bool
    {
        $normalize = static function (string $value): string {
            $value = rtrim(str_replace('\\', '/', $value), '/');

            return PHP_OS_FAMILY === 'Windows' ? mb_strtolower($value) : $value;
        };

        $path = $normalize($path);
        $directory = $normalize($directory);

        return $path === $directory || str_starts_with($path, $directory.'/');
    }
}
