<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The two canonical limit policies (config/mr_ashraf.php):
 *
 * A. collection_limit            — top-level collection endpoints (`limit`)
 * B. relationship_preview_limit  — embedded to-many previews (`<relation>_limit`, per parent)
 *
 * Values above the maximum are rejected by validation (422), never clamped.
 */
final class LimitPolicy
{
    /**
     * @return array<int, string>
     */
    public static function collectionLimitRules(): array
    {
        return ['nullable', 'integer', 'min:1', 'max:'.config('mr_ashraf.collection_limit.max')];
    }

    /**
     * @return array<int, string>
     */
    public static function previewLimitRules(): array
    {
        return ['nullable', 'integer', 'min:1', 'max:'.config('mr_ashraf.relationship_preview_limit.max')];
    }

    /**
     * Index `search`: a string of at most index_filters.search_max_length characters.
     *
     * @return array<int, string>
     */
    public static function searchRules(): array
    {
        return ['nullable', 'string', 'max:'.config('mr_ashraf.index_filters.search_max_length')];
    }

    /**
     * Index filter arrays (`supplier_ids`, `category_ids`, `price_ranges`): at most
     * index_filters.array_max_items items.
     *
     * @return array<int, string>
     */
    public static function filterArrayRules(): array
    {
        return ['nullable', 'array', 'max:'.config('mr_ashraf.index_filters.array_max_items')];
    }

    public static function collectionLimit(Request $request): int
    {
        return (int) ($request->input('limit') ?? config('mr_ashraf.collection_limit.default'));
    }

    public static function defaultPreviewLimit(): int
    {
        return (int) config('mr_ashraf.relationship_preview_limit.default');
    }

    /**
     * Preview limits for the given relations, read from `<relation>_limit` parameters.
     *
     * @param  array<int, string>  $relations
     * @return array<string, int>
     */
    public static function previewLimits(Request $request, array $relations): array
    {
        $limits = [];

        foreach ($relations as $relation) {
            $limits[$relation] = self::previewLimit($request, $relation);
        }

        return $limits;
    }

    /**
     * Preview limit for one relation from its `<relation>_limit` parameter.
     */
    public static function previewLimit(Request $request, string $relation): int
    {
        return (int) ($request->input("{$relation}_limit") ?? self::defaultPreviewLimit());
    }
}
