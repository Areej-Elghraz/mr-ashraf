<?php

namespace App\Support;

use Illuminate\Validation\Validator;

/**
 * Product delivery period (`delivery_from_days` / `delivery_to_days`).
 *
 * Stored: NULL / NULL = unspecified; otherwise two integers with from <= to.
 * API: an available Product returns `{from_days, to_days}`; an unspecified range is
 * `{0, 0}`, which clients display as "غير محدد". An explicit 0..0 therefore means
 * unspecified too. Legacy rows are never rewritten: a stored 0..0, or an incomplete or
 * inverted range written before this rule, is served as 0..0.
 */
final class DeliveryPeriod
{
    public const FROM = 'delivery_from_days';

    public const TO = 'delivery_to_days';

    /**
     * @return array{from_days: int, to_days: int}
     */
    public static function forResponse(mixed $from, mixed $to): array
    {
        return self::isUnspecified($from, $to)
            ? ['from_days' => 0, 'to_days' => 0]
            : ['from_days' => (int) $from, 'to_days' => (int) $to];
    }

    /**
     * True for anything that is not a usable range: NULL / NULL, explicit 0..0, and the
     * incomplete or inverted legacy ranges.
     */
    public static function isUnspecified(mixed $from, mixed $to): bool
    {
        if ($from === null || $to === null || (int) $from > (int) $to) {
            return true;
        }

        return (int) $from === 0 && (int) $to === 0;
    }

    /**
     * Validates the EFFECTIVE range (request values merged with the stored ones): both or
     * neither, and from <= to. Field-level errors (integer, min, max) take precedence.
     */
    public static function validate(Validator $validator, mixed $from, mixed $to): void
    {
        if ($validator->errors()->hasAny([self::FROM, self::TO])) {
            return;
        }

        if (($from === null) !== ($to === null)) {
            $validator->errors()->add(
                $from === null ? self::FROM : self::TO,
                'يجب تحديد أقل مدة وأقصى مدة للتوصيل معاً، أو تركهما فارغتين (غير محدد).'
            );

            return;
        }

        if ($from !== null && (int) $from > (int) $to) {
            $validator->errors()->add(self::TO, __('validation.gte.numeric', [
                'attribute' => __('validation.attributes.'.self::TO),
                'value' => (int) $from,
            ]));
        }
    }
}
