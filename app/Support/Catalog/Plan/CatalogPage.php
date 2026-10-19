<?php

namespace App\Support\Catalog\Plan;

/**
 * One planned catalog page. Every implementation is an immutable DTO with a public `number`
 * (1-based position in the document, for the footer page numbers).
 */
interface CatalogPage
{
    public function type(): PageType;
}
