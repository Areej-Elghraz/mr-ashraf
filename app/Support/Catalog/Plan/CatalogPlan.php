<?php

namespace App\Support\Catalog\Plan;

use App\Support\Catalog\SupplierData;
use Carbon\CarbonImmutable;

/**
 * Immutable page plan of one catalog (CatalogPlanner). `supplier` feeds the shared header on every
 * page, the cover and the closing page; `pages` are in document order, numbered 1..n.
 */
final readonly class CatalogPlan
{
    /**
     * @param  list<CatalogPage>  $pages
     */
    public function __construct(
        public CarbonImmutable $evaluatedAt,
        public SupplierData $supplier,
        public array $pages,
    ) {}

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /**
     * @return list<CatalogPage>
     */
    public function pagesOfType(PageType $type): array
    {
        return array_values(array_filter($this->pages, fn (CatalogPage $page) => $page->type() === $type));
    }
}
