<?php

namespace App\Support\Catalog\Images;

/**
 * Where an image is shown in the catalog, with the slot size (CSS px at 1x, measured from the
 * committed templates) and fit. `cover` derivatives are cut to the slot's exact aspect ratio so
 * the renderer never crops them (Chromium then embeds the image unchanged); `contain` keeps the whole
 * image (no role uses it at present: the logo fills the square inner area of its container). Gallery
 * slot widths depend on the number of gallery images.
 */
enum ImageRole: string
{
    case Cover = 'cover';                 // supplier / category catalog cover, full-bleed background
    case TocThumb = 'toc_thumb';          // category.image in the table of contents
    case GridCard = 'grid_card';          // product image 1 in a grid card
    case FeaturedHero = 'featured_hero';  // Featured image 1
    case GalleryWide = 'gallery_wide';    // 1 or 2 gallery images (max-width 300px)
    case GalleryThird = 'gallery_third';  // 3 gallery images
    case GalleryQuarter = 'gallery_quarter'; // 4 gallery images
    case SupplierLogo = 'supplier_logo';  // closing card logo: 40x40 inner area of the 56px container (8px padding)

    /** @return array{0: float, 1: float} */
    public function box(): array
    {
        return match ($this) {
            self::Cover => [794.0, 1123.0],
            self::TocThumb => [80.0, 80.0],
            self::GridCard => [323.0, 240.0],
            self::FeaturedHero => [405.76, 460.0],
            self::GalleryWide => [300.0, 195.0],
            self::GalleryThird => [634 / 3, 195.0],
            self::GalleryQuarter => [154.5, 195.0],
            self::SupplierLogo => [40.0, 40.0],
        };
    }

    public function contains(): bool
    {
        return false;
    }

    /** A logo is always PNG (lossless edges, transparency kept); photos are flattened to JPEG. */
    public function keepsAlpha(): bool
    {
        return $this === self::SupplierLogo;
    }

    public static function gallery(int $count): self
    {
        return match (true) {
            $count >= 4 => self::GalleryQuarter,
            $count === 3 => self::GalleryThird,
            default => self::GalleryWide,
        };
    }
}
