<?php

namespace App\Support\Catalog;

/**
 * A publicly eligible Product as it appears in a catalog snapshot.
 *
 * `images`: ordered is_primary DESC, id ASC. Image 1 (grid card / Featured hero) is mandatory and
 * listed even when its file is missing (readiness then fails). An ordinary product has only that
 * image; a Featured one adds a gallery of the next images whose files exist, up to
 * catalog.featured_max_images in total — so the gallery may hold 0 to 4 images, and the S4
 * templates must render fewer than 4 (or none) without broken images or layout gaps.
 * `skippedGalleryImages`: paths of optional gallery images skipped because their file is missing
 * (non-blocking readiness warnings; the records and files are never changed).
 * `specSlots`: the four Featured cards (always four, in SpecSlot::FIELDS order).
 */
final readonly class ProductData
{
    /**
     * @param  list<ImageRef>  $images
     * @param  list<string>  $skippedGalleryImages
     * @param  list<SpecSlot>  $specSlots
     */
    public function __construct(
        public int $id,
        public int $categoryId,
        public string $name,
        public string $price,
        public bool $isFeatured,
        public array $images,
        public array $skippedGalleryImages,
        public array $specSlots,
    ) {}
}
