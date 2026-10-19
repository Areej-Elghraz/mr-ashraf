<?php

namespace App\Support\Catalog\Html;

/** The assembled catalog document (one string) plus non-blocking warnings and simple stats. */
final readonly class CatalogHtml
{
    /**
     * @param  list<array{context: string, path: string, reason: string}>  $warnings
     */
    public function __construct(
        public string $html,
        public int $pageCount,
        public int $imageCount,
        public array $warnings,
    ) {}

    public function bytes(): int
    {
        return strlen($this->html);
    }
}
