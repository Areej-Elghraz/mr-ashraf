<?php

namespace App\Support;

/**
 * Public search ranking as a plain integer column (`search_relevance`, higher = more relevant).
 *
 * Ranking only orders the rows the existing search filter already matched; it never changes
 * which rows match. Every condition is a LIKE with LikeSearch escaping and a bound pattern, so
 * it follows the same collation (case sensitivity) as the filter. The last tier is the ELSE
 * branch: a row reaching it matched the filter through the entity's remaining searched fields.
 *
 * The column is selected inside the query level that the cursor-paginated query wraps, so the
 * cursor reads and compares it like any other real column.
 */
class SearchRelevance
{
    public const COLUMN = 'search_relevance';

    /**
     * Exact, prefix and contains conditions on the primary display name, best first.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function nameConditions(string $column, string $term): array
    {
        $condition = LikeSearch::condition($column);

        return [
            [$condition, LikeSearch::exactPattern($term)],
            [$condition, LikeSearch::prefixPattern($term)],
            [$condition, LikeSearch::containsPattern($term)],
        ];
    }

    /**
     * CASE expression ranking the given conditions (best first) above the ELSE tier (1).
     *
     * @param  array<int, array{0: string, 1: string}>  $conditions  [SQL condition with one ?, binding]
     * @return array{0: string, 1: array<int, string>} [SQL, bindings]
     */
    public static function expression(array $conditions): array
    {
        $sql = '(CASE';
        $bindings = [];
        $rank = count($conditions) + 1;

        foreach ($conditions as [$condition, $binding]) {
            $sql .= " WHEN {$condition} THEN ".$rank--;
            $bindings[] = $binding;
        }

        return [$sql.' ELSE 1 END)', $bindings];
    }
}
