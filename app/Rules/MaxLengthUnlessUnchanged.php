<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Character-length bound (like `max:` for strings) for Update requests that keeps legacy
 * data editable: a value identical to the currently stored one passes even when it exceeds
 * the limit (it predates the limit), so a full update payload that echoes unchanged fields
 * never fails on them. Any new or changed value must respect the limit. Stored values are
 * never truncated or rewritten.
 */
class MaxLengthUnlessUnchanged implements ValidationRule
{
    public function __construct(private readonly int $max, private readonly ?string $storedValue) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Non-strings are reported by the `string` rule.
        if (! is_string($value) || $value === $this->storedValue) {
            return;
        }

        if (mb_strlen($value) > $this->max) {
            $fail('validation.max.string')->translate(['max' => $this->max]);
        }
    }
}
