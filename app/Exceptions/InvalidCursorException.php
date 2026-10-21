<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * A decodable `cursor` that does not belong to the collection's current ordering (legacy
 * ordering, other search/filter mode, missing or extra sort keys, non-scalar values).
 *
 * Rendered like any validation error (422, errors.cursor) plus the machine-readable
 * errors.code = INVALID_CURSOR, so the client can restart from the first page.
 */
class InvalidCursorException extends ValidationException
{
    public const CODE = 'INVALID_CURSOR';

    public static function make(): static
    {
        return static::withMessages([
            'cursor' => 'مؤشر الصفحة لم يعد صالحًا، ابدأ من الصفحة الأولى.',
        ]);
    }
}
