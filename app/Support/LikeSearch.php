<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

/**
 * Literal substring matching for user search input.
 *
 * `%` and `_` typed by the user are matched literally instead of acting as LIKE wildcards.
 * `!` is used as the ESCAPE character because `ESCAPE '!'` is valid as-is in both MariaDB/MySQL
 * and SQLite (a backslash needs different literal quoting per grammar, and SQLite has no
 * default LIKE escape character). Case sensitivity is unchanged: it still follows the
 * column collation, exactly like the previous `where(..., 'like', ...)`.
 */
class LikeSearch
{
    public const ESCAPE = '!';

    public static function containsPattern(?string $term): string
    {
        $escaped = str_replace(
            [self::ESCAPE, '%', '_'],
            [self::ESCAPE.self::ESCAPE, self::ESCAPE.'%', self::ESCAPE.'_'],
            (string) $term
        );

        return "%{$escaped}%";
    }

    /**
     * Registered as the query builder macros `whereContains` / `orWhereContains`.
     */
    public static function apply(Builder $query, string $column, ?string $term, string $boolean = 'and'): Builder
    {
        return $query->whereRaw(
            $query->getGrammar()->wrap($column).' like ? escape \''.self::ESCAPE.'\'',
            [self::containsPattern($term)],
            $boolean
        );
    }
}
