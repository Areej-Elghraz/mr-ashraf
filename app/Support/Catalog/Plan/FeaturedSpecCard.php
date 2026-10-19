<?php

namespace App\Support\Catalog\Plan;

/**
 * One of the four Featured specification cards as displayed: label + text, the icon key
 * (leaf | ruler | drop | shield | star — the SVGs live in the templates) and whether the card
 * shows its approved fallback instead of a product value.
 */
final readonly class FeaturedSpecCard
{
    public function __construct(
        public int $slot,
        public string $field,
        public string $icon,
        public string $label,
        public string $text,
        public bool $isFallback,
    ) {}
}
