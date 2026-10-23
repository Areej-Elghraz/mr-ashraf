<?php

namespace App\Support;

use App\Rules\CatalogSafeImage;
use Illuminate\Validation\Rules\File;

/**
 * The ONE canonical validation rule for standard V1 image inputs (config/mr_ashraf.php `images`).
 *
 * Compiles to: file | image | mimes:<config formats> | max:<config KB> | CatalogSafeImage.
 * `mimes` checks the extension guessed from the file CONTENT (finfo MIME), not the client
 * extension, so renamed/non-image files are rejected. SVG is NOT accepted: it is not in the
 * configured formats and the plain `image` rule (without allow_svg) rejects it as well, so an
 * SVG document is refused whatever its file name or the browser-sent MIME type.
 * CatalogSafeImage adds the dimension / pixel / colour-space limits (metadata only).
 * Requests compose required/nullable/array rules around it; they never redefine formats or size.
 */
final class ImagePolicy
{
    public static function rule(): File
    {
        // File::types() is a static factory (chaining it after File::image() would build a new
        // rule): start from types() and add the plain `image` rule — never `image:allow_svg`.
        return File::types(self::formats())
            ->rules(['image', new CatalogSafeImage])
            ->max(self::maxKilobytes());
    }

    public static function maxWidth(): int
    {
        return (int) config('mr_ashraf.images.max_width');
    }

    public static function maxHeight(): int
    {
        return (int) config('mr_ashraf.images.max_height');
    }

    public static function maxPixels(): int
    {
        return (int) config('mr_ashraf.images.max_pixels');
    }

    /**
     * @return array<int, string>
     */
    public static function formats(): array
    {
        return config('mr_ashraf.images.mimes');
    }

    public static function maxKilobytes(): int
    {
        return (int) config('mr_ashraf.images.max_kb');
    }

    /**
     * Maximum number of images one Product may hold (minimum is always 1, exactly one primary).
     */
    public static function maxProductImages(): int
    {
        return (int) config('mr_ashraf.images.product_max_count');
    }
}
