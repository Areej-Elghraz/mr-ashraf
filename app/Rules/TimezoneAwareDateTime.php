<?php

namespace App\Rules;

use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An ISO 8601 date-time that carries its time zone explicitly: `Z` (UTC) or a numeric
 * offset (`+03:00` / `+0300`), e.g. `2026-10-16T07:00:00Z`, `2026-10-16T07:00:00.000Z` or
 * `2026-10-16T10:00:00+03:00`. Seconds and fractional seconds (1–6 digits) are optional.
 *
 * Time-zone-naive values (`2026-10-16 10:00:00`, `2026-10-16T10:00:00`) and date-only
 * values are rejected: their instant is ambiguous. Accepted values are then normalized to
 * UTC by the model (Product::normalizeDateTimeInput). Null/absent are left to `nullable`.
 */
class TimezoneAwareDateTime implements ValidationRule
{
    private const PATTERN = '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,6})?)?(Z|[+-](\d{2}):?(\d{2}))$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value, $m) !== 1 || ! $this->isRealInstant($value, $m)) {
            $fail('يجب أن يكون :attribute تاريخًا ووقتًا بصيغة ISO 8601 مع المنطقة الزمنية، مثل 2026-10-16T07:00:00Z أو 2026-10-16T10:00:00+03:00.');
        }
    }

    /**
     * Rejects impossible calendar values (2026-02-30, 25:00, offset +24:00) that PHP would
     * otherwise silently roll over.
     *
     * @param  array<int, string>  $m
     */
    private function isRealInstant(string $value, array $m): bool
    {
        [, $year, $month, $day, $hour, $minute] = $m;
        $second = $m[6] !== '' ? (int) $m[6] : 0;

        if (! checkdate((int) $month, (int) $day, (int) $year) || (int) $hour > 23 || (int) $minute > 59 || $second > 59) {
            return false;
        }

        if ($m[7] !== 'Z' && ((int) $m[8] > 23 || (int) $m[9] > 59)) {
            return false;
        }

        try {
            new DateTimeImmutable($value);
        } catch (\Exception) {
            return false;
        }

        return true;
    }
}
