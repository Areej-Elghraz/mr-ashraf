<?php

namespace App\Support\Catalog\Images;

/**
 * Embedded RGB ICC profile of a JPEG / PNG / WebP source, re-attached to its derivative.
 *
 * This is NOT a colour conversion: GD only crops, resamples and re-encodes, so the derivative's
 * pixel values stay in the source's colour space, and the source profile still describes them
 * (e.g. Display P3 photos keep their gamut instead of being shown as if they were sRGB).
 *
 * A profile is used only when it is complete and structurally valid, describes RGB data
 * (v2 / v4, device class not link / abstract / named colour, matrix-TRC or A2B tags) and the
 * source pixels are RGB. Anything else — absent, incomplete, malformed, grayscale, CMYK — is
 * ignored, which is also how browsers treat it (the image is shown as sRGB). A profile larger
 * than MAX_BYTES is refused (the image cannot be reproduced faithfully), never truncated.
 */
final class IccProfile
{
    public const MAX_BYTES = 128 * 1024;

    private const MAX_TAGS = 200;

    /** Largest profile payload in one JPEG APP2 segment (65535 - length field - 14-byte header). */
    private const JPEG_CHUNK = 65519;

    /**
     * @param  int  $type  IMAGETYPE_* of the source
     *
     * @throws ImagePreparationException UNSUPPORTED_COLORSPACE when the profile exceeds MAX_BYTES
     */
    public static function fromSource(string $bytes, int $type, string $relative): ?string
    {
        $tooLarge = false;
        $profile = match ($type) {
            IMAGETYPE_JPEG => self::fromJpeg($bytes, $tooLarge),
            IMAGETYPE_PNG => self::fromPng($bytes, $tooLarge),
            IMAGETYPE_WEBP => self::fromWebp($bytes, $tooLarge),
            default => null,
        };

        if ($tooLarge) {
            throw new ImagePreparationException(ImagePreparationException::UNSUPPORTED_COLORSPACE, $relative, 'ICC profile larger than '.self::MAX_BYTES.' bytes');
        }

        return $profile !== null && self::isUsableRgb($profile) ? $profile : null;
    }

    /** Structural check of an RGB profile (header, tag table bounds, required tags). */
    public static function isUsableRgb(string $profile): bool
    {
        $length = strlen($profile);
        if ($length < 132 || $length > self::MAX_BYTES || unpack('N', substr($profile, 0, 4))[1] !== $length) {
            return false;
        }
        if (substr($profile, 36, 4) !== 'acsp' || ! in_array(ord($profile[8]), [2, 4], true)) {
            return false;
        }
        if (substr($profile, 16, 4) !== 'RGB ' || ! in_array(substr($profile, 20, 4), ['XYZ ', 'Lab '], true)) {
            return false;
        }
        if (in_array(substr($profile, 12, 4), ['link', 'abst', 'nmcl'], true)) {
            return false;
        }

        $count = unpack('N', substr($profile, 128, 4))[1];
        if ($count < 1 || $count > self::MAX_TAGS || 132 + $count * 12 > $length) {
            return false;
        }
        $tags = [];
        for ($i = 0; $i < $count; $i++) {
            ['o' => $offset, 's' => $size] = unpack('No/Ns', substr($profile, 136 + $i * 12, 8));
            if ($offset < 132 + $count * 12 || $size < 8 || $offset + $size > $length) {
                return false;
            }
            $tags[substr($profile, 132 + $i * 12, 4)] = true;
        }

        $matrix = ['rXYZ', 'gXYZ', 'bXYZ', 'rTRC', 'gTRC', 'bTRC'];

        return isset($tags['A2B0']) || isset($tags['A2B1']) || array_diff($matrix, array_keys($tags)) === [];
    }

    /** Inserts the profile as APP2 ICC_PROFILE segment(s), after the JFIF APP0 segment when present. */
    public static function embedInJpeg(string $jpeg, string $profile): string
    {
        $at = 2;
        if (substr($jpeg, 2, 2) === "\xFF\xE0") {
            $at = 4 + unpack('n', substr($jpeg, 4, 2))[1];
        }

        $parts = str_split($profile, self::JPEG_CHUNK);
        $segments = '';
        foreach ($parts as $i => $part) {
            $payload = "ICC_PROFILE\0".chr($i + 1).chr(count($parts)).$part;
            $segments .= "\xFF\xE2".pack('n', strlen($payload) + 2).$payload;
        }

        return substr($jpeg, 0, $at).$segments.substr($jpeg, $at);
    }

    /** Inserts an iCCP chunk right after IHDR (before PLTE / IDAT, as the PNG spec requires). */
    public static function embedInPng(string $png, string $profile): string
    {
        $data = "ICC profile\0\0".gzcompress($profile, 9);
        $chunk = pack('N', strlen($data)).'iCCP'.$data.pack('N', crc32('iCCP'.$data));

        return substr($png, 0, 33).$chunk.substr($png, 33); // signature (8) + IHDR chunk (25)
    }

