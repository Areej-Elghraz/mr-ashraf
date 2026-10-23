<?php

namespace App\Support\Catalog\Images;

use App\Support\Catalog\CatalogImagePath;
use App\Support\Catalog\ImageRef;
use App\Support\Catalog\UnsafeImagePathException;
use GdImage;

/**
 * Builds the catalog derivative of one stored image for one ImageRole (GD; originals are only
 * read, never modified).
 *
 * Identity and consistency: the path is resolved through CatalogImagePath (real path inside the
 * public disk, else INVALID_PATH) and that real path is used for every access; the source is
 * stat()ed fresh and must match the snapshot's ImageRef — size and mtime, plus ctime and inode
 * when the reference carries them (else STALE — the caller reloads). On a cache miss the file is read into memory between
 * two stat() calls (a change in between => STALE) and decoded from those exact bytes. The cache key
 * includes size, mtime, ctime, inode, the role and every processing setting, so a same-path
 * replacement or a settings change never reuses an old derivative. No full-file hashing. A cache
 * hit is used only when it is a complete JPEG / PNG of exactly the expected size; anything else is
 * removed and rebuilt from the original.
 *
 * Safety: type, colour space and dimensions are read from the header before decoding; input bytes,
 * pixels and side length are checked against the configured limits, and the memory actually
 * available is checked before every large allocation (source read, decode, output canvas, EXIF
 * rotation buffer, encoding) — an image that does not fit is refused (INSUFFICIENT_MEMORY), never
 * left to exhaust memory_limit. EXIF orientation is applied to the (small) output after resampling,
 * so no full-size rotated copy of the source is ever allocated. Nothing is embedded unprocessed.
 *
 * Colour: an RGB ICC profile of the source is re-attached to the derivative (see IccProfile).
 */
class CatalogImagePreparer
{
    public const VERSION = 4;

