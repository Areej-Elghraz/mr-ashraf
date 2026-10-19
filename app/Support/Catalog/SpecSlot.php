<?php

namespace App\Support\Catalog;

/**
 * One of the four Featured specification cards, in their fixed order. `value` is the publicly
 * shown value (non-null and visible, the ProductResource rule) or null when the card shows its
 * own approved fallback (labels, icons and fallback texts belong to the templates).
 */
final readonly class SpecSlot
{
    /** Fixed card order: slot 1..4. */
    public const FIELDS = ['base_material', 'size', 'color', 'style_pattern'];

    public function __construct(
        public string $field,
        public ?string $value,
    ) {}

    public function usesFallback(): bool
    {
        return $this->value === null;
    }
}
