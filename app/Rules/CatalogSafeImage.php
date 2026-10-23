<?php

namespace App\Rules;

use App\Support\Catalog\Images\IccProfile;
use App\Support\Catalog\Images\ImagePreparationException;
use App\Support\ImagePolicy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Upload-time image checks that keep every accepted image usable by the catalog preparer
 * (App\Support\Catalog\Images\CatalogImagePreparer), from METADATA only — the image is never
 * decoded, whatever its size:
 *
 * - width <= images.max_width, height <= images.max_height, width x height <= images.max_pixels
 *   (stricter than the preparer's max_side / max_pixels);
 * - no CMYK / YCCK JPEG (4 channels): the preparer refuses them (unsupported_colorspace);
 * - no embedded ICC profile over IccProfile::MAX_BYTES: the preparer refuses it as well.
 *
 * RGB, grayscale (1-channel JPEG, grey PNG) and transparency (PNG / WebP / GIF alpha) are
 * supported, exactly as in the preparer. Unreadable or non-image files are left to the `image`
 * and `mimes` rules of ImagePolicy::rule() (this rule then passes silently).
 */
class CatalogSafeImage implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid() || ($path = $value->getRealPath()) === false) {
            return;
        }

        $info = @getimagesize($path);
        if ($info === false) {
            return;
        }
        [$width, $height, $type] = $info;

        if ($width > ImagePolicy::maxWidth() || $height > ImagePolicy::maxHeight()) {
            $fail('يجب ألا تزيد أبعاد :attribute عن '.ImagePolicy::maxWidth().'×'.ImagePolicy::maxHeight()." بكسل (أبعادها {$width}×{$height}).");

            return;
        }

        if ($width * $height > ImagePolicy::maxPixels()) {
            $fail('يجب ألا يزيد عدد بكسلات :attribute عن '.number_format(ImagePolicy::maxPixels()).' بكسل.');

            return;
        }

        if ($type === IMAGETYPE_JPEG && ($info['channels'] ?? 3) === 4) {
            $fail('نظام ألوان :attribute (CMYK) غير مدعوم، احفظ الصورة بنظام RGB.');

            return;
        }

        try {
            IccProfile::fromSource((string) file_get_contents($path), $type, $attribute);
        } catch (ImagePreparationException) {
            $fail('ملف الألوان (ICC) المضمّن في :attribute كبير جدًا، احفظ الصورة بنظام sRGB.');
        }
    }
}
