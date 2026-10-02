<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Byte-length bound for strings stored in utf8mb4 columns whose capacity is in BYTES
 * (e.g. MySQL/MariaDB TEXT = 65,535 bytes). Laravel's `max:` counts characters, and an
 * Arabic character is 2 bytes (emoji 4), so a character limit cannot match the schema.
 */
class MaxUtf8Bytes implements ValidationRule
{
    /** MySQL/MariaDB TEXT capacity (products.description). */
    public const TEXT_COLUMN = 65535;

    public function __construct(private readonly int $maxBytes) {}

    public static function forTextColumn(): self
    {
        return new self(self::TEXT_COLUMN);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strlen($value) > $this->maxBytes) {
            $fail('يتجاوز :attribute الحد الأقصى المسموح به للحجم ('.$this->maxBytes.' بايت، أي ما يقارب '.intdiv($this->maxBytes, 2).' حرفًا عربيًا).');
        }
    }
}
