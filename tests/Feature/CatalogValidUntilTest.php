<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Support\Catalog\CatalogSnapshot;
use App\Support\Catalog\CatalogSnapshotLoader;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * S5: CatalogSnapshot::$validUntil — the earliest time after T at which the rendered catalog changes
 * without a database write: Featured start (inclusive), the second after a Featured end
 * (featured_until is inclusive), the membership anniversary (exact instants, UTC) and 1 January
 * 00:00 Africa/Cairo.
 */
class CatalogValidUntilTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function file(string $directory): string
    {
        $path = $directory.'/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, 'img');

        return $path;
    }

    /** @param  list<array<string, mixed>>  $featured  one product per entry */
    private function supplier(string $createdAt, array $featured = []): Supplier
    {
        $supplier = Supplier::factory()->create(['logo' => $this->file('suppliers/logos'), 'catalog_cover' => $this->file('suppliers/catalog_covers'), 'created_at' => $createdAt]);
        $parent = Category::factory()->create(['image' => $this->file('categories'), 'catalog_cover' => $this->file('categories/catalog_covers')]);
        foreach ($featured ?: [[]] as $attributes) {
            $product = Product::factory()->create($attributes + ['supplier_id' => $supplier->id, 'category_id' => $parent->id]);
            ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => true]);
        }

        return $supplier;
    }

    private function load(Supplier $supplier, string $at): CatalogSnapshot
    {
        return app(CatalogSnapshotLoader::class)->load($supplier->id, CarbonImmutable::parse($at, 'UTC'));
    }

    private function assertValidUntil(string $expected, CatalogSnapshot $snapshot, string $message = ''): void
    {
        $this->assertSame($expected, $snapshot->validUntil?->utc()->format('Y-m-d H:i:s'), $message);
    }

    public function test_featured_start_and_end_boundaries(): void
    {
        $supplier = $this->supplier('2020-01-15 10:00:00', [
            ['featured_from' => '2026-06-10 15:00:00', 'featured_until' => '2026-06-12 09:30:00'],
        ]);

        $this->assertValidUntil('2026-06-10 15:00:00', $this->load($supplier, '2026-06-10 12:00:00'), 'start still ahead');
        $this->assertValidUntil('2026-06-10 15:00:00', $this->load($supplier, '2026-06-10 14:59:59'));
        $atStart = $this->load($supplier, '2026-06-10 15:00:00');
        $this->assertTrue($atStart->sections[0]->products[0]->isFeatured, 'featured from its start (inclusive)');
        $this->assertValidUntil('2026-06-12 09:30:01', $atStart, 'the second after the inclusive end');
        $atEnd = $this->load($supplier, '2026-06-12 09:30:00');
        $this->assertTrue($atEnd->sections[0]->products[0]->isFeatured);
        $this->assertValidUntil('2026-06-12 09:30:01', $atEnd);
        $after = $this->load($supplier, '2026-06-12 09:30:01');
        $this->assertFalse($after->sections[0]->products[0]->isFeatured);
        $this->assertValidUntil('2026-12-31 22:00:00', $after, 'next: the Cairo new year (before the anniversary)');
        $this->assertValidUntil('2027-01-15 10:00:00', $this->load($supplier, '2027-01-01 00:00:00'), 'then the membership anniversary');
    }

    public function test_cancelled_inverted_and_past_schedules_never_change_by_themselves_and_the_earliest_wins(): void
    {
        $supplier = $this->supplier('2020-01-15 10:00:00', [
            ['featured_from' => '2026-06-11 00:00:00', 'featured_until' => '2026-06-30 00:00:00', 'featured_cancelled_at' => '2026-06-01 00:00:00'],
            ['featured_from' => '2026-06-20 00:00:00', 'featured_until' => '2026-06-15 00:00:00'],
            ['featured_from' => '2026-05-01 00:00:00', 'featured_until' => '2026-05-31 00:00:00'],
            ['featured_from' => '2026-06-25 00:00:00', 'featured_until' => '2026-07-25 00:00:00'],
            ['featured_from' => '2026-06-01 00:00:00', 'featured_until' => '2026-06-18 23:59:59'],
        ]);

        $this->assertValidUntil('2026-06-19 00:00:00', $this->load($supplier, '2026-06-10 12:00:00'), 'end of the running one is the earliest');
        $this->assertValidUntil('2026-06-25 00:00:00', $this->load($supplier, '2026-06-19 00:00:00'));
    }

    public function test_hidden_or_other_suppliers_products_do_not_count(): void
    {
        $supplier = $this->supplier('2020-01-15 10:00:00');
        $parent = Category::factory()->create();
        Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id, 'is_visible' => false, 'featured_from' => '2026-06-11 00:00:00', 'featured_until' => '2026-06-30 00:00:00']);
        Product::factory()->create(['featured_from' => '2026-06-11 00:00:00', 'featured_until' => '2026-06-30 00:00:00']);

        $this->assertValidUntil('2026-12-31 22:00:00', $this->load($supplier, '2026-06-10 12:00:00'), 'only the Cairo new year is left');
    }

    public function test_membership_anniversaries_use_exact_utc_instants_including_29_february(): void
    {
        $supplier = $this->supplier('2023-10-19 23:30:00');

        $before = $this->load($supplier, '2026-10-19 23:29:59');
        $this->assertSame(2, $before->supplier->membershipYears);
        $this->assertValidUntil('2026-10-19 23:30:00', $before);
        $this->assertSame(3, $this->load($supplier, '2026-10-19 23:30:00')->supplier->membershipYears);

        $leap = $this->supplier('2024-02-29 12:00:00');
        $snapshot = $this->load($leap, '2025-02-28 13:00:00');
        $this->assertSame(0, $snapshot->supplier->membershipYears);
        $this->assertValidUntil('2025-03-01 12:00:00', $snapshot);
        $this->assertSame(0, $this->load($leap, '2025-03-01 11:59:59')->supplier->membershipYears);
        $this->assertSame(1, $this->load($leap, '2025-03-01 12:00:00')->supplier->membershipYears);
        $this->assertValidUntil('2025-12-31 22:00:00', $this->load($leap, '2025-03-01 12:00:00'), 'the Cairo new year comes first');
        $this->assertValidUntil('2026-03-01 12:00:00', $this->load($leap, '2026-02-01 00:00:00'), 'next non-leap anniversary');

        // The count is between instants: the same instants in Cairo time give the same years.
        $since = CarbonImmutable::parse('2023-10-19 23:30:00', 'UTC');
        foreach (['2026-10-19 23:29:59', '2026-10-19 23:30:00', '2026-04-24 21:59:59'] as $at) {
            $utc = CarbonImmutable::parse($at, 'UTC');
            $this->assertSame(
                CatalogSnapshotLoader::membershipYears($since, $utc),
                CatalogSnapshotLoader::membershipYears($since->setTimezone('Africa/Cairo'), $utc->setTimezone('Africa/Cairo')),
                $at,
            );
        }
    }

    public function test_the_cover_year_changes_at_midnight_in_cairo(): void
    {
        $supplier = $this->supplier('2020-06-15 10:00:00');

        $this->assertValidUntil('2026-12-31 22:00:00', $this->load($supplier, '2026-12-31 21:59:59'), 'Cairo is UTC+2 in winter');
        $this->assertValidUntil('2027-06-15 10:00:00', $this->load($supplier, '2026-12-31 22:00:00'));

        config(['mr_ashraf.catalog.timezone' => 'UTC']);
        $this->assertValidUntil('2027-01-01 00:00:00', $this->load($supplier, '2026-12-31 21:59:59'), 'follows the configured catalog timezone');
    }

    public function test_valid_until_is_always_after_t_and_never_part_of_the_snapshot_data(): void
    {
        $supplier = $this->supplier('2020-01-15 10:00:00', [['featured_from' => '2026-06-10 12:00:00', 'featured_until' => '2026-06-10 12:00:00']]);

        $snapshot = $this->load($supplier, '2026-06-10 12:00:00');
        $this->assertTrue($snapshot->sections[0]->products[0]->isFeatured, 'a one-second schedule');
        $this->assertValidUntil('2026-06-10 12:00:01', $snapshot);
        $this->assertTrue($snapshot->validUntil->gt($snapshot->evaluatedAt));
    }
}