    private const SUPPORTED = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF];

    /**
     * Bytes of PHP memory per pixel, measured with GD 2.1 (decode: JPEG / WebP ~4.4-4.9, palette
     * GIF ~0.5; a truecolor canvas ~4.4-4.7) plus a margin. PNG decoding also holds libpng's raw
     * buffer (bit depth x channels, measured up to +4.9 B/px for RGBA16), added per image.
     */
    private const DECODE_BYTES_PER_PIXEL = 5.5;

    private const CANVAS_BYTES_PER_PIXEL = 5.0;

    /** PHP overhead and allocator granularity on top of every estimate. */
    private const MEMORY_MARGIN = 8 * 1024 * 1024;

    public function __construct(
        private readonly CatalogImageCache $cache,
        private readonly GdCapabilities $gd = new GdCapabilities,
    ) {}

    public function prepare(ImageRef $ref, ImageRole $role): PreparedImage
    {
        $config = config('mr_ashraf.catalog.images');
        try {
            $path = $ref->pathIsValid ? CatalogImagePath::resolve($ref->path) : throw new UnsafeImagePathException($ref->path);
        } catch (UnsafeImagePathException) {
            throw new ImagePreparationException(ImagePreparationException::INVALID_PATH, $ref->path);
        }

        $identity = $path === null ? null : SourceIdentity::of($path);
        if ($identity === null) {
            throw new ImagePreparationException(ImagePreparationException::MISSING, $ref->path);
        }
        if (! $ref->matches($identity)) {
            throw new ImagePreparationException(ImagePreparationException::STALE, $ref->path, 'changed since the snapshot');
        }
        if ($identity->size > (int) $config['max_input_bytes']) {
            throw new ImagePreparationException(ImagePreparationException::TOO_LARGE, $ref->path, "{$identity->size} bytes");
        }

        $info = @getimagesize($path);
        if ($info === false) {
            $head = (string) @file_get_contents($path, false, null, 0, 256);
            $isSvg = str_contains(strtolower($head), '<svg') || str_starts_with(ltrim($head), '<');
            throw new ImagePreparationException($isSvg ? ImagePreparationException::UNSUPPORTED : ImagePreparationException::UNREADABLE, $ref->path);
        }
        [$width, $height, $type] = $info;
        if (! in_array($type, self::SUPPORTED, true)) {
            throw new ImagePreparationException(ImagePreparationException::UNSUPPORTED, $ref->path, image_type_to_mime_type($type));
        }
        // e.g. a GD build without WebP: explicit `unsupported` instead of a generic decode error.
        if (! $this->gd->decodes($type)) {
            throw new ImagePreparationException(ImagePreparationException::UNSUPPORTED, $ref->path, image_type_to_mime_type($type).' decoding is not available in this PHP GD build');
        }
        if ($type === IMAGETYPE_JPEG && ($info['channels'] ?? 3) === 4) {
            throw new ImagePreparationException(ImagePreparationException::UNSUPPORTED_COLORSPACE, $ref->path, 'CMYK');
        }
        if ($width < 1 || $height < 1 || $width * $height > (int) $config['max_pixels'] || max($width, $height) > (int) $config['max_side']) {
            throw new ImagePreparationException(ImagePreparationException::TOO_MANY_PIXELS, $ref->path, "{$width}x{$height}");
        }

        $scale = self::scaleFor($role, $config);
        $png = $role->keepsAlpha();
        $extension = $png ? 'png' : 'jpg';
        $key = hash('sha256', implode('|', [
            $ref->path, $identity->fingerprint(), $role->value, $config['jpeg_quality'], $config['retry_quality'],
            $scale, $config['max_output_bytes'], self::VERSION, GD_VERSION,
        ]));

        // Only JPEG sources carry an EXIF orientation; a hit may have either orientation's size.
        $expected = [$this->targetSize($role, $width, $height, $scale)];
        if ($type === IMAGETYPE_JPEG) {
            $expected[] = $this->targetSize($role, $height, $width, $scale);
        }
        $maxOutput = (int) $config['max_output_bytes'];
        if (($hit = $this->cachedDerivative($key, $extension, $png, $expected, $maxOutput)) !== null) {
            return $hit;
        }

        $limit = $config['memory_limit_bytes'] ?? $this->iniBytes((string) ini_get('memory_limit'));
        $this->ensureMemory($ref->path, 'read', $identity->size * 2, $limit);
        $source = $this->readSource($path, $identity, $ref->path);

        $orientation = $type === IMAGETYPE_JPEG ? JpegOrientation::fromBytes($source) : 1;
        $profile = ($type !== IMAGETYPE_JPEG || ($info['channels'] ?? 3) === 3) ? IccProfile::fromSource($source, $type, $ref->path) : null;
        $swap = $orientation >= 5; // 5-8 turn the image by 90 degrees
        [$targetW, $targetH] = $this->targetSize($role, $swap ? $height : $width, $swap ? $width : $height, $scale);
        [$canvasW, $canvasH] = $swap ? [$targetH, $targetW] : [$targetW, $targetH];

        $decodeBytes = (int) ($width * $height * (self::DECODE_BYTES_PER_PIXEL + ($type === IMAGETYPE_PNG ? $this->pngRawBytesPerPixel($source) : 0))) + strlen($source);
        $canvasBytes = (int) ($canvasW * $canvasH * self::CANVAS_BYTES_PER_PIXEL);
        $encodeBytes = 2 * $maxOutput;
        // Peak: source decoded + output canvas (the source is freed before rotating the output).
        $this->ensureMemory($ref->path, 'total', $decodeBytes + $canvasBytes + $encodeBytes, $limit);

        $image = null;
        $output = null;
        try {
            $this->ensureMemory($ref->path, 'decode', $decodeBytes, $limit);
            $image = $this->decode($source, $ref->path);
            $source = null;

            $this->ensureMemory($ref->path, 'canvas', $canvasBytes, $limit);
            $output = $this->resample($image, $role, $canvasW, $canvasH, $swap, $png);
            $image = null; // GD images are freed when unreferenced (imagedestroy() is a no-op)

            if (in_array($orientation, [5, 6, 7, 8], true)) {
                $this->ensureMemory($ref->path, 'rotate', $canvasBytes, $limit);
            }
            $output = $this->orient($output, $orientation, $png);

            $this->ensureMemory($ref->path, 'encode', $encodeBytes, $limit);
            $bytes = $this->encode($output, $png, $profile, $ref->path, $config);
        } finally {
            $image = null;
            $output = null;
        }

        $this->cache->put($key, $extension, $bytes); // not stored when over the cache budget

        return new PreparedImage($png ? 'image/png' : 'image/jpeg', $targetW, $targetH, $bytes, false);
    }

    /** The role's scale (`images.role_scale`), else the global `images.scale`. */
    public static function scaleFor(ImageRole $role, array $config): float
    {
        return (float) ($config['role_scale'][$role->value] ?? $config['scale']);
    }

    /** Reads the file between two stat() calls; a change in between (or a short read) is STALE. */
    protected function readSource(string $path, SourceIdentity $before, string $relative): string
    {
        $bytes = @file_get_contents($path);
        $after = SourceIdentity::of($path);

        if ($bytes === false || $after === null || ! $after->equals($before) || strlen($bytes) !== $before->size) {
            throw new ImagePreparationException(ImagePreparationException::STALE, $relative, 'changed while reading');
        }

        return $bytes;
    }

    protected function decode(string $bytes, string $relative): GdImage
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw new ImagePreparationException(ImagePreparationException::UNREADABLE, $relative);
        }

        return $image;
    }

    /**
     * A cached entry is used only when it is a complete JPEG / PNG (no decoding) of one of the
     * expected sizes; an invalid entry is removed so it is rebuilt from the original.
     *
     * @param  list<array{0: int, 1: int}>  $expected
     */
    private function cachedDerivative(string $key, string $extension, bool $png, array $expected, int $maxBytes): ?PreparedImage
    {
        $bytes = $this->cache->get($key, $extension, $maxBytes);
        if ($bytes !== null) {
            $complete = $png ? DerivativeIntegrity::isCompletePng($bytes) : DerivativeIntegrity::isCompleteJpeg($bytes);
            $size = $complete ? @getimagesizefromstring($bytes) : false;
            if ($size !== false && $size[2] === ($png ? IMAGETYPE_PNG : IMAGETYPE_JPEG) && in_array([$size[0], $size[1]], $expected, true)) {
                return new PreparedImage($png ? 'image/png' : 'image/jpeg', $size[0], $size[1], $bytes, true);
            }
        }

        if (is_file($this->cache->path($key, $extension))) {
            $this->cache->forget($key, $extension); // invalid (or oversized) entry: rebuild it
        }

        return null;
    }

    /**
     * Output size: `cover` = largest size with the slot's exact aspect ratio that fits the source,
     * capped at scale x slot; `contain` = whole image fitted in scale x slot. Never upscaled.
     * $width / $height are the displayed (EXIF-oriented) dimensions.
     *
     * @return array{0: int, 1: int}
     */
    private function targetSize(ImageRole $role, int $width, int $height, float $scale): array
    {
        [$boxW, $boxH] = $role->box();

        if ($role->contains()) {
            $ratio = min(1.0, ($boxW * $scale) / $width, ($boxH * $scale) / $height);

            return [max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio))];
        }

        $aspect = $boxW / $boxH;
        $cropW = min($width, $height * $aspect);
        $targetW = min($cropW, $boxW * $scale);

        return [max(1, (int) round($targetW)), max(1, (int) round($targetW / $aspect))];
    }

    /** Extra bytes per pixel libpng holds while GD decodes a PNG (bit depth x channels / 8). */
    private function pngRawBytesPerPixel(string $bytes): float
    {
        if (strlen($bytes) < 26 || substr($bytes, 12, 4) !== 'IHDR') {
            return 8.0; // unknown: assume the worst case (16-bit RGBA)
        }
        $depth = ord($bytes[24]);
        $channels = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][ord($bytes[25])] ?? 4;

        return max(1.0, $channels * $depth / 8);
    }

    /** Refuses (INSUFFICIENT_MEMORY) when $needed bytes plus a margin do not fit in memory_limit. */
    private function ensureMemory(string $relative, string $step, int $needed, int $limit): void
    {
        if ($limit <= 0) {
            return; // unlimited
        }

        $needed += self::MEMORY_MARGIN;
        $available = $limit - memory_get_usage(true);

        if ($needed > $available) {
            throw new ImagePreparationException(ImagePreparationException::INSUFFICIENT_MEMORY, $relative, "{$step} needs ~{$needed} bytes, {$available} available");
        }
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * The output was cut from the source in the source's own orientation (with a swapped aspect
     * for 5-8); this turns it into the displayed orientation. Flips are in place; only 5-8 need a
     * rotated copy, and only of the small output.
     */
    private function orient(GdImage $output, int $orientation, bool $png): GdImage
    {
        match ($orientation) {
            2, 5, 7 => imageflip($output, IMG_FLIP_HORIZONTAL),
            3 => imageflip($output, IMG_FLIP_BOTH),
            4 => imageflip($output, IMG_FLIP_VERTICAL),
            default => null,
        };
        $angle = match ($orientation) {
            6, 7 => 270,   // imagerotate() turns counter-clockwise: 270 = 90 deg clockwise
            5, 8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $output;
        }

        $rotated = imagerotate($output, $angle, 0);
        if ($png) {
            imagealphablending($rotated, false);
            imagesavealpha($rotated, true);
        }

        return $rotated;
    }

    /**
     * Centre crop to the slot aspect (cover) or the whole image (contain), resampled. With
     * $swapped (EXIF 5-8) the crop is taken in the source orientation, i.e. with the inverse aspect.
     */
    private function resample(GdImage $image, ImageRole $role, int $canvasW, int $canvasH, bool $swapped, bool $png): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        [$srcX, $srcY, $srcW, $srcH] = [0, 0, $width, $height];

        if (! $role->contains()) {
            [$boxW, $boxH] = $role->box();
            $aspect = $swapped ? $boxH / $boxW : $boxW / $boxH;
            $srcW = (int) round(min($width, $height * $aspect));
            $srcH = (int) round(min($height, $srcW / $aspect));
            $srcX = intdiv($width - $srcW, 2);
            $srcY = intdiv($height - $srcH, 2);
        }

        $output = imagecreatetruecolor($canvasW, $canvasH);
        if ($png) {
            imagealphablending($output, false);
            imagesavealpha($output, true);
            imagefill($output, 0, 0, imagecolorallocatealpha($output, 0, 0, 0, 127));
        } else {
            imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255)); // flatten transparency
        }
        imagecopyresampled($output, $image, 0, 0, $srcX, $srcY, $canvasW, $canvasH, $srcW, $srcH);

        return $output;
    }

    /** @param  array<string, mixed>  $config */
    private function encode(GdImage $output, bool $png, ?string $profile, string $relative, array $config): string
    {
        $render = function (?int $quality) use ($output, $png, $profile): string {
            ob_start();
            $png ? imagepng($output, null, 9) : imagejpeg($output, null, $quality);
            $bytes = (string) ob_get_clean();

            if ($profile === null) {
                return $bytes;
            }

            return $png ? IccProfile::embedInPng($bytes, $profile) : IccProfile::embedInJpeg($bytes, $profile);
        };

        $bytes = $render($png ? null : (int) $config['jpeg_quality']);
        if (strlen($bytes) > (int) $config['max_output_bytes'] && ! $png) {
            $bytes = $render((int) $config['retry_quality']);
        }
        if (strlen($bytes) > (int) $config['max_output_bytes']) {
            throw new ImagePreparationException(ImagePreparationException::OUTPUT_TOO_LARGE, $relative, strlen($bytes).' bytes');
        }

        return $bytes;
    }
}
