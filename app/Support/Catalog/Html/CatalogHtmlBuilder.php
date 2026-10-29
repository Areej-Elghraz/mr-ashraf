<?php

namespace App\Support\Catalog\Html;

use App\Support\Catalog\ImageRef;
use App\Support\Catalog\Images\CatalogImagePreparer;
use App\Support\Catalog\Images\ImagePreparationException;
use App\Support\Catalog\Images\ImageRole;
use App\Support\Catalog\Plan\CatalogPage;
use App\Support\Catalog\Plan\CatalogPlan;
use App\Support\Catalog\Plan\CategoryCoverPage;
use App\Support\Catalog\Plan\ClosingPage;
use App\Support\Catalog\Plan\CoverPage;
use App\Support\Catalog\Plan\FeaturedProductPage;
use App\Support\Catalog\Plan\ProductGridPage;
use App\Support\Catalog\Plan\TocPage;
use LogicException;

/**
 * Assembles the catalog HTML from a CatalogPlan with the approved design (committed CSS and
 * fonts, Blade copies of the six templates). No database access.
 *
 * Two passes keep peak memory low: (1) every image of the plan is prepared first — decoding
 * happens while little memory is in use, and a mandatory image that cannot be prepared fails the
 * build before any HTML exists; (2) pages are rendered one at a time and appended, reading each
 * derivative back from the cache (a page's image bytes are released before the next page).
 * Every image is mandatory (covers, TOC images, product image 1, hero, supplier logo): one that
 * cannot be prepared throws ImagePreparationException.
 */
class CatalogHtmlBuilder
{
    private const DATA_URI = '#^data:image/(jpeg|png);base64,[A-Za-z0-9+/]+=*$#';

    private int $images = 0;

    public function __construct(
        private readonly CatalogAssets $assets,
        private readonly CatalogImagePreparer $preparer,
    ) {}

    public function build(CatalogPlan $plan): CatalogHtml
    {
        $this->images = 0;
        $limit = (int) config('mr_ashraf.catalog.max_html_bytes');

        $this->prepareAll($plan);

        $shared = [
            'supplier' => $plan->supplier,
            'supplierName' => $plan->supplier->name,
            'year' => CatalogFormatter::year($plan->evaluatedAt),
        ];

        $html = view('catalog.partials.document-start', [
            'css' => $this->assets->css(),
            // Embedded once; every page header reuses it through the .catalog-header__logo rule.
            'logo' => $this->assets->logoDataUri(),
            'title' => 'كتالوج منتجات '.$plan->supplier->name,
        ])->render();

        foreach ($plan->pages as $page) {
            [$view, $images] = $this->pageData($page, $plan);
            $html .= view('catalog.pages.'.$view, $shared + ['page' => $page, 'images' => $images])->render();
            unset($images);

            if (strlen($html) > $limit) {
                throw new CatalogPayloadTooLargeException('Catalog HTML exceeds '.$limit.' bytes at page '.$page->number.'.');
            }
        }

        $html .= "</body>\n</html>\n";

        return new CatalogHtml($html, $plan->pageCount(), $this->images, []);
    }

    /** Pass 1: prepare (and cache) every image. Nothing is kept. */
    private function prepareAll(CatalogPlan $plan): void
    {
        foreach ($plan->pages as $page) {
            match (true) {
                // No custom Supplier cover => the default asset (embedded as-is, nothing to prepare).
                $page instanceof CoverPage => $page->catalogCover === null ? null : $this->warm($page->catalogCover, ImageRole::Cover, 'supplier.catalog_cover'),
                $page instanceof TocPage => array_map(fn ($e) => $this->warm($e->image, ImageRole::TocThumb, "category.{$e->categoryId}.image"), $page->entries),
                $page instanceof CategoryCoverPage => $this->warm($page->image, ImageRole::Cover, "category.{$page->categoryId}.image"),
                $page instanceof ProductGridPage => array_map(fn ($p) => $this->warm($p->image, ImageRole::GridCard, "product.{$p->id}.image.1"), $page->products),
                $page instanceof FeaturedProductPage => $this->warm($page->product->hero, ImageRole::FeaturedHero, "product.{$page->product->id}.image.1"),
                $page instanceof ClosingPage => $this->warm($plan->supplier->logo, ImageRole::SupplierLogo, 'supplier.logo'),
                default => throw new LogicException('Unknown catalog page: '.$page::class),
            };
        }
    }

    private function warm(?ImageRef $ref, ImageRole $role, string $context): null
    {
        if ($ref === null) {
            throw new ImagePreparationException(ImagePreparationException::MISSING, $context);
        }
        $this->preparer->prepare($ref, $role);

        return null;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function pageData(CatalogPage $page, CatalogPlan $plan): array
    {
        return match (true) {
            $page instanceof CoverPage => ['cover', ['cover' => $page->catalogCover === null
                ? $this->assets->defaultSupplierCoverDataUri()
                : $this->mandatory($page->catalogCover, ImageRole::Cover, 'supplier.catalog_cover')]],
            $page instanceof TocPage => ['toc', ['entries' => array_map(
                fn ($entry) => $this->mandatory($entry->image, ImageRole::TocThumb, "category.{$entry->categoryId}.image"),
                $page->entries,
            )]],
            $page instanceof CategoryCoverPage => ['category_cover', ['cover' => $this->mandatory($page->image, ImageRole::Cover, "category.{$page->categoryId}.image")]],
            $page instanceof ProductGridPage => ['products', ['products' => array_map(
                fn ($product) => $this->mandatory($product->image, ImageRole::GridCard, "product.{$product->id}.image.1"),
                $page->products,
            )]],
            $page instanceof FeaturedProductPage => ['featured', [
                'hero' => $this->mandatory($page->product->hero, ImageRole::FeaturedHero, "product.{$page->product->id}.image.1"),
            ]],
            $page instanceof ClosingPage => ['closing', ['logo' => $this->mandatory($plan->supplier->logo, ImageRole::SupplierLogo, 'supplier.logo')]],
            default => throw new LogicException('Unknown catalog page: '.$page::class),
        };
    }

    private function mandatory(?ImageRef $ref, ImageRole $role, string $context): string
    {
        if ($ref === null) {
            throw new ImagePreparationException(ImagePreparationException::MISSING, $context);
        }

        return $this->uri($ref, $role);
    }

    private function uri(ImageRef $ref, ImageRole $role): string
    {
        $uri = $this->preparer->prepare($ref, $role)->dataUri();
        if (! preg_match(self::DATA_URI, $uri)) {
            throw new LogicException('Unexpected image data URI.');
        }
        $this->images++;

        return $uri;
    }
}
