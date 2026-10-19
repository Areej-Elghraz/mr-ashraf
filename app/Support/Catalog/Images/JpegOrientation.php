<?php

namespace App\Support\Catalog\Images;

/**
 * EXIF Orientation (tag 0x0112, values 1..8) of JPEG bytes, read from the APP1 segment without
 * ext-exif. Browsers honour it when showing the original, so derivatives must apply it too.
 * Returns 1 (normal) when absent or malformed.
 */
final class JpegOrientation
{
    public static function fromBytes(string $bytes): int
    {
        $length = strlen($bytes);
        if ($length < 4 || substr($bytes, 0, 2) !== "\xFF\xD8") {
            return 1;
        }

        $offset = 2;
        while ($offset + 4 <= $length && $bytes[$offset] === "\xFF") {
            $marker = ord($bytes[$offset + 1]);
            $segment = unpack('n', substr($bytes, $offset + 2, 2))[1];
            if ($marker === 0xDA || $segment < 2) {
                break; // start of scan: no more metadata
            }
            if ($marker === 0xE1 && substr($bytes, $offset + 4, 6) === "Exif\0\0") {
                return self::fromTiff(substr($bytes, $offset + 10, $segment - 8));
            }
            $offset += 2 + $segment;
        }

        return 1;
    }

    private static function fromTiff(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }
        $little = substr($tiff, 0, 2) === 'II';
        $short = fn (int $at) => unpack($little ? 'v' : 'n', substr($tiff, $at, 2))[1] ?? 0;
        $long = fn (int $at) => unpack($little ? 'V' : 'N', substr($tiff, $at, 4))[1] ?? 0;

        $ifd = $long(4);
        if ($ifd + 2 > strlen($tiff)) {
            return 1;
        }
        $entries = $short($ifd);
        for ($i = 0; $i < $entries; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                break;
            }
            if ($short($entry) === 0x0112) {
                $value = $short($entry + 8);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }
}
