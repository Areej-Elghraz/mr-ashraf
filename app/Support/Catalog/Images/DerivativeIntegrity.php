<?php

namespace App\Support\Catalog\Images;

/**
 * Structural check of a cached derivative without decoding it: a complete JPEG (segments up to
 * a frame header and the scan, ending with EOI) or a complete PNG (IHDR first, every chunk CRC
 * valid, IDAT present, ending exactly with IEND). Garbage, truncated and wrong-format entries fail.
 * Corruption inside JPEG entropy data cannot be detected this way (JPEG has no checksum).
 */
final class DerivativeIntegrity
{
    public static function isCompleteJpeg(string $bytes): bool
    {
        $length = strlen($bytes);
        if ($length < 8 || substr($bytes, 0, 2) !== "\xFF\xD8" || substr($bytes, -2) !== "\xFF\xD9") {
            return false;
        }

        $offset = 2;
        $frame = false;
        while ($offset + 4 <= $length) {
            if ($bytes[$offset] !== "\xFF") {
                return false;
            }
            $marker = ord($bytes[$offset + 1]);
            if ($marker === 0xFF) {
                $offset++; // fill byte

                continue;
            }
            if ($marker === 0x01 || $marker === 0xD8 || $marker === 0xD9 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                return false; // no stand-alone markers before the scan
            }
            $segment = unpack('n', substr($bytes, $offset + 2, 2))[1];
            if ($segment < 2 || $offset + 2 + $segment > $length) {
                return false;
            }
            if ($marker >= 0xC0 && $marker <= 0xC2) {
                $frame = true;
            }
            if ($marker === 0xDA) {
                return $frame && $offset + 2 + $segment < $length - 2;
            }
            $offset += 2 + $segment;
        }

        return false;
    }

    public static function isCompletePng(string $bytes): bool
    {
        $length = strlen($bytes);
        if ($length < 57 || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n" || substr($bytes, 12, 4) !== 'IHDR') {
            return false;
        }

        $offset = 8;
        $data = false;
        while ($offset + 12 <= $length) {
            $size = unpack('N', substr($bytes, $offset, 4))[1];
            if ($size > $length - $offset - 12) {
                return false;
            }
            $type = substr($bytes, $offset + 4, 4);
            if (unpack('N', substr($bytes, $offset + 8 + $size, 4))[1] !== crc32($type.substr($bytes, $offset + 8, $size))) {
                return false;
            }
            $offset += 12 + $size;
            if ($type === 'IDAT') {
                $data = true;
            }
            if ($type === 'IEND') {
                return $data && $size === 0 && $offset === $length;
            }
        }

        return false;
    }
}
