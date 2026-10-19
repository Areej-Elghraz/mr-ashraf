<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Phone / WhatsApp number: ASCII digits 0-9 with one optional leading `+`, at most
 * config('mr_ashraf.content_limits.phone') characters (the `+` counts). No other character is
 * accepted and nothing is normalized, converted or truncated; leading zeros are kept. This checks
 * the format only — it does not prove that a number exists.
 *
 * On Update pass the stored value: an identical (unchanged) legacy value passes even when it does
 * not meet the rule, like MaxLengthUnlessUnchanged; any new or changed value must comply.
 */
class PhoneNumber implements ValidationRule
{
    public const PATTERN = '/^\+?[0-9]+$/D';

    public function __construct(private readonly ?string $storedValue = null) {}

    public static function maxLength(): int
    {
        return (int) config('mr_ashraf.content_limits.phone');
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1 && strlen($value) <= self::maxLength();
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Non-strings are reported by the `string` rule.
        if (! is_string($value) || ($this->storedValue !== null && $value === $this->storedValue)) {
            return;
        }

        if (preg_match(self::PATTERN, $value) !== 1) {
            $fail('يجب أن يتكون :attribute من أرقام إنجليزية (0-9) فقط، مع علامة + اختيارية في البداية، بدون مسافات أو رموز.');

            return;
        }

        if (strlen($value) > self::maxLength()) {
            $fail('validation.max.string')->translate(['max' => self::maxLength()]);
        }
    }
}
