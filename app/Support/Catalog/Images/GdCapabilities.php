<?php

namespace App\Support\Catalog\Images;

/**
 * What the GD extension of THIS PHP can do for catalog image preparation.
 *
 * - available(): GD is loaded with the functions the preparer uses and can read AND write JPEG
 *   and PNG (every derivative is a JPEG or a PNG). Without it no catalog can be prepared, so the
 *   worker treats it as a missing dependency (CatalogGenerationService::blockedReason).
 * - decodes(): whether a source type (JPEG / PNG / GIF / WebP) can be decoded. A build without
 *   WebP (or GIF) only affects images of that type: they fail as `unsupported`, explicitly,
 *   instead of a generic decode error.
 *
 * In PHP 8 a function listed in disable_functions does not exist, so every check goes through
 * function_exists() and never calls a missing function.
 */
class GdCapabilities
{
    /** GD functions the catalog image code calls (app/Support/Catalog/Images). */
    private const FUNCTIONS = [
        'getimagesize', 'getimagesizefromstring', 'image_type_to_mime_type', 'imagealphablending',
        'imagecolorallocate', 'imagecolorallocatealpha', 'imagecopyresampled', 'imagecreatefromstring',
        'imagecreatetruecolor', 'imagefill', 'imageflip', 'imagejpeg', 'imagepng', 'imagerotate',
        'imagesavealpha', 'imagesx', 'imagesy', 'imagetypes',
    ];

    public function available(): bool
    {
        if (! extension_loaded('gd')) {
            return false;
        }
        foreach (self::FUNCTIONS as $function) {
            if (! $this->functionExists($function)) {
                return false;
            }
        }

        $types = $this->types();

        return ($types & IMG_JPG) !== 0 && ($types & IMG_PNG) !== 0;
    }

    public function decodes(int $imageType): bool
    {
        $bit = match ($imageType) {
            IMAGETYPE_JPEG => IMG_JPG,
            IMAGETYPE_PNG => IMG_PNG,
            IMAGETYPE_GIF => IMG_GIF,
            IMAGETYPE_WEBP => IMG_WEBP,
            default => 0,
        };

        return $bit !== 0 && ($this->types() & $bit) !== 0;
    }

    /** Bit field of the image types this GD supports (0 without GD). */
    protected function types(): int
    {
        return extension_loaded('gd') && $this->functionExists('imagetypes') ? imagetypes() : 0;
    }

    protected function functionExists(string $function): bool
    {
        return function_exists($function);
    }
}
