<?php

namespace App\Support\CatalogDelivery;

use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * User-visible file name of a downloaded catalog: `{supplier_name}-كتالوج-mr ashraf.pdf`
 * (`كتالوج-mr ashraf.pdf` when nothing of the name is left). The stored private file keeps its
 * own unique internal name; nothing is renamed on disk.
 *
 * The supplier name is sanitized: invalid UTF-8 is replaced, control characters (CR / LF
 * included), bidirectional embedding / override / isolate marks and line separators are removed,
 * path separators and characters reserved by common filesystems are replaced, whitespace is
 * collapsed, surrounding spaces and dots are trimmed, and the result is cut at a grapheme cluster
 * boundary (never inside a UTF-8 sequence or a combining sequence) to MAX_NAME_GRAPHEMES and
 * MAX_NAME_BYTES, keeping the whole file name below the common 255-byte limit.
 *
 * Content-Disposition: `attachment` with an ASCII fallback `filename` (FALLBACK, no supplier id)
 * and the UTF-8 name as RFC 6266 / 8187 `filename*` (percent-encoded by Symfony's HeaderUtils, so
 * no raw byte of the name reaches the header).
 */
final class CatalogDownloadName
{
    public const SUFFIX = 'كتالوج-mr ashraf.pdf';

    public const FALLBACK = 'mr-ashraf-catalog.pdf';

    public const MAX_NAME_GRAPHEMES = 80;

    public const MAX_NAME_BYTES = 200;

    public static function for(?string $supplierName): string
    {
        $name = self::sanitize((string) $supplierName);

        return $name === '' ? self::SUFFIX : $name.'-'.self::SUFFIX;
    }

    public static function contentDisposition(?string $supplierName): string
    {
        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, self::for($supplierName), self::FALLBACK);
    }

    public static function sanitize(string $name): string
    {
        $name = mb_scrub($name, 'UTF-8');
        // Controls (Cc: CR, LF, NUL, …), LRM / RLM / ALM, bidi embeddings / overrides / isolates,
        // line / paragraph separators, BOM / zero-width no-break space.
        $name = (string) preg_replace('/[\p{Cc}\x{200E}\x{200F}\x{061C}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{2028}\x{2029}\x{FEFF}]/u', ' ', $name);
        // Path separators and characters reserved by common filesystems.
        $name = (string) preg_replace('#[/\\\\:*?"<>|]#u', ' ', $name);
        $name = (string) preg_replace('/[\s\p{Z}]+/u', ' ', $name);
        $name = trim($name, ' .');

        preg_match_all('/\X/u', $name, $graphemes);
        $kept = '';
        foreach (array_slice($graphemes[0], 0, self::MAX_NAME_GRAPHEMES) as $grapheme) {
            if (strlen($kept.$grapheme) > self::MAX_NAME_BYTES) {
                break;
            }
            $kept .= $grapheme;
        }

        return trim($kept, ' .');
    }
}