    /** All APP2 chunks must agree on the count and cover 1..count exactly once (as libjpeg requires). */
    private static function fromJpeg(string $bytes, bool &$tooLarge): ?string
    {
        $length = strlen($bytes);
        $offset = 2;
        $chunks = [];
        $total = null;
        $size = 0;

        while ($offset + 4 <= $length && $bytes[$offset] === "\xFF") {
            $marker = ord($bytes[$offset + 1]);
            $segment = unpack('n', substr($bytes, $offset + 2, 2))[1];
            if ($marker === 0xDA || $segment < 2 || $offset + 2 + $segment > $length) {
                break;
            }
            if ($marker === 0xE2 && $segment >= 16 && substr($bytes, $offset + 4, 12) === "ICC_PROFILE\0") {
                [$sequence, $count] = [ord($bytes[$offset + 16]), ord($bytes[$offset + 17])];
                if ($sequence < 1 || $sequence > $count || isset($chunks[$sequence]) || ($total !== null && $total !== $count)) {
                    return null;
                }
                $total = $count;
                $size += $segment - 16;
                if ($size > self::MAX_BYTES) {
                    $tooLarge = true;

                    return null;
                }
                $chunks[$sequence] = substr($bytes, $offset + 18, $segment - 16);
            }
            $offset += 2 + $segment;
        }

        if ($total === null || count($chunks) !== $total) {
            return null;
        }
        ksort($chunks);

        return implode('', $chunks);
    }

    /** One valid iCCP chunk (CRC checked) before PLTE / IDAT, on an RGB / RGBA / palette image. */
    private static function fromPng(string $bytes, bool &$tooLarge): ?string
    {
        $length = strlen($bytes);
        if ($length < 33 || substr($bytes, 12, 4) !== 'IHDR' || ! in_array(ord($bytes[25]), [2, 3, 6], true)) {
            return null; // grayscale (0, 4): a gray profile does not describe GD's RGB output
        }

        $offset = 8;
        $found = null;
        while ($offset + 12 <= $length) {
            $size = unpack('N', substr($bytes, $offset, 4))[1];
            $type = substr($bytes, $offset + 4, 4);
            if ($size > $length - $offset - 12) {
                return null;
            }
            if ($type === 'PLTE' || $type === 'IDAT' || $type === 'IEND') {
                break;
            }
            if ($type === 'iCCP') {
                if ($found !== null) {
                    return null;
                }
                $data = substr($bytes, $offset + 8, $size);
                if (unpack('N', substr($bytes, $offset + 8 + $size, 4))[1] !== crc32('iCCP'.$data)) {
                    return null;
                }
                $found = $data;
            }
            $offset += 12 + $size;
        }

        if ($found === null) {
            return null;
        }
        $nul = strpos($found, "\0");
        if ($nul === false || $nul < 1 || $nul > 79 || ($found[$nul + 1] ?? null) !== "\0") {
            return null; // name 1-79 bytes, compression method 0 (zlib)
        }

        return self::inflate(substr($found, $nul + 2), $tooLarge);
    }

    /** ICCP chunk of an extended (VP8X) WebP whose ICC flag is set, before the image data. */
    private static function fromWebp(string $bytes, bool &$tooLarge): ?string
    {
        $length = strlen($bytes);
        if ($length < 30 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP' || substr($bytes, 12, 4) !== 'VP8X') {
            return null;
        }
        if ((ord($bytes[20]) & 0x20) === 0) {
            return null;
        }

        $offset = 12;
        while ($offset + 8 <= $length) {
            $type = substr($bytes, $offset, 4);
            $size = unpack('V', substr($bytes, $offset + 4, 4))[1];
            if ($size > $length - $offset - 8) {
                return null;
            }
            if (in_array($type, ['ANIM', 'ALPH', 'VP8 ', 'VP8L'], true)) {
                return null;
            }
            if ($type === 'ICCP') {
                if ($size > self::MAX_BYTES) {
                    $tooLarge = true;

                    return null;
                }

                return substr($bytes, $offset + 8, $size);
            }
            $offset += 8 + $size + ($size % 2);
        }

        return null;
    }

    /** zlib inflate fed in 1 KB steps so a compression bomb cannot grow past MAX_BYTES by much. */
    private static function inflate(string $compressed, bool &$tooLarge): ?string
    {
        $context = @inflate_init(ZLIB_ENCODING_DEFLATE);
        if ($context === false) {
            return null;
        }

        $out = '';
        foreach (str_split($compressed, 1024) as $piece) {
            $chunk = @inflate_add($context, $piece, ZLIB_SYNC_FLUSH);
            if ($chunk === false) {
                return null;
            }
            $out .= $chunk;
            if (strlen($out) > self::MAX_BYTES) {
                $tooLarge = true;

                return null;
            }
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                return $out;
            }
        }

        return null; // incomplete stream
    }
}
