<?php

namespace Tests\Feature;

use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogSnapshot;
use App\Support\Catalog\CategorySection;
use App\Support\Catalog\Html\CatalogAssets;
use App\Support\Catalog\Html\CatalogHtml;
use App\Support\Catalog\Html\CatalogHtmlBuilder;
use App\Support\Catalog\Html\CatalogPayloadTooLargeException;
use App\Support\Catalog\ImageRef;
use App\Support\Catalog\Images\ImagePreparationException;
use App\Support\Catalog\Plan\CatalogPlan;
use App\Support\Catalog\ProductData;
use App\Support\Catalog\SpecSlot;
use App\Support\Catalog\SupplierData;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogHtmlBuilderTest extends TestCase
{
    private int $productId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
    }

    private function image(string $relative, int $w = 900, int $h = 700, bool $corrupt = false): ImageRef
    {
        if ($corrupt) {
            Storage::disk('public')->put($relative, random_bytes(300));
        } else {
            $im = imagecreatetruecolor($w, $h);
            imagefill($im, 0, 0, imagecolorallocate($im, crc32($relative) % 256, 90, 160));
            ob_start();
            imagejpeg($im, null, 85);
            Storage::disk('public')->put($relative, (string) ob_get_clean());
        }
        $path = Storage::disk('public')->path($relative);
        clearstatcache(true, $path);

        return new ImageRef($relative, true, filesize($path), filemtime($path));
    }

    private function product(string $name = 'كنبة', bool $featured = false, int $images = 1, array $specs = [], string $price = '22500.00'): ProductData
    {
        $id = $this->productId++;
        $refs = array_map(fn ($i) => $this->image("product_images/p{$id}-{$i}.jpg"), range(1, $images));

        return new ProductData($id, 1, $name, $price, $featured, $refs, array_map(fn ($f) => new SpecSlot($f, $specs[$f] ?? null), SpecSlot::FIELDS));
    }

    private function supplier(array $overrides = []): SupplierData
    {
        $values = $overrides + [
            'name' => 'معرض النخبة للأثاث', 'manager' => 'أحمد أشرف', 'description' => 'وصف المورد', 'verified' => true,
            'phone' => '01012345678', 'whatsapp' => '+201012345678', 'years' => 5,
        ];

        return new SupplierData(9, $values['name'], $values['manager'], $values['description'], $values['verified'], $values['phone'], $values['whatsapp'], $values['years'], $this->image('suppliers/logos/logo.jpg', 300, 120), $this->image('suppliers/catalog_covers/cover.jpg', 1200, 1600));
    }

    /** @param  list<ProductData>  $products */
    private function section(int $id, array $products, string $name = 'غرف المعيشة'): CategorySection
    {
        return new CategorySection($id, $name, $this->image("categories/{$id}.jpg", 1200, 1600), $products);
    }

    private function plan(array $sections, ?SupplierData $supplier = null, string $at = '2026-10-19 12:00:00'): CatalogPlan
    {
        return (new CatalogPlanner)->plan(new CatalogSnapshot(CarbonImmutable::parse($at, 'UTC'), $supplier ?? $this->supplier(), $sections));
    }

    private function build(CatalogPlan $plan): CatalogHtml
    {
        return app(CatalogHtmlBuilder::class)->build($plan);
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function texts(DOMXPath $x, string $class, ?\DOMNode $in = null): array
    {
        $nodes = $x->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]", $in ?? $x->document);

        return array_map(fn ($n) => trim($n->textContent), iterator_to_array($nodes));
    }

    public function test_every_plan_page_renders_its_template_in_order_with_page_numbers(): void
    {
        $plan = $this->plan([
            $this->section(1, [$this->product(), $this->product(), $this->product(), $this->product(), $this->product('مميز', true, 5)]),
            $this->section(2, [$this->product('واحد')], 'غرف النوم'),
        ]);

        $result = $this->build($plan);
        $x = $this->xpath($result->html);
        $sections = iterator_to_array($x->query('//section'));

        $this->assertCount($plan->pageCount(), $sections);
        $this->assertSame($plan->pageCount(), $result->pageCount);
        $classes = array_map(fn ($s) => str_replace('catalog-page ', '', $s->getAttribute('class')), $sections);
        $this->assertSame(['cover bleed', 'toc', 'cat-cover bleed', 'products', 'featured', 'cat-cover bleed', 'products', 'closing'], $classes);
        $this->assertSame(['02', '03', '04', '05', '06', '07', '08'], $this->texts($x, 'catalog-footer__page'));
        $this->assertSame(['01', '02'], $this->texts($x, 'toc-row__num'));
        $this->assertSame(['01', '02'], $this->texts($x, 'cat-cover__num'));
        $this->assertSame(['غرف المعيشة', 'غرف النوم'], $this->texts($x, 'toc-row__name'));
        $this->assertCount(8, array_filter($this->texts($x, 'catalog-header__title'), fn ($t) => $t === 'معرض النخبة للأثاث'));
        $this->assertStringStartsWith("<!DOCTYPE html>\n<html lang=\"ar\" dir=\"rtl\">", ltrim(preg_replace('/^\{\{--.*?--\}\}\s*/s', '', $result->html)));
    }

    public function test_grid_pages_render_one_to_four_cards_with_formatted_prices(): void
    {
        $prices = ['22500.00', '2500.50', '99999999.99', '1000.00'];
        foreach (range(1, 4) as $count) {
            $products = array_map(fn ($i) => $this->product("منتج {$i}", false, 1, [], $prices[$i]), range(0, $count - 1));
            $x = $this->xpath($this->build($this->plan([$this->section(1, $products)]))->html);

            $this->assertSame($count, $x->query("//*[@class='product-card']")->length);
            $this->assertSame(array_slice(['22,500 ج.م', '2,500.50 ج.م', '99,999,999.99 ج.م', '1,000 ج.م'], 0, $count), $this->texts($x, 'product-card__price'));
        }
    }

    public function test_featured_pages_with_one_to_five_images_and_fallback_cards(): void
    {
        foreach (range(1, 5) as $images) {
            $product = $this->product('غرفة نوم', true, $images, ['base_material' => 'خشب زان', 'color' => null], '25000.00');
            $x = $this->xpath($this->build($this->plan([$this->section(1, [$product])]))->html);

            $this->assertSame(1, $x->query("//*[@class='featured__hero']/img")->length);
            // The page shows the hero only; the product's other images are not rendered here.
            $this->assertSame(0, $x->query("//*[@class='featured__gallery']")->length, "{$images} images");
            $this->assertSame(0, $x->query("//*[@class='featured__shot']")->length);
            $this->assertSame(1, $x->query("//*[contains(@class,'featured__main')]/*[@class='featured__hero']/following-sibling::*[@class='featured__info']/following-sibling::*[@class='featured__specs']")->length);
            $this->assertSame(['25,000 جنيه'], $this->texts($x, 'featured__price-value'));
            $this->assertSame(['الخامة الأساسية', 'مقاسات متعددة', 'ضمان على التصنيع', 'تشطيبات فاخرة'], $this->texts($x, 'featured__spec__label'));
            $this->assertSame(['خشب زان', 'لتناسب مساحتك', 'جودة نضمنها لك', 'تفاصيل تصنع الفرق'], $this->texts($x, 'featured__spec__value'));
        }
    }

    public function test_spec_icons_are_the_approved_template_svgs(): void
    {
        $template = file_get_contents(base_path('catalog-templates/html/featured.html'));
        foreach (['leaf', 'ruler', 'drop', 'shield', 'star'] as $icon) {
            $svg = trim(view('catalog.partials.spec-icon', ['icon' => $icon])->render());
            $this->assertNotSame('', $svg);
            $this->assertStringContainsString($svg, $template, $icon);
        }
    }

    public function test_text_is_escaped_and_arabic_is_preserved(): void
    {
        $supplier = $this->supplier(['name' => 'معرض <script>alert(1)</script> & "نخبة"', 'manager' => "O'Neil <b>"]);
        $plan = $this->plan([$this->section(1, [$this->product('كنبة <img src=x onerror=alert(1)>')], 'قسم "خاص"')], $supplier);

        $html = $this->build($plan)->html;

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $x = $this->xpath($html);
        $this->assertSame('معرض <script>alert(1)</script> & "نخبة"', $this->texts($x, 'catalog-header__title')[0]);
        $this->assertSame('كنبة <img src=x onerror=alert(1)>', $this->texts($x, 'product-card__name')[0]);
        $this->assertSame('قسم "خاص"', $this->texts($x, 'cat-cover__title')[0]);
    }

    public function test_closing_page_membership_optional_values_and_verified_badge(): void
    {
        foreach ([[0, 'أقل من سنة'], [1, 'سنة'], [2, 'سنتين'], [7, '7 سنوات'], [12, '12 سنة']] as [$years, $text]) {
            $x = $this->xpath($this->build($this->plan([$this->section(1, [$this->product()])], $this->supplier(['years' => $years])))->html);
            $this->assertSame(["عضو منذ {$text} · تحت إدارة أحمد أشرف"], $this->texts($x, 'about__meta'));
        }

        $x = $this->xpath($this->build($this->plan([$this->section(1, [$this->product()])], $this->supplier(['description' => null, 'whatsapp' => null, 'verified' => false])))->html);
        $this->assertSame(0, $x->query("//*[@class='about__desc']")->length);
        $this->assertSame(['01012345678'], $this->texts($x, 'contact__value'));
        $this->assertSame(0, $x->query("//*[@class='about__verified']")->length);

        $x = $this->xpath($this->build($this->plan([$this->section(1, [$this->product()])]))->html);
        $this->assertSame(['وصف المورد'], $this->texts($x, 'about__desc'));
        $this->assertSame(['01012345678', '+201012345678'], $this->texts($x, 'contact__value'));
        $this->assertSame(1, $x->query("//*[@class='about__verified']")->length);
    }

    public function test_supplier_cover_is_the_custom_cover_or_the_default_asset(): void
    {
        $default = 'data:image/webp;base64,'.base64_encode((string) file_get_contents(base_path('catalog-templates/'.CatalogAssets::DEFAULT_SUPPLIER_COVER)));
        $coverStyle = fn (string $html) => $this->xpath($html)->query("//section[contains(@class, 'cover') and not(contains(@class, 'cat-cover'))]//*[contains(@class, 'bleed__bg')]")->item(0)->getAttribute('style');

        // No custom cover => the approved default, embedded unchanged.
        $base = $this->supplier();
        $withoutCover = new SupplierData($base->id, $base->name, $base->manager, $base->description, $base->isVerified, $base->phone, $base->whatsapp, $base->membershipYears, $base->logo, null);
        $html = $this->build($this->plan([$this->section(1, [$this->product()])], $withoutCover))->html;
        $this->assertStringContainsString($default, $coverStyle($html));

        // A custom cover => that image (prepared like every other image), never the default.
        $html = $this->build($this->plan([$this->section(1, [$this->product()])]))->html;
        $this->assertStringContainsString('data:image/jpeg;base64,', $coverStyle($html));
        $this->assertStringNotContainsString($default, $html);
    }

    public function test_category_cover_page_uses_the_category_image(): void
    {
        $section = $this->section(7, [$this->product()], 'غرف النوم');
        $html = $this->build($this->plan([$section]))->html;
        $x = $this->xpath($html);

        $style = $x->query("//section[contains(@class, 'cat-cover')]//*[contains(@class, 'bleed__bg')]")->item(0)->getAttribute('style');
        $this->assertStringContainsString('data:image/jpeg;base64,', $style);
        $this->assertSame(['غرف النوم'], $this->texts($x, 'cat-cover__title'));
        // The same image also feeds the TOC thumbnail.
        $this->assertCount(1, $x->query("//*[contains(@class, 'toc-row__thumb')]//img"));
    }

    public function test_a_missing_default_cover_asset_stops_the_build(): void
    {
        $this->app->instance(CatalogAssets::class, new class extends CatalogAssets
        {
            public function root(): string
            {
                $root = sys_get_temp_dir().'/catalog-assets-'.getmypid();
                if (! is_dir($root)) {
                    // Copy the design files except the default cover.
                    foreach (['css/catalog.css', 'css/print.css', 'assets/images/logo.png', ...array_map(fn ($f) => 'assets/fonts/'.basename($f), glob(base_path('catalog-templates/assets/fonts/*')))] as $file) {
                        @mkdir(dirname("{$root}/{$file}"), 0775, true);
                        copy(base_path("catalog-templates/{$file}"), "{$root}/{$file}");
                    }
                }

                return $root;
            }
        });

        $base = $this->supplier();
        $withoutCover = new SupplierData($base->id, $base->name, $base->manager, $base->description, $base->isVerified, $base->phone, $base->whatsapp, $base->membershipYears, $base->logo, null);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Missing catalog design file: assets/images/default-supplier-cover.webp');
        $this->build($this->plan([$this->section(1, [$this->product()])], $withoutCover));
    }

    public function test_cover_title_is_the_supplier_name_and_long_names_step_down(): void
    {
        $title = function (string $name): array {
            $x = $this->xpath($this->build($this->plan([$this->section(1, [$this->product()])], $this->supplier(['name' => $name])))->html);
            $node = $x->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' cover__title ')]")->item(0);

            return [trim($node->textContent), trim($node->getAttribute('class'))];
        };

        $this->assertSame(['كتالوج معرض النخبة', 'cover__title'], $title('معرض النخبة'));
        $this->assertSame(['كتالوج معرض النخبة للأثاث المنزلي', 'cover__title cover__title--long'], $title('معرض النخبة للأثاث المنزلي'));
        $long = str_repeat('ب', 50);
        $this->assertSame(["كتالوج {$long}", 'cover__title cover__title--xlong'], $title($long));
    }

    public function test_cover_year_uses_the_catalog_timezone(): void
    {
        $year = fn (string $at) => $this->texts($this->xpath($this->build($this->plan([$this->section(1, [$this->product()])], null, $at))->html), 'cover__year')[0];

        $this->assertSame('2026', $year('2026-12-31 21:59:59')); // 23:59:59 in Cairo
        $this->assertSame('2027', $year('2026-12-31 22:00:00')); // 00:00 in Cairo
    }

    public function test_the_platform_logo_is_embedded_once_and_shown_in_every_page_header(): void
    {
        $plan = $this->plan([
            $this->section(1, [$this->product(), $this->product(), $this->product(), $this->product(), $this->product(), $this->product('مميز', true, 3)]),
            $this->section(2, [$this->product('واحد')], 'غرف النوم'),
        ]);

        $html = $this->build($plan)->html;
        $x = $this->xpath($html);
        $logo = app(CatalogAssets::class)->logoDataUri();

        // One copy for the whole document (it was repeated per page: ~62 KB x pages).
        $this->assertSame(1, substr_count($html, $logo));
        $this->assertStringContainsString(".catalog-header__logo { background: url('{$logo}') center / 100% 100% no-repeat; }", $html);
        // Every page header shows it through that rule; no per-page logo image.
        $headers = $x->query("//header[@class='catalog-header']");
        $this->assertSame($plan->pageCount(), $headers->length);
        foreach ($headers as $header) {
            $this->assertSame(1, $x->query(".//span[@class='catalog-header__logo'][@role='img'][@aria-label='Mr Ashraf']", $header)->length);
            $this->assertSame(0, $x->query(".//img[contains(@class, 'catalog-header__logo')]", $header)->length);
        }
    }

    public function test_images_and_fonts_are_embedded_and_nothing_external_is_referenced(): void
    {
        $html = $this->build($this->plan([$this->section(1, [$this->product(), $this->product('مميز', true, 3)])]))->html;
        $x = $this->xpath($html);

        foreach ($x->query('//img/@src') as $src) {
            $this->assertMatchesRegularExpression('#^data:image/(jpeg|png);base64,[A-Za-z0-9+/]+=*$#', $src->value);
        }
        foreach ($x->query("//*[@class='bleed__bg']/@style") as $style) {
            $this->assertMatchesRegularExpression("#^background-image: url\\('data:image/jpeg;base64,[A-Za-z0-9+/]+=*'\\)$#", $style->value);
        }
        $this->assertSame(4, substr_count($html, "url('data:font/"));
        $this->assertDoesNotMatchRegularExpression('#(src|href)="https?://#', $html);
        $this->assertStringNotContainsString("url('../assets/fonts", $html);
        $this->assertStringNotContainsString('fonts.googleapis', $html);
        // The committed CSS keeps its two preview background rules; every .bleed__bg overrides them
        // inline, so the preview files are never requested.
        $this->assertSame(2, substr_count($html, "url('../assets/images/preview/"));
        $this->assertSame($x->query("//*[@class='bleed__bg']")->length, $x->query("//*[@class='bleed__bg'][starts-with(@style, 'background-image: url(')]")->length);
    }

    public function test_build_is_deterministic_query_free_and_leaves_originals_untouched(): void
    {
        $plan = $this->plan([$this->section(1, [$this->product(), $this->product('مميز', true, 4)])]);
        $originals = collect(Storage::disk('public')->allFiles())->mapWithKeys(fn ($f) => [$f => hash_file('sha256', Storage::disk('public')->path($f))]);

        DB::enableQueryLog();
        $first = $this->build($plan);
        $second = $this->build($plan);
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($first->html, $second->html);
        $this->assertSame($originals->all(), collect(Storage::disk('public')->allFiles())->mapWithKeys(fn ($f) => [$f => hash_file('sha256', Storage::disk('public')->path($f))])->all());
    }

    public function test_mandatory_image_failures_stop_the_build(): void
    {
        $product = $this->product();
        // The category image is the TOC thumbnail AND the cover page: unusable => no catalog.
        $broken = new CategorySection(1, 'قسم', $this->image('categories/broken.jpg', corrupt: true), [$product]);

        try {
            $this->build($this->plan([$broken]));
            $this->fail('a broken category image must stop the build');
        } catch (ImagePreparationException $e) {
            $this->assertSame(ImagePreparationException::UNREADABLE, $e->reason);
        }

        $missing = new CategorySection(1, 'قسم', null, [$this->product()]);
        try {
            $this->build($this->plan([$missing]));
            $this->fail('a missing category image must stop the build');
        } catch (ImagePreparationException $e) {
            $this->assertSame(ImagePreparationException::MISSING, $e->reason);
        }
    }

    public function test_only_the_hero_is_prepared_so_extra_product_images_cannot_fail_the_build(): void
    {
        $id = $this->productId++;
        $images = [$this->image("product_images/h{$id}.jpg"), $this->image("product_images/g{$id}-1.jpg", corrupt: true)];
        $product = new ProductData($id, 1, 'مميز', '1000.00', true, $images, array_map(fn ($f) => new SpecSlot($f, null), SpecSlot::FIELDS));

        $result = $this->build($this->plan([$this->section(1, [$product])]));

        $this->assertSame([], $result->warnings);
        $this->assertSame(0, $this->xpath($result->html)->query("//*[@class='featured__shot']")->length);
    }

    public function test_html_payload_limit_is_enforced(): void
    {
        config(['mr_ashraf.catalog.max_html_bytes' => 200_000]);

        $this->expectException(CatalogPayloadTooLargeException::class);
        $this->build($this->plan([$this->section(1, [$this->product()])]));
    }
}
