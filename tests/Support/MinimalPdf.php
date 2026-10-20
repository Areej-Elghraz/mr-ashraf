<?php

namespace Tests\Support;

/**
 * Builds small, structurally valid PDFs (classic cross-reference table with exact offsets) for
 * parser tests. Pages have no content stream; only the structure is under test.
 */
final class MinimalPdf
{
    public const A4 = [595.28, 841.89];

    public const CHROME_A4 = [594.96, 841.92];

    /**
     * @param  list<array{media?: array{0: float, 1: float}|null, crop?: array{0: float, 1: float, 2: float, 3: float}, rotate?: int|float}>  $pages
     * @param  array{count?: int, inherited_media?: array{0: float, 1: float}, encrypt?: bool}  $options
     */
    public static function build(array $pages, array $options = []): string
    {
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
        $kids = [];
        foreach (array_values($pages) as $i => $page) {
            $number = 3 + $i;
            $kids[] = "{$number} 0 R";
            $media = array_key_exists('media', $page) ? $page['media'] : self::A4;
            $objects[$number] = '<< /Type /Page /Parent 2 0 R'
                .($media !== null ? ' /MediaBox '.self::box([0, 0, $media[0], $media[1]]) : '')
                .(isset($page['crop']) ? ' /CropBox '.self::box($page['crop']) : '')
                .(isset($page['rotate']) ? ' /Rotate '.$page['rotate'] : '')
                .' >>';
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.($options['count'] ?? count($pages))
            .(isset($options['inherited_media']) ? ' /MediaBox '.self::box([0, 0, ...$options['inherited_media']]) : '')
            .' >>';
        ksort($objects);

        $trailer = '';
        if ($options['encrypt'] ?? false) {
            $encrypt = max(array_keys($objects)) + 1;
            $objects[$encrypt] = '<< /Filter /Standard /V 1 /R 2 /O <'.str_repeat('00', 32).'> /U <'.str_repeat('00', 32).'> /P -4 >>';
            $trailer = " /Encrypt {$encrypt} 0 R /ID [<".str_repeat('ab', 16).'> <'.str_repeat('ab', 16).'>]';
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $dictionary) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$dictionary}\nendobj\n";
        }

        $xref = strlen($pdf);
        $size = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($number = 1; $number < $size; $number++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }

        return $pdf."trailer\n<< /Size {$size} /Root 1 0 R{$trailer} >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** n A4 pages. */
    public static function pages(int $count, array $size = self::A4): string
    {
        return self::build(array_fill(0, $count, ['media' => $size]));
    }

    /** A PDF 1.5 whose startxref points to a cross-reference STREAM (object-stream compression). */
    public static function withCrossReferenceStream(): string
    {
        $pdf = "%PDF-1.5\n";
        $offsets = [];
        foreach ([1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', 3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] >>'] as $number => $dictionary) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$dictionary}\nendobj\n";
        }
        $rows = "\x00\x00\x00\xff";
        foreach ($offsets as $offset) {
            $rows .= "\x01".pack('n', $offset)."\x00";
        }
        $xref = strlen($pdf);
        $rows .= "\x01".pack('n', $xref)."\x00";

        return $pdf."4 0 obj\n<< /Type /XRef /Size 5 /W [1 2 1] /Root 1 0 R /Length ".strlen($rows)." >>\nstream\n{$rows}\nendstream\nendobj\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** @param array{0: float|int, 1: float|int, 2: float|int, 3: float|int} $box */
    private static function box(array $box): string
    {
        return '['.implode(' ', array_map(fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'), $box)).']';
    }
}
