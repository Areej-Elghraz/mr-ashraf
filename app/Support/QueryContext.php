<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Canonical query/resource contexts shared by Product, Supplier and Category.
 */
final class QueryContext
{
    public const PUBLIC = 'public';

    public const ADMIN = 'admin';

    public const TRASHED = 'trashed';

    public const ALL = [self::PUBLIC, self::ADMIN, self::TRASHED];

    /**
     * Reject unknown context values (e.g. booleans coerced to strings) instead of
     * letting them silently fall into Admin behavior.
     */
    public static function ensureValid(string $context): void
    {
        if (! in_array($context, self::ALL, true)) {
            throw new InvalidArgumentException("Invalid query context [{$context}].");
        }
    }
}
