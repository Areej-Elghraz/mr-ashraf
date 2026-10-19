<?php

namespace App\Support\Catalog\Plan;

/** P6 — Closing / thank-you with the supplier card and contacts (from CatalogPlan::$supplier). */
final readonly class ClosingPage implements CatalogPage
{
    public function __construct(
        public int $number,
    ) {}

    public function type(): PageType
    {
        return PageType::Closing;
    }
}
