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
use App\Support\Catalog\Content\CatalogContentKey;
use App\Support\Catalog\ImageRef;
use App\Support\Catalog\ProductData;
use App\Support\Catalog\SpecSlot;
use App\Support\Catalog\SupplierData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * S5: the content key is deterministic, changes with every rendered value, image identity, page
 * structure, time-derived value and rendering dependency, and ignores everything not rendered.
 */
class CatalogContentKeyTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $t;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['mr_ashraf.catalog.enabled' => true]);
        $this->t = CarbonImmutable::parse('2026-06-10 12:00:00', 'UTC');
    }

    private function file(string $directory): string
    {
        $path = $directory.'/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, 'img-'.$path);

        return $path;
    }

    /** A ready catalog: 8 products in one Parent (one Featured with 3 images, one on a Child). */
    private function catalog(): array
    {
        $supplier = Supplier::factory()->create([
            'name' => 'معرض النخبة', 'manager' => 'أحمد', 'description' => 'وصف', 'is_verified' => false,
            'logo' => $this->file('suppliers/logos'), 'catalog_cover' => $this->file('suppliers/catalog_covers'),
            'created_at' => '2023-03-01 08:00:00',
        ]);
        $supplier->contacts()->create(['type' => 'phone', 'value' => '01000000000']);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => '01000000001']);
        $parent = Category::factory()->create(['name' => 'غرف', 'image' => $this->file('categories')]);
        $child = Category::factory()->create(['name' => 'فرعي', 'parent_id' => $parent->id]);

        $products = [];
        foreach (range(1, 8) as $i) {
            $products[] = $product = Product::factory()->create([
                'supplier_id' => $supplier->id, 'category_id' => $i === 8 ? $child->id : $parent->id,
                'name' => "منتج {$i}", 'price' => 1000 * $i, 'created_at' => CarbonImmutable::parse('2026-01-01')->addDays($i),
            ] + ($i === 1 ? ['featured_from' => '2026-06-01 00:00:00', 'featured_until' => '2026-07-01 00:00:00'] : []));
            foreach (range(1, $i === 1 ? 3 : 1) as $n) {
                ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => $n === 1]);
            }
        }

        return [$supplier, $parent, $child, $products];
    }

    private function key(Supplier $supplier, ?CarbonImmutable $at = null): CatalogContentKey
    {
        $result = app(CatalogReadiness::class)->evaluate($supplier->id, $at ?? $this->t);
        $this->assertTrue($result->available, implode(', ', $result->reasons));

        return app(CatalogContentFingerprint::class)->key($result->snapshot, app(CatalogPlanner::class)->plan($result->snapshot));
    }

    public function test_identical_content_gives_the_identical_key_at_any_time_without_a_boundary(): void
    {
        [$supplier] = $this->catalog();

        $key = $this->key($supplier);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key->hash);
        $this->assertSame(CatalogContentFingerprint::SCHEMA, $key->schema);
        $this->assertSame($supplier->id, $key->supplierId);
        $this->assertTrue($key->equals($this->key($supplier)));
        $this->assertTrue($key->equals($this->key($supplier, $this->t->addHours(5))), 'no request time in the key');
    }

    public function test_a_product_s_additional_images_are_not_rendered_so_they_do_not_change_the_key(): void
    {
        [$supplier, , , $products] = $this->catalog();
        $before = $this->key($supplier);

        ProductImage::create(['product_id' => $products[0]->id, 'path' => $this->file('product_images'), 'is_primary' => false]);

        $this->assertTrue($before->equals($this->key($supplier)));
    }

    public function test_every_rendered_value_and_image_identity_changes_the_key(): void
    {
        [$supplier, $parent, $child, $products] = $this->catalog();
        $featured = $products[0];
        $last = $this->key($supplier)->hash;
        $changes = [
            'supplier name' => fn () => $supplier->update(['name' => 'معرض آخر']),
            'manager' => fn () => $supplier->update(['manager' => 'محمود']),
            'description' => fn () => $supplier->update(['description' => 'وصف جديد']),
            'verified' => fn () => $supplier->update(['is_verified' => true]),
            'phone' => fn () => $supplier->contacts()->where('type', 'phone')->update(['value' => '01111111111']),
            'whatsapp' => fn () => $supplier->contacts()->where('type', 'whatsapp')->update(['value' => '01222222222']),
            'parent name' => fn () => $parent->update(['name' => 'غرف نوم']),
            'product name' => fn () => $products[3]->update(['name' => 'اسم جديد']),
            'price' => fn () => $products[3]->update(['price' => 4000.5]),
            'featured spec value' => fn () => $featured->update(['base_material' => 'Oak']),
            'featured spec visibility' => fn () => $featured->update(['size_visible' => false]),
            'product order' => fn () => $products[2]->forceFill(['created_at' => '2026-05-01 00:00:00'])->save(),
            'product added' => function () use ($supplier, $parent) {
                $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id]);
                ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => true]);
            },
            'grid image replaced at the same path (same size, mtime restored)' => function () use ($products) {
                $path = Storage::disk('public')->path($products[4]->images()->first()->path);
                [$size, $mtime] = [filesize($path), filemtime($path)];
                file_put_contents($path.'.new', str_repeat('z', $size));
                rename($path.'.new', $path);
                touch($path, $mtime);
            },
            'supplier logo file changed' => fn () => Storage::disk('public')->put($supplier->logo, 'a different, longer logo file'),
            'supplier logo path' => fn () => $supplier->update(['logo' => $this->file('suppliers/logos')]),
            'category image path (TOC and cover page)' => fn () => $parent->update(['image' => $this->file('categories')]),
            'featured cancelled' => fn () => $featured->update(['featured_cancelled_at' => '2026-06-05 00:00:00']),
            'rendering setting' => fn () => config(['mr_ashraf.catalog.images.jpeg_quality' => 90]),
        ];

        foreach ($changes as $label => $change) {
            $change();
            $supplier->refresh();
            $hash = $this->key($supplier)->hash;
            $this->assertNotSame($last, $hash, $label);
            $last = $hash;
        }
    }

    public function test_values_that_are_not_rendered_leave_the_key_unchanged(): void
    {
        [$supplier, $parent, $child, $products] = $this->catalog();
        $base = $this->key($supplier)->hash;

        $products[1]->update(['description' => 'وصف مختلف', 'pieces_count' => '9 قطع', 'manufacturing_origin_country' => 'Italy']);
        $products[0]->update(['pieces_count' => '7 قطع', 'color_visible' => true]); // Featured: pieces_count is not a card
        $child->update(['name' => 'فرعي جديد']);
        $supplier->update(['cover' => 'suppliers/covers/other.jpg']);
        $products[2]->touch();
        $other = Supplier::factory()->create();
        Product::factory()->create(['supplier_id' => $other->id, 'category_id' => $parent->id]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id, 'is_visible' => false]);
        config(['mr_ashraf.catalog.min_products' => 2, 'mr_ashraf.catalog.images.cache_max_bytes' => 1]);

        $this->assertSame($base, $this->key($supplier)->hash);
    }

    public function test_featured_membership_and_year_boundaries_change_the_key_exactly_at_valid_until(): void
    {
        [$supplier, , , $products] = $this->catalog();
        $products[1]->update(['featured_from' => '2026-06-10 15:00:00', 'featured_until' => '2026-06-20 10:00:00']);

        $before = $this->key($supplier);
        $this->assertEquals(CarbonImmutable::parse('2026-06-10 15:00:00', 'UTC'), $before->validUntil);
        $this->assertTrue($before->equals($this->key($supplier, $before->validUntil->subSecond())));
        $during = $this->key($supplier, $before->validUntil);
        $this->assertFalse($before->equals($during), 'the Featured start changes the catalog');
        $this->assertEquals(CarbonImmutable::parse('2026-06-20 10:00:01', 'UTC'), $during->validUntil);
        $this->assertTrue($during->equals($this->key($supplier, CarbonImmutable::parse('2026-06-20 10:00:00', 'UTC'))), 'featured_until is inclusive');
        $after = $this->key($supplier, $during->validUntil);
        $this->assertTrue($before->equals($after), 'the same content again gives the same key');

        // Membership anniversary (created 2023-03-01 08:00:00 UTC) and the Cairo year.
        $anniversary = $this->key($supplier, CarbonImmutable::parse('2027-02-28 12:00:00', 'UTC'));
        $this->assertEquals(CarbonImmutable::parse('2027-03-01 08:00:00', 'UTC'), $anniversary->validUntil);
        $this->assertFalse($anniversary->equals($this->key($supplier, $anniversary->validUntil)));

        $products[0]->update(['featured_until' => '2026-07-01 00:00:00']);
        $newYearEve = $this->key($supplier, CarbonImmutable::parse('2026-12-31 21:59:59', 'UTC'));
        $this->assertEquals(CarbonImmutable::parse('2026-12-31 22:00:00', 'UTC'), $newYearEve->validUntil, 'midnight in Cairo');
        $this->assertFalse($newYearEve->equals($this->key($supplier, $newYearEve->validUntil)), 'the cover year changes');
    }

    // ---------- canonical form on hand-built snapshots ----------

    private function ref(string $path, ?int $ctime = 3, ?int $inode = 4): ImageRef
    {
        return new ImageRef($path, true, 1, 2, $ctime, $inode);
    }

    private function snapshot(string $price = '25000.00', ?string $description = 'وصف', int $supplierId = 7, ?CarbonImmutable $validUntil = null, ?ImageRef $logo = null): CatalogSnapshot
    {
        $products = [];
        foreach (range(1, 8) as $i) {
            $products[] = new ProductData($i, 1, "منتج {$i}", $i === 1 ? $price : '100.00', $i === 2, [$this->ref("product_images/{$i}.jpg")], array_map(fn ($f) => new SpecSlot($f, $f === 'size' ? '120 سم' : null), SpecSlot::FIELDS));
        }
        $supplier = new SupplierData($supplierId, 'معرض', 'أحمد', $description, true, '0100', null, 3, $logo ?? $this->ref('suppliers/logos/l.jpg'), $this->ref('suppliers/catalog_covers/c.jpg'));

        return new CatalogSnapshot(CarbonImmutable::parse('2026-06-10 12:00:00', 'UTC'), $supplier, [new CategorySection(1, 'قسم', $this->ref('categories/1.jpg'), $products)], $validUntil);
    }

    private function hash(CatalogSnapshot $snapshot): string
    {
        return app(CatalogContentFingerprint::class)->key($snapshot, (new CatalogPlanner)->plan($snapshot))->hash;
    }

    public function test_canonical_form_normalizes_only_what_renders_identically(): void
    {
        $base = $this->hash($this->snapshot());

        $this->assertSame($base, $this->hash($this->snapshot(price: '25000.0')), 'same rendered price');
        $this->assertNotSame($base, $this->hash($this->snapshot(price: '25000.01')));
        $this->assertSame($this->hash($this->snapshot(description: null)), $this->hash($this->snapshot(description: '')), 'both hide the description');
        $this->assertNotSame($base, $this->hash($this->snapshot(supplierId: 8)), 'scoped by supplier');
        $this->assertSame($base, $this->hash($this->snapshot(validUntil: CarbonImmutable::parse('2030-01-01'))), 'validUntil is not hashed');
        $this->assertNotSame($base, $this->hash($this->snapshot(logo: $this->ref('suppliers/logos/l.jpg', ctime: 9))), 'ctime is part of the identity');
        $this->assertNotSame($base, $this->hash($this->snapshot(logo: $this->ref('suppliers/logos/l.jpg', inode: 9))), 'inode is part of the identity');
    }

    public function test_canonical_structure_is_deterministic_and_covers_every_page(): void
    {
        $snapshot = $this->snapshot();
        $plan = (new CatalogPlanner)->plan($snapshot);
        $fingerprint = app(CatalogContentFingerprint::class);
        $canonical = $fingerprint->canonical($plan);

        $this->assertSame(['schema', 'assets', 'supplier_id', 'year', 'supplier', 'pages'], array_keys($canonical));
        $this->assertSame('2026', $canonical['year']);
        $this->assertSame(['معرض', 'أحمد', 'وصف', true, '0100', null, 3, ['suppliers/logos/l.jpg', 1, 2, 3, 4], ['suppliers/catalog_covers/c.jpg', 1, 2, 3, 4]], $canonical['supplier']);
        $this->assertSame(['cover', 'toc', 'category_cover', 'products', 'featured', 'products', 'closing'], array_column($canonical['pages'], 0));
        $this->assertSame(range(1, 7), array_column($canonical['pages'], 1), 'page numbers');
        $this->assertSame(['منتج 1', '25,000', ['product_images/1.jpg', 1, 2, 3, 4]], $canonical['pages'][3][3][0], 'grid card: name, rendered price, image 1');
        $featured = $canonical['pages'][4];
        $this->assertSame(['featured', 5, 'منتج 2', '100', ['product_images/2.jpg', 1, 2, 3, 4]], array_slice($featured, 0, 5));
        $this->assertSame(['ruler', 'المقاس', '120 سم'], $featured[5][1], 'spec card: icon, label, text');
        $this->assertCount(4, $featured[5]);

        $json = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('منتج 1', $json, 'Arabic kept unescaped');
        $this->assertDoesNotMatchRegularExpression('/\d\.\d/', str_replace(['25,000'], '', preg_replace('/"[^"]*"/u', '""', $json)), 'no floats outside strings');
        $again = $this->snapshot();
        $this->assertSame($fingerprint->key($snapshot, $plan)->hash, $fingerprint->key($again, (new CatalogPlanner)->plan($again))->hash, 'equal snapshots, equal keys');
    }

    public function test_a_plan_from_another_snapshot_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(CatalogContentFingerprint::class)->key($this->snapshot(), (new CatalogPlanner)->plan($this->snapshot()));
    }
}
