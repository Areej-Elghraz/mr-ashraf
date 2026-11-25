<?php

namespace App\Support\Catalog\Content;

use App\Support\Catalog\CatalogSnapshot;
use App\Support\Catalog\Html\CatalogFormatter;
use App\Support\Catalog\ImageRef;
use App\Support\Catalog\Plan\CatalogPage;
use App\Support\Catalog\Plan\CatalogPlan;
use App\Support\Catalog\Plan\CategoryCoverPage;
use App\Support\Catalog\Plan\ClosingPage;
use App\Support\Catalog\Plan\CoverPage;
use App\Support\Catalog\Plan\FeaturedProductPage;
use App\Support\Catalog\Plan\FeaturedSpecCard;
use App\Support\Catalog\Plan\GridProduct;
use App\Support\Catalog\Plan\ProductGridPage;
use App\Support\Catalog\Plan\TocEntry;
use App\Support\Catalog\Plan\TocPage;
use InvalidArgumentException;
use LogicException;

/**
 * Deterministic content key of a catalog: everything the rendered PDF depends on, taken from the
 * page plan (CatalogPlanner — exactly what the templates render, in document order) plus the
 * asset fingerprint (design files, views, code, settings, versions). Pure: no database, no clock.
 *
 * Canonical form (schema 1): nested lists in document order with a fixed field order, encoded as
 * JSON without floats (UTF-8 unescaped). Normalization:
 * - prices: the rendered string (CatalogFormatter::price), never a float; null when the price is
 *   not announced (schema 3; the template hides that product's price line);
 * - strings: byte-for-byte, no trimming or Unicode normalization (any difference may render
 *   differently: invalidating is the safe side);
 * - description / phone / whatsapp: null and '' are one value (the template hides both);
 * - time: only derived, rendered values — the Cairo cover year and the membership years; never T;
 * - images: [path, size, mtime, ctime, inode] (null when absent); the position gives the role;
 * - ids: only the supplier id (scope); product / category ids are not rendered.
 *
 * Bump SCHEMA whenever this structure or a normalization rule changes.
 */
class CatalogContentFingerprint
{
    public const SCHEMA = 3;

    public function __construct(private readonly CatalogAssetFingerprint $assets) {}

    public function key(CatalogSnapshot $snapshot, CatalogPlan $plan): CatalogContentKey
    {
        if (! $plan->evaluatedAt->equalTo($snapshot->evaluatedAt) || $plan->supplier !== $snapshot->supplier) {
            throw new InvalidArgumentException('The plan was not built from this snapshot.');
        }

        $json = json_encode($this->canonical($plan), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new CatalogContentKey(
            $plan->supplier->id,
            self::SCHEMA,
            hash('sha256', "mr-ashraf-catalog\0".self::SCHEMA."\0".$json),
            $snapshot->validUntil,
        );
    }

    /** @return array<string, mixed> */
    public function canonical(CatalogPlan $plan): array
    {
        $supplier = $plan->supplier;

        return [
            'schema' => self::SCHEMA,
            'assets' => $this->assets->hash(),
            'supplier_id' => $supplier->id,
            'year' => CatalogFormatter::year($plan->evaluatedAt),
            'supplier' => [
                $supplier->name,
                $supplier->manager,
                $this->optional($supplier->description),
                $supplier->isVerified,
                $this->optional($supplier->phone),
                $this->optional($supplier->whatsapp),
                $supplier->membershipYears,
                $this->image($supplier->logo),
                $this->image($supplier->catalogCover),
            ],
            'pages' => array_map(fn (CatalogPage $page) => $this->page($page), $plan->pages),
        ];
    }

    /** @return list<mixed> */
    private function page(CatalogPage $page): array
    {
        return match (true) {
            $page instanceof CoverPage => ['cover', $page->number, $this->image($page->catalogCover)],
            $page instanceof TocPage => ['toc', $page->number, array_map(
                fn (TocEntry $entry) => [$entry->index, $entry->name, $this->image($entry->image)],
                $page->entries,
            )],
            $page instanceof CategoryCoverPage => ['category_cover', $page->number, $page->index, $page->name, $this->image($page->image)],
            $page instanceof ProductGridPage => ['products', $page->number, $page->categoryName, array_map(
                fn (GridProduct $product) => [$product->name, $this->price($product->price), $this->image($product->image)],
                $page->products,
            )],
            $page instanceof FeaturedProductPage => [
                'featured', $page->number,
                $page->product->name,
                $this->price($page->product->price),
                $this->image($page->product->hero),
                array_map(fn (FeaturedSpecCard $card) => [$card->icon, $card->label, $card->text], $page->product->specCards),
            ],
            $page instanceof ClosingPage => ['closing', $page->number],
            default => throw new LogicException('Unknown catalog page: '.$page::class),
        };
    }

    /** @return list<int|string|null>|null */
    private function image(?ImageRef $image): ?array
    {
        if ($image === null) {
            return null;
        }

        return [$image->path, $image->size, $image->lastModified, $image->ctime, $image->inode];
    }

    /** The rendered price, or null when it is not announced (the price line is hidden). */
    private function price(?string $price): ?string
    {
        return $price === null ? null : CatalogFormatter::price($price);
    }

    private function optional(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $value;
    }
}
