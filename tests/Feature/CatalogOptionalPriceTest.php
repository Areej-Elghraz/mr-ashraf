<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\CatalogSnapshot;
use App\Support\Catalog\CategorySection;
use App\Support\Catalog\Content\CatalogContentFingerprint;
use App\Support\Catalog\Html\CatalogHtmlBuilder;
use App\Support\Catalog\ImageRef;
use App\Support\Catalog\ProductData;
use App\Support\Catalog\SpecSlot;
use App\Support\Catalog\SupplierData;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Optional Product price in the catalog: a NULL or 0 price hides that product's price line (grid
 * card or Featured page) while every other product keeps its price; the content key follows the
 * shown price; and the nullable-price migration never changes or loses a stored value.
 */
class CatalogOptionalPriceTest extends TestCase
{
    use RefreshDatabase;

    private int $productId = 1;

    private CarbonImmutable $t;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        config(['mr_ashraf.catalog.enabled' => true]);
        $this->t = CarbonImmutable::parse('2026-06-10 12:00:00', 'UTC');
    }

    // ------------------------------------------------------------------ HTML (plan-level helpers)

    private function image(string $relative, int $w = 900, int $h = 700): ImageRef
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, crc32($relative) % 256, 90, 160));
        ob_start();
        imagejpeg($im, null, 85);
        Storage::disk('public')->put($relative, (string) ob_get_clean());
        $path = Storage::disk('public')->path($relative);
        clearstatcache(true, $path);

        return new ImageRef($relative, true, filesize($path), filemtime($path));
    }

    private function product(string $name, ?string $price, bool $featured = false): ProductData
    {
        $id = $this->productId++;

        return new ProductData($id, 1, $name, $price, $featured, [$this->image("product_images/p{$id}.jpg")], array_map(fn ($f) => new SpecSlot($f, null), SpecSlot::FIELDS));
    }

    private function html(array $products): DOMXPath
    {
        $supplier = new SupplierData(9, 'معرض النخبة', 'أحمد', 'وصف', true, '01012345678', '01012345679', 5, $this->image('suppliers/logos/logo.jpg', 300, 120), null);
        $snapshot = new CatalogSnapshot($this->t, $supplier, [new CategorySection(1, 'غرف المعيشة', $this->image('categories/1.jpg', 1200, 1600), $products)]);
        $html = app(CatalogHtmlBuilder::class)->build((new CatalogPlanner)->plan($snapshot))->html;

        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function cardPrices(DOMXPath $x): array
    {
        $prices = [];
        foreach ($x->query("//*[@class='product-card']") as $card) {
            $name = trim($x->query(".//*[contains(@class,'product-card__name')]", $card)->item(0)->textContent);
            $price = $x->query(".//*[contains(@class,'product-card__price')]", $card)->item(0);
            $prices[$name] = $price ? trim($price->textContent) : null;
        }

        return $prices;
    }

    public function test_a_grid_card_without_a_price_hides_only_its_price_line(): void
    {
        $x = $this->html([$this->product('بسعر', '22500.00'), $this->product('بدون سعر', null), $this->product('سعر آخر', '1000.50')]);

        $this->assertSame(['بسعر' => '22,500 ج.م', 'بدون سعر' => null, 'سعر آخر' => '1,000.50 ج.م'], $this->cardPrices($x));
        $this->assertSame(3, $x->query("//*[@class='product-card']")->length, 'the card itself (image, name) stays');
    }

    public function test_a_featured_page_without_a_price_hides_the_price_block_only(): void
    {
        $x = $this->html([$this->product('مميز بدون سعر', null, true), $this->product('مميز بسعر', '9500.00', true)]);

        $pages = iterator_to_array($x->query("//section[contains(@class,'featured')]"));
        $this->assertCount(2, $pages);

        $block = fn ($page) => $x->query(".//*[contains(@class,'featured__price-value')]", $page)->item(0);
        $title = fn ($page) => trim($x->query(".//*[contains(@class,'featured__title')]", $page)->item(0)->textContent);
        $byTitle = collect($pages)->keyBy($title);

        $this->assertNull($block($byTitle['مميز بدون سعر']));
        $this->assertSame(0, $x->query(".//*[contains(@class,'featured__price-label')]", $byTitle['مميز بدون سعر'])->length);
        $this->assertSame('9,500 جنيه', trim($block($byTitle['مميز بسعر'])->textContent));
        $this->assertSame(4, $x->query(".//*[contains(@class,'featured__spec ')] | .//*[@class='featured__spec']", $byTitle['مميز بدون سعر'])->length, 'spec cards unchanged');
    }

    public function test_no_unannounced_price_is_rendered_as_zero(): void
    {
        $x = $this->html([$this->product('أ', null), $this->product('ب', null, true)]);

        $this->assertSame(0, $x->query("//*[contains(@class,'product-card__price') or contains(@class,'featured__price')]")->length);
    }

    // ------------------------------------------------------------------ Snapshot + content key (database)

    private function file(string $directory): string
    {
        $path = $directory.'/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, 'img-'.$path);

        return $path;
    }

    /** A ready catalog: 8 products in one Parent; prices given per product (null = NULL). */
    private function catalog(array $prices): array
    {
        $supplier = Supplier::factory()->create([
            'name' => 'معرض', 'description' => 'وصف', 'logo' => $this->file('suppliers/logos'), 'created_at' => '2023-03-01 08:00:00',
        ]);
        $supplier->contacts()->create(['type' => 'phone', 'value' => '01000000000']);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => '01000000001']);
        $parent = Category::factory()->create(['name' => 'غرف', 'image' => $this->file('categories')]);

        $products = [];
        foreach ($prices as $i => $price) {
            $products[] = $product = Product::factory()->create([
                'supplier_id' => $supplier->id, 'category_id' => $parent->id, 'name' => "منتج {$i}",
                'created_at' => CarbonImmutable::parse('2026-01-01')->addDays($i),
            ] + ($i === 0 ? ['featured_from' => '2026-06-01 00:00:00', 'featured_until' => '2026-07-01 00:00:00'] : []));
            DB::table('products')->where('id', $product->id)->update(['price' => $price]);
            ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => true]);
        }

        return [$supplier, $products];
    }

    private function evaluate(Supplier $supplier): array
    {
        $result = app(CatalogReadiness::class)->evaluate($supplier->id, $this->t);
        $this->assertTrue($result->available, 'fixture catalog must be ready');
        $plan = app(CatalogPlanner::class)->plan($result->snapshot);

        return [$result->snapshot, app(CatalogContentFingerprint::class)->key($result->snapshot, $plan)->hash];
    }

    public function test_the_snapshot_maps_null_and_zero_to_no_price_and_keeps_real_prices(): void
    {
        [$supplier, $products] = $this->catalog([null, '0.00', '1500.00', '0.00', null, '2500.50', '300.00', null]);

        [$snapshot] = $this->evaluate($supplier);
        $prices = [];
        foreach ($snapshot->sections as $section) {
            foreach ($section->products as $product) {
                $prices[$product->id] = $product->price;
            }
        }

        $this->assertSame(
            [null, null, '1500.00', null, null, '2500.50', '300.00', null],
            array_map(fn ($p) => $prices[$p->id], $products)
        );
    }

    public function test_adding_changing_or_clearing_a_price_changes_the_content_key(): void
    {
        [$supplier, $products] = $this->catalog(array_fill(0, 8, '1000.00'));
        $grid = $products[3]->id;
        $featured = $products[0]->id;

        [, $start] = $this->evaluate($supplier);
        $seen = [$start];

        foreach ([[$grid, null], [$grid, '1000.00'], [$grid, '1200.00'], [$featured, null], [$featured, '700.00']] as [$id, $price]) {
            DB::table('products')->where('id', $id)->update(['price' => $price]);
            [, $hash] = $this->evaluate($supplier);
            $this->assertNotSame(end($seen), $hash, "price of {$id} -> ".var_export($price, true));
            $seen[] = $hash;
        }

        // Back to the start: identical key. NULL and 0 render the same, so they share one key.
        DB::table('products')->where('id', $featured)->update(['price' => '1000.00']);
        DB::table('products')->where('id', $grid)->update(['price' => '1000.00']);
        $this->assertSame($start, $this->evaluate($supplier)[1]);

        DB::table('products')->where('id', $grid)->update(['price' => null]);
        $null = $this->evaluate($supplier)[1];
        DB::table('products')->where('id', $grid)->update(['price' => '0.00']);
        $this->assertSame($null, $this->evaluate($supplier)[1]);
    }

    public function test_the_content_schema_was_bumped_for_the_new_price_normalization(): void
    {
        $this->assertSame(3, CatalogContentFingerprint::SCHEMA);
    }

    // ------------------------------------------------------------------ Migration

    private function migration(): object
    {
        return require database_path('migrations/2026_11_24_000000_make_price_nullable_on_products_table.php');
    }

    private function prices(): array
    {
        return DB::table('products')->orderBy('id')->pluck('price')->map(fn ($p) => $p === null ? null : number_format((float) $p, 2, '.', ''))->all();
    }

    public function test_the_column_is_a_nullable_decimal_after_migrating(): void
    {
        $column = collect(Schema::getColumns('products'))->firstWhere('name', 'price');

        $this->assertTrue($column['nullable']);
        $this->assertContains($column['default'], [null, 'NULL'], 'no default value (MariaDB reports the literal NULL)');
        // SQLite reports a bare "numeric" affinity; MariaDB / MySQL report the exact decimal(10,2).
        DB::getDriverName() === 'sqlite'
            ? $this->assertSame('numeric', strtolower($column['type']))
            : $this->assertSame('decimal(10,2)', strtolower($column['type']));
    }

    public function test_down_refuses_while_a_price_is_null_and_changes_nothing(): void
    {
        $this->catalog(['1000.00', null, '0.00', '250.75', '9.99', '1.00', '0.00', '42.00']);
        $before = $this->prices();

        try {
            $this->migration()->down();
            $this->fail('down() must refuse while a NULL price exists');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Nothing was changed', $e->getMessage());
        }

        $this->assertSame($before, $this->prices());
        $this->assertTrue(collect(Schema::getColumns('products'))->firstWhere('name', 'price')['nullable']);
    }

    public function test_down_then_up_round_trips_without_changing_any_value(): void
    {
        // No product_images rows: SQLite rebuilds the table to change a column, and inside the
        // test transaction its foreign-key pragma cannot be switched off. MariaDB / MySQL alter the
        // column in place (ALTER TABLE ... MODIFY), so child rows are irrelevant there.
        $supplier = Supplier::factory()->create();
        $category = Category::factory()->create();
        foreach (['1000.00', '0.00', '0.00', '250.75', '9.99', '1.00', '99999999.99', '42.00'] as $price) {
            $id = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id])->id;
            DB::table('products')->where('id', $id)->update(['price' => $price]);
        }
        $before = $this->prices();

        $this->migration()->down();
        $this->assertFalse(collect(Schema::getColumns('products'))->firstWhere('name', 'price')['nullable']);
        $this->assertSame($before, $this->prices());

        $this->migration()->up();
        $this->assertTrue(collect(Schema::getColumns('products'))->firstWhere('name', 'price')['nullable']);
        $this->assertSame($before, $this->prices(), 'every stored price (0 included) is preserved');
    }
}
