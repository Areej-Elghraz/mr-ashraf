<?php

namespace App\Support;

use Illuminate\Validation\Rules\File;

/**
 * The ONE canonical validation rule for standard V1 image inputs (config/mr_ashraf.php `images`).
 *
 * Compiles to: file | image:allow_svg | mimes:<config formats> | max:<config KB>.
 * `mimes` checks the extension guessed from the file CONTENT (finfo MIME), not the client
 * extension, so renamed/non-image files are rejected; SVG is explicitly enabled.
 * Requests compose required/nullable/array rules around it; they never redefine formats or size.
 */
final class ImagePolicy
{
    public static function rule(): File
    {
        // File::types() is a static factory: chaining it after File::image() would build a
        // NEW ImageFile without allow_svg. Start from types() and add image:allow_svg explicitly.
        return File::types(self::formats())
            ->rules('image:allow_svg')
            ->max(self::maxKilobytes());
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
