<?php

namespace App\Support\Auth;

use App\Models\User;

/**
 * The ONE account lookup by login identifier (email or phone): STRICT EXACT matching, no
 * normalization (after the global TrimStrings middleware, as documented in CLAUDE.md §5).
 *
 * Portable and index-friendly without database-specific SQL:
 *  1. `WHERE <field> = ?` returns every row the column collation considers equal. MariaDB's
 *     utf8mb4_unicode_ci also matches case variants, Arabic-Indic / full-width digits, etc.;
 *     SQLite compares bytes. An exactly equal value is equal under every collation, so the exact
 *     row (if any) is ALWAYS among these candidates. All candidates are fetched (never first()).
 *  2. Only a candidate whose stored value is byte-identical (===) to the input is returned.
 *
 * Uniqueness stays a database rule (unique index + Rule::unique, collation-based): on MariaDB it
 * is STRICTER than this matching (two spellings that collate equal cannot both be stored), so
 * normally at most one candidate exists.
 */
final class ExactIdentifier
{
    public static function field(string $identifier): string
    {
        return filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
    }

    public static function find(string $identifier): ?User
    {
        $field = self::field($identifier);

        return self::pick(User::query()->where($field, $identifier)->get(), $field, $identifier);
    }

    /**
     * The candidate whose stored identifier is byte-identical to the input (null: none).
     *
     * @param  iterable<User>  $candidates
     */
    public static function pick(iterable $candidates, string $field, string $identifier): ?User
    {
        foreach ($candidates as $candidate) {
            $stored = $candidate->getAttribute($field);

            if (is_string($stored) && $stored === $identifier) {
                return $candidate;
            }
        }

        return null;
    }
}
