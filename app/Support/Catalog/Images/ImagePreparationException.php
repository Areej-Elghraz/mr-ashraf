<?php

namespace App\Support\Catalog\Images;

use RuntimeException;

/**
 * A source image that cannot be turned into a catalog derivative safely. `reason` is a stable
 * code (one of the constants); the message never contains image bytes.
 */
class ImagePreparationException extends RuntimeException
{
    public const MISSING = 'missing';

    public const STALE = 'stale';                       // changed since the snapshot or during the read

    public const INVALID_PATH = 'invalid_path';         // breaks CatalogImagePath (traversal, outside the disk…)

    public const UNSUPPORTED = 'unsupported';           // not JPEG/PNG/WebP/GIF (e.g. SVG)

    public const UNSUPPORTED_COLORSPACE = 'unsupported_colorspace'; // CMYK, or an ICC profile over IccProfile::MAX_BYTES

    public const UNREADABLE = 'unreadable';             // corrupt / not decodable

    public const TOO_LARGE = 'too_large';               // input bytes over max_input_bytes

    public const TOO_MANY_PIXELS = 'too_many_pixels';   // over max_pixels / max_side

    public const INSUFFICIENT_MEMORY = 'insufficient_memory';

    public const OUTPUT_TOO_LARGE = 'output_too_large';

    public function __construct(public readonly string $reason, public readonly string $path, string $detail = '')
    {
        parent::__construct("Catalog image {$reason}: {$path}".($detail !== '' ? " ({$detail})" : ''));
    }
}
