<?php

namespace App\Support\Catalog\Plan;

/** P2 — Table of contents: up to CatalogPlanner::TOC_ROWS_PER_PAGE entries. */
final readonly class TocPage implements CatalogPage
{
    /**
     * @param  list<TocEntry>  $entries
     */
    public function __construct(
        public int $number,
        public array $entries,
    ) {}

    public function type(): PageType
    {
        return PageType::TableOfContents;
    }
}
