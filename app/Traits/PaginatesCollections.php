<?php

namespace App\Traits;

use App\Exceptions\InvalidCursorException;
use App\Support\LimitPolicy;
use Illuminate\Pagination\CursorPaginator;

/**
 * Canonical top-level collection pagination (Policy A).
 *
 * paginate (default) => cursor pagination with `limit` per page.
 * paginate=0         => one-shot query bounded by the same `limit`; no cursor metadata.
 */
trait PaginatesCollections
{
    public function scopePaginateOrLimit($query, $request)
    {
        $limit = LimitPolicy::collectionLimit($request);

        if (filter_var($request->input('paginate', true), FILTER_VALIDATE_BOOLEAN)) {
            self::ensureCursorMatchesOrdering($query);

            return $query->cursorPaginate($limit)->appends($request->query());
        }

        return $query->limit($limit)->get();
    }

    /**
     * A decodable cursor must carry exactly the query's ORDER BY columns (the parameters the
     * paginator itself encodes), each with a scalar value; otherwise it belongs to another
     * ordering (e.g. a cursor from before an ordering change, or with search toggled) and the
     * paginator would fail (missing key) or silently continue from a wrong position (extra
     * key). Rejected with InvalidCursorException (422, INVALID_CURSOR).
     *
     * Not detectable here: a cursor reused with other filter/search values but the same sort
     * columns. An undecodable cursor keeps the paginator default (first page).
     */
    private static function ensureCursorMatchesOrdering($query): void
    {
        // Same resolution as cursorPaginate() itself.
        $cursor = CursorPaginator::resolveCurrentCursor();

        if ($cursor === null) {
            return;
        }

        $base = $query->getQuery();
        $orders = collect($base->unionOrders ?: ($base->orders ?? []))
            ->filter(fn ($order) => isset($order['direction']))
            ->pluck('column');

        if ($orders->isEmpty()) {
            // cursorPaginate() then orders by the qualified primary key.
            $orders = collect([$query->getModel()->getQualifiedKeyName()]);
        }

        if ($orders->contains(fn ($column) => ! is_string($column))) {
            return;
        }

        $parameters = $cursor->toArray();
        unset($parameters['_pointsToNextItems']);

        $expected = $orders->unique()->sort()->values()->all();
        $actual = collect(array_keys($parameters))->sort()->values()->all();

        if ($actual !== $expected) {
            throw InvalidCursorException::make();
        }

        foreach ($parameters as $value) {
            if (! is_scalar($value)) {
                throw InvalidCursorException::make();
            }
        }
    }
}
