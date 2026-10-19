<?php

namespace App\Support\Catalog\Plan;

/**
 * The six catalog page types, one per approved template (catalog-templates/html/*.html).
 */
enum PageType: string
{
    case Cover = 'cover';
    case TableOfContents = 'toc';
    case CategoryCover = 'category_cover';
    case ProductGrid = 'products';
    case FeaturedProduct = 'featured';
    case Closing = 'closing';
}
