<?php

namespace App\Support\Catalog\Html;

use Carbon\CarbonImmutable;

/**
 * Display formatting for the catalog templates (catalog-templates/README.md §4, §6).
 */
final class CatalogFormatter
{
    /**
     * Latin digits with thousands separators; a whole amount drops ".00", a fractional amount keeps
     * both decimals ("25,000", "2,500.50"). Works on the decimal string — never rounded through
     * a float.
     */
    public static function price(string $decimal): string
    {
        [$whole, $fraction] = array_pad(explode('.', ltrim(trim($decimal), '+')), 2, '');
        $negative = str_starts_with($whole, '-');
        $whole = ltrim(ltrim($whole, '-'), '0') ?: '0';
        $fraction = substr(str_pad($fraction, 2, '0'), 0, 2);

        $formatted = strrev(implode(',', str_split(strrev($whole), 3)));

        return ($negative ? '-' : '').$formatted.($fraction === '00' ? '' : '.'.$fraction);
    }

    /**
     * The duration inside «عضو منذ …»: under one year «أقل من سنة», 1 «سنة», 2 «سنتين»,
     * 3–10 «N سنوات», 11 and more «N سنة».
     */
    public static function membership(int $years): string
    {
        return match (true) {
            $years < 1 => 'أقل من سنة',
            $years === 1 => 'سنة',
            $years === 2 => 'سنتين',
            $years <= 10 => "{$years} سنوات",
            default => "{$years} سنة",
        };
    }

    /** Page numbers and category indexes: "01", "02", … */
    public static function number(int $value): string
    {
        return str_pad((string) $value, 2, '0', STR_PAD_LEFT);
    }

    /** Catalog generation year on the cover, in the catalog timezone. */
    public static function year(CarbonImmutable $evaluatedAt): string
    {
        return (string) $evaluatedAt->setTimezone((string) config('mr_ashraf.catalog.timezone'))->year;
    }
}
