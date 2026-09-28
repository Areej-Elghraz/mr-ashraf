<?php

namespace App\Traits;

use App\Support\LimitPolicy;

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
            return $query->cursorPaginate($limit)->appends($request->query());
        }

        return $query->limit($limit)->get();
    }
}
