<?php

namespace App\Support\Catalog;

use App\Support\Catalog\Plan\FeaturedSpecCard;
use LogicException;

/**
 * The four approved Featured specification cards (catalog-templates/html/featured.html), in fixed
 * order. Each card shows the product value (non-null and visible, SpecSlot) or, alone, its own
 * approved fallback. Slot 3 also changes its icon: drop for a colour, shield for the fallback.
 */
final class FeaturedSpecSlots
{
    /**
     * field => [icon, label] when the value is shown, and [icon, label, text] for the fallback.
     *
     * @var array<string, array{value: array{0: string, 1: string}, fallback: array{0: string, 1: string, 2: string}}>
     */
    public const CARDS = [
        'base_material' => ['value' => ['leaf', 'الخامة الأساسية'], 'fallback' => ['leaf', 'خامة طبيعية', 'متانة تدوم لسنوات']],
        'size' => ['value' => ['ruler', 'المقاس'], 'fallback' => ['ruler', 'مقاسات متعددة', 'لتناسب مساحتك']],
        'color' => ['value' => ['drop', 'اللون'], 'fallback' => ['shield', 'ضمان على التصنيع', 'جودة نضمنها لك']],
        'style_pattern' => ['value' => ['star', 'النمط'], 'fallback' => ['star', 'تشطيبات فاخرة', 'تفاصيل تصنع الفرق']],
    ];

    /**
     * @param  list<SpecSlot>  $slots  exactly four, in SpecSlot::FIELDS order (CatalogSnapshotLoader)
     * @return list<FeaturedSpecCard>
     */
    public static function cards(array $slots): array
    {
        if (array_map(fn (SpecSlot $slot) => $slot->field, $slots) !== SpecSlot::FIELDS) {
            throw new LogicException('Featured spec slots must be exactly: '.implode(', ', SpecSlot::FIELDS).'.');
        }

        $cards = [];
        foreach ($slots as $i => $slot) {
            $card = self::CARDS[$slot->field];
            $cards[] = $slot->usesFallback()
                ? new FeaturedSpecCard($i + 1, $slot->field, $card['fallback'][0], $card['fallback'][1], $card['fallback'][2], true)
                : new FeaturedSpecCard($i + 1, $slot->field, $card['value'][0], $card['value'][1], $slot->value, false);
        }

        return $cards;
    }
}
