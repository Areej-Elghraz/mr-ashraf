<?php

namespace App\Support;

/**
 * The optional Product "from" price (products.price, nullable DECIMAL(10,2)).
 *
 * A price is ANNOUNCED only when it is greater than zero. NULL (no price entered) and 0 (the
 * value used for "no price" before the column became nullable) are both "not announced": the API
 * omits the `price` key on PUBLIC responses (Admin responses always return the stored value: null,
 * 0 or the price), the catalog hides the price line, and `price_ranges` never matches them.
 * Stored values are never rewritten (a stored 0 stays 0) and 0 stays a valid input.
 */
final class ProductPrice
{
    public const COLUMN = 'products.price';

    public static function isAnnounced(mixed $price): bool
    {
        return is_numeric($price) && (float) $price > 0;
    }
}
