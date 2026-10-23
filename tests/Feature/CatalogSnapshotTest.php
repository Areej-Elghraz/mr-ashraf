<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\CatalogReadinessResult;
use App\Support\Catalog\CatalogSnapshot;
use App\Support\Catalog\CatalogSnapshotLoader;
use App\Support\Catalog\Plan\CategoryCoverPage;
use App\Support\Catalog\SpecSlot;
use Carbon\CarbonImmutable;
use Error;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * S2: CatalogReadiness and the immutable CatalogSnapshot (CatalogSnapshotLoader).
 */
class CatalogSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $t;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['mr_ashraf.catalog.enabled' => true]);
        $this->t = CarbonImmutable::parse('2026-10-19 12:00:00');
    }

    private function file(string $directory): string
    {
        $path = $directory.'/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, 'img-'.$path);

        return $path;
    }

    private function supplier(array $attributes = []): Supplier
    {
        $supplier = Supplier::factory()->create($attributes + [
            'name' => 'معرض النخبة',
            'logo' => $this->file('suppliers/logos'),
            'catalog_cover' => $this->file('suppliers/catalog_covers'),
        ]);
        $supplier->contacts()->create(['type' => 'phone', 'value' => '01000000000']);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => '01000000001']);

        return $supplier;
    }

    private function parent(array $attributes = []): Category
    {
        return Category::factory()->create($attributes + [
            'image' => $this->file('categories'),
        ]);
    }

    private function child(Category $parent, array $attributes = []): Category
    {
        return Category::factory()->create($attributes + ['parent_id' => $parent->id]);
    }

    private function product(Supplier $supplier, Category $category, array $attributes = [], int $images = 1): Product
    {
        $product = Product::factory()->create($attributes + ['supplier_id' => $supplier->id, 'category_id' => $category->id]);
        for ($i = 0; $i < $images; $i++) {
            ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => $i === 0]);
        }

        return $product;
    }

    /** @return list<Product> */
    private function products(Supplier $supplier, Category $category, int $count, array $attributes = []): array
    {
        return array_map(fn () => $this->product($supplier, $category, $attributes), range(1, $count));
    }

    private function readiness(Supplier $supplier): CatalogReadinessResult
    {
        return app(CatalogReadiness::class)->evaluate($supplier->id, $this->t);
    }

    private function load(Supplier $supplier, ?CarbonImmutable $at = null): CatalogSnapshot
    {
        return app(CatalogSnapshotLoader::class)->load($supplier->id, $at ?? $this->t);
    }

    // ---------- readiness ----------

    public function test_eight_eligible_products_are_required(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $this->products($supplier, $parent, 7);

        $result = $this->readiness($supplier);
        $this->assertFalse($result->available);
        $this->assertSame([CatalogReadinessResult::NOT_ENOUGH_PRODUCTS], $result->reasons);
        $this->assertSame(7, $result->eligibleProductsCount);
        $this->assertSame(8, $result->minProducts);

        // Products of a Child count towards the same Supplier total.
        $this->product($supplier, $this->child($parent));

        $result = $this->readiness($supplier);
        $this->assertTrue($result->available);
        $this->assertSame([], $result->reasons);
        $this->assertSame(8, $result->eligibleProductsCount);
        $this->assertInstanceOf(CatalogSnapshot::class, $result->snapshot);
    }

    public function test_only_publicly_eligible_products_count(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $this->products($supplier, $parent, 7);

        $this->product($supplier, $parent, ['is_visible' => false]);
        $this->product($supplier, $parent)->delete();
        $this->product($supplier, $this->parent(['is_visible' => false]));
        $hiddenParent = $this->parent(['is_visible' => false]);
        $this->product($supplier, $this->child($hiddenParent));
        $this->product($supplier, $this->child($parent, ['is_visible' => false]));
        // Another Supplier's products never count.
        $this->products($this->supplier(), $parent, 3);

        $result = $this->readiness($supplier);
        $this->assertSame(7, $result->eligibleProductsCount);
        $this->assertContains(CatalogReadinessResult::NOT_ENOUGH_PRODUCTS, $result->reasons);
    }

    public function test_disabled_feature_or_unavailable_supplier_is_not_ready(): void
    {
        $supplier = $this->supplier();
        $this->products($supplier, $this->parent(), 8);

        config(['mr_ashraf.catalog.enabled' => false]);
        DB::enableQueryLog();
        $result = $this->readiness($supplier);
        $this->assertSame([CatalogReadinessResult::DISABLED], $result->reasons);
        $this->assertNull($result->snapshot);
        $this->assertSame([], DB::getQueryLog(), 'a disabled catalog reads nothing');
        DB::disableQueryLog();

        config(['mr_ashraf.catalog.enabled' => true]);
        $this->assertTrue($this->readiness($supplier)->available);

        $supplier->update(['is_visible' => false]);
        $this->assertSame([CatalogReadinessResult::SUPPLIER_UNAVAILABLE], $this->readiness($supplier)->reasons);

        $supplier->update(['is_visible' => true]);
        $supplier->delete();
        $this->assertSame([CatalogReadinessResult::SUPPLIER_UNAVAILABLE], $this->readiness($supplier)->reasons);
        $this->assertSame([CatalogReadinessResult::SUPPLIER_UNAVAILABLE], app(CatalogReadiness::class)->evaluate(999999, $this->t)->reasons);
    }

    public function test_no_custom_supplier_cover_is_ready_and_parent_images_are_the_category_covers(): void
    {
        // No custom Supplier cover: the default cover asset is used, never a readiness blocker.
        $supplier = $this->supplier(['catalog_cover' => null]);
        $parent = $this->parent(['name' => 'غرف النوم']);
        $other = $this->parent();
        $this->products($supplier, $parent, 4);
        // Products on a Child map to its Parent; the Parent image is the section image.
        $this->products($supplier, $this->child($other), 4);

        $result = $this->readiness($supplier);
        $this->assertTrue($result->available, implode(', ', $result->reasons));
        $this->assertNull($result->snapshot->supplier->catalogCover);
        $this->assertEqualsCanonicalizing([$parent->image, $other->image], array_map(fn ($section) => $section->image->path, $result->snapshot->sections));

        $plan = app(CatalogPlanner::class)->plan($result->snapshot);
        $coverPages = array_values(array_filter($plan->pages, fn ($page) => $page instanceof CategoryCoverPage));
        $this->assertCount(2, $coverPages);
        foreach ($coverPages as $page) {
            $this->assertSame($page->categoryId === $parent->id ? $parent->image : $other->image, $page->image->path);
        }
    }

    public function test_missing_image_files(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $products = $this->products($supplier, $parent, 8);
        $this->assertTrue($this->readiness($supplier)->available);

        $disk = Storage::disk('public');
        $disk->delete([$supplier->logo, $parent->image]);
        $productImage = $products[2]->images()->first()->path;
        $disk->delete($productImage);
        $products[5]->images()->delete();

        $result = $this->readiness($supplier);
        $this->assertSame([CatalogReadinessResult::MISSING_IMAGE_FILES], $result->reasons);
        $this->assertEqualsCanonicalizing([
            ['context' => 'supplier.logo', 'path' => $supplier->logo],
            ['context' => "category.{$parent->id}.image", 'path' => $parent->image],
            ['context' => "product.{$products[2]->id}.image.1", 'path' => $productImage],
            ['context' => "product.{$products[5]->id}.image.1", 'path' => ''],
        ], $result->missingFiles);

        // A required image that is not set at all.
        $other = $this->supplier(['logo' => null]);
        $otherParent = $this->parent(['image' => null]);
        $this->products($other, $otherParent, 8);
        $this->assertEqualsCanonicalizing([
            ['context' => 'supplier.logo', 'path' => ''],
            ['context' => "category.{$otherParent->id}.image", 'path' => ''],
        ], $this->readiness($other)->missingFiles);
    }

    // ---------- snapshot structure ----------

    public function test_child_products_are_grouped_under_their_parent_in_count_then_id_order(): void
    {
        $supplier = $this->supplier();
        $small = $this->parent(['name' => 'صغير']);
        $big = $this->parent(['name' => 'كبير']);
        $tieA = $this->parent(['name' => 'تعادل أ']);
        $tieB = $this->parent(['name' => 'تعادل ب']);

        $this->products($supplier, $small, 1);
        $this->products($supplier, $big, 2);
        $this->products($supplier, $this->child($big), 3);
        $this->products($supplier, $this->child($big), 1);
        $this->products($supplier, $tieB, 2);
        $this->products($supplier, $this->child($tieA), 2);

        $snapshot = $this->load($supplier);

        $this->assertSame([$big->id, $tieA->id, $tieB->id, $small->id], array_map(fn ($s) => $s->categoryId, $snapshot->sections));
        $this->assertSame([6, 2, 2, 1], array_map(fn ($s) => $s->productsCount(), $snapshot->sections));
        $this->assertSame('كبير', $snapshot->sections[0]->name);
        $this->assertSame(11, $snapshot->productsCount());

        $allCategoryIds = Category::query()->pluck('id')->all();
        foreach ($snapshot->sections as $section) {
            $this->assertNull(Category::find($section->categoryId)->parent_id, 'sections are Parent Categories only');
        }
        $this->assertNotEmpty($allCategoryIds);
    }

    public function test_products_are_ordered_by_created_at_desc_then_id_desc(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $old = $this->product($supplier, $parent, ['created_at' => '2026-01-01 10:00:00']);
        $sameA = $this->product($supplier, $this->child($parent), ['created_at' => '2026-05-01 10:00:00']);
        $sameB = $this->product($supplier, $parent, ['created_at' => '2026-05-01 10:00:00']);
        $new = $this->product($supplier, $parent, ['created_at' => '2026-09-01 10:00:00']);

        $ids = array_map(fn ($p) => $p->id, $this->load($supplier)->sections[0]->products);

        $this->assertSame([$new->id, $sameB->id, $sameA->id, $old->id], $ids);
    }

    public function test_featured_status_is_evaluated_at_t(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $t = $this->t;
        $startsAtT = $this->product($supplier, $parent, ['featured_from' => $t, 'featured_until' => $t->addDay()]);
        $endsAtT = $this->product($supplier, $parent, ['featured_from' => $t->subDay(), 'featured_until' => $t]);
        $ended = $this->product($supplier, $parent, ['featured_from' => $t->subDays(3), 'featured_until' => $t->subSecond()]);
        $future = $this->product($supplier, $parent, ['featured_from' => $t->addSecond(), 'featured_until' => $t->addDay()]);
        $cancelled = $this->product($supplier, $parent, ['featured_from' => $t->subDay(), 'featured_until' => $t->addDay(), 'featured_cancelled_at' => $t->subHour()]);
        $plain = $this->product($supplier, $parent);

        // The wall clock is irrelevant: only T decides.
        $this->travelTo($t->addYear());
        $snapshot = $this->load($supplier, $t);

        $featured = [];
        foreach ($snapshot->sections[0]->products as $product) {
            $featured[$product->id] = $product->isFeatured;
        }
        $expected = [
            $startsAtT->id => true, $endsAtT->id => true, $ended->id => false,
            $future->id => false, $cancelled->id => false, $plain->id => false,
        ];
        ksort($expected);
        ksort($featured);
        $this->assertSame($expected, $featured);
        $this->assertSame(2, $snapshot->featuredCount());
        $this->assertSame($t->toIso8601String(), $snapshot->evaluatedAt->toIso8601String());

        // Same rows, a later T: the schedule has ended.
        $this->assertSame(0, $this->load($supplier, $t->addDays(2))->featuredCount());
    }

    public function test_t_is_normalized_to_whole_seconds_like_the_featured_listing(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $t = CarbonImmutable::parse('2026-10-19 12:00:00.400');
        $endsThisSecond = $this->product($supplier, $parent, ['featured_from' => '2026-10-18 12:00:00', 'featured_until' => '2026-10-19 12:00:00']);
        $startsThisSecond = $this->product($supplier, $parent, ['featured_from' => '2026-10-19 12:00:00', 'featured_until' => '2026-10-20 12:00:00']);
        $startsNextSecond = $this->product($supplier, $parent, ['featured_from' => '2026-10-19 12:00:01', 'featured_until' => '2026-10-20 12:00:00']);
        $endedLastSecond = $this->product($supplier, $parent, ['featured_from' => '2026-10-18 12:00:00', 'featured_until' => '2026-10-19 11:59:59']);

        $snapshot = $this->load($supplier, $t);

        $this->assertSame('2026-10-19 12:00:00.000000', $snapshot->evaluatedAt->format('Y-m-d H:i:s.u'));
        $featured = [];
        foreach ($snapshot->sections[0]->products as $product) {
            if ($product->isFeatured) {
                $featured[] = $product->id;
            }
        }
        sort($featured);
        $this->assertSame([$endsThisSecond->id, $startsThisSecond->id], $featured);
        $this->assertNotContains($startsNextSecond->id, $featured);
        $this->assertNotContains($endedLastSecond->id, $featured);

        // Same set as the Featured listing scope at the whole-second reference time.
        $listing = Product::query()->featured($t->timestamp)->orderBy('id')->pluck('id')->all();
        $this->assertSame($listing, $featured);
    }

    public function test_missing_optional_gallery_images_are_skipped_and_replaced_by_the_next_ones(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $this->products($supplier, $parent, 7);
        $featured = $this->product($supplier, $parent, ['featured_from' => $this->t->subDay(), 'featured_until' => $this->t->addDay()], 7);
        $paths = $featured->images()->orderByDesc('is_primary')->orderBy('id')->pluck('path')->all();
        Storage::disk('public')->delete([$paths[1], $paths[3]]);
        $recordsBefore = ProductImage::query()->orderBy('id')->get(['id', 'path', 'is_primary'])->toArray();

        $result = $this->readiness($supplier);

        $this->assertTrue($result->available);
        $this->assertSame([], $result->reasons);
        $this->assertSame([], $result->missingFiles);
        $this->assertSame([
            ['context' => "product.{$featured->id}.gallery", 'path' => $paths[1]],
            ['context' => "product.{$featured->id}.gallery", 'path' => $paths[3]],
        ], $result->warnings);

        $product = collect($result->snapshot->sections[0]->products)->firstWhere('id', $featured->id);
        // Hero, then the next usable images in order, filling up to 5 in total.
        $this->assertSame([$paths[0], $paths[2], $paths[4], $paths[5], $paths[6]], array_map(fn ($image) => $image->path, $product->images));
        $this->assertSame([$paths[1], $paths[3]], $product->skippedGalleryImages);
        foreach ($product->images as $image) {
            $this->assertTrue($image->exists);
        }

        // Nothing was changed: records and remaining files are intact.
        $this->assertSame($recordsBefore, ProductImage::query()->orderBy('id')->get(['id', 'path', 'is_primary'])->toArray());
        foreach ([$paths[0], $paths[2], $paths[4], $paths[5], $paths[6]] as $path) {
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_featured_product_without_any_usable_gallery_image_keeps_only_its_hero(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $this->products($supplier, $parent, 6);
        $window = ['featured_from' => $this->t->subDay(), 'featured_until' => $this->t->addDay()];
        $noUsableGallery = $this->product($supplier, $parent, $window, 3);
        $single = $this->product($supplier, $parent, $window, 1);
        $paths = $noUsableGallery->images()->orderByDesc('is_primary')->orderBy('id')->pluck('path')->all();
        Storage::disk('public')->delete([$paths[1], $paths[2]]);

        $result = $this->readiness($supplier);
        $products = collect($result->snapshot->sections[0]->products)->keyBy('id');

        $this->assertTrue($result->available);
        $this->assertSame([$paths[0]], array_map(fn ($image) => $image->path, $products[$noUsableGallery->id]->images));
        $this->assertCount(2, $result->warnings);
        $this->assertCount(1, $products[$single->id]->images);
        $this->assertSame([], $products[$single->id]->skippedGalleryImages);
    }

    public function test_a_missing_featured_hero_still_blocks_the_catalog(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $this->products($supplier, $parent, 7);
        $featured = $this->product($supplier, $parent, ['featured_from' => $this->t->subDay(), 'featured_until' => $this->t->addDay()], 3);
        $paths = $featured->images()->orderByDesc('is_primary')->orderBy('id')->pluck('path')->all();
        Storage::disk('public')->delete($paths[0]);

        $result = $this->readiness($supplier);

        $this->assertFalse($result->available);
        $this->assertSame([CatalogReadinessResult::MISSING_IMAGE_FILES], $result->reasons);
        $this->assertSame([['context' => "product.{$featured->id}.image.1", 'path' => $paths[0]]], $result->missingFiles);
        $this->assertSame([], $result->warnings);
    }

    public function test_featured_images_are_primary_first_then_id_asc_max_five_and_ordinary_products_keep_one(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $featured = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id, 'featured_from' => $this->t->subDay(), 'featured_until' => $this->t->addDay()]);
        $paths = [];
        foreach (range(0, 6) as $i) {
            // The primary image is the 4th one created (not the lowest id).
            $image = ProductImage::create(['product_id' => $featured->id, 'path' => $this->file('product_images'), 'is_primary' => $i === 3]);
            $paths[$image->id] = $image->path;
        }
        $ordinary = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id]);
        $first = ProductImage::create(['product_id' => $ordinary->id, 'path' => $this->file('product_images'), 'is_primary' => false]);
        $primary = ProductImage::create(['product_id' => $ordinary->id, 'path' => $this->file('product_images'), 'is_primary' => true]);

        $products = collect($this->load($supplier)->sections[0]->products)->keyBy('id');

        $ids = array_keys($paths);
        $expected = [$paths[$ids[3]], $paths[$ids[0]], $paths[$ids[1]], $paths[$ids[2]], $paths[$ids[4]]];
        $this->assertSame($expected, array_map(fn ($image) => $image->path, $products[$featured->id]->images));
        $this->assertSame([$primary->path], array_map(fn ($image) => $image->path, $products[$ordinary->id]->images));
        $this->assertNotSame($first->path, $products[$ordinary->id]->images[0]->path);

        $image = $products[$featured->id]->images[0];
        $this->assertTrue($image->exists);
        $this->assertSame(Storage::disk('public')->size($image->path), $image->size);
        $this->assertSame(Storage::disk('public')->lastModified($image->path), $image->lastModified);
    }

    public function test_spec_slots_are_four_fixed_cards_with_per_card_fallback(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $product = $this->product($supplier, $parent, [
            'base_material' => 'خشب زان', 'base_material_visible' => true,
            'size' => '240 × 180 سم', 'size_visible' => false,
            'color' => null, 'color_visible' => true,
            'style_pattern' => 'مودرن', 'style_pattern_visible' => true,
            'pieces_count' => '3 قطع', 'manufacturing_origin_country' => 'مصر',
        ]);

        $slots = $this->load($supplier)->sections[0]->products[0]->specSlots;

        $this->assertSame(SpecSlot::FIELDS, array_map(fn ($slot) => $slot->field, $slots));
        $this->assertSame(['خشب زان', null, null, 'مودرن'], array_map(fn ($slot) => $slot->value, $slots));
        $this->assertSame([false, true, true, false], array_map(fn ($slot) => $slot->usesFallback(), $slots));
        $this->assertSame($product->id, $this->load($supplier)->sections[0]->products[0]->id);
    }

    public function test_supplier_data_is_materialized_at_t(): void
    {
        $supplier = $this->supplier(['manager' => 'أحمد', 'is_verified' => false]);
        $supplier->forceFill(['created_at' => $this->t->subYears(2)->subDay()])->saveQuietly();
        $product = $this->product($supplier, $this->parent(), ['price' => 2500.5]);

        $snapshot = $this->load($supplier);
        $data = $snapshot->supplier;

        $this->assertSame([$supplier->id, 'معرض النخبة', 'أحمد', false, '01000000000', '01000000001', 2], [$data->id, $data->name, $data->manager, $data->isVerified, $data->phone, $data->whatsapp, $data->membershipYears]);
        $this->assertSame($supplier->catalog_cover, $data->catalogCover->path);
        $this->assertSame('2500.50', $snapshot->sections[0]->products[0]->price);
        $this->assertSame($product->category_id, $snapshot->sections[0]->products[0]->categoryId);

        // Under one year => 0 ("أقل من سنة" in the template); a created_at after T => 0, never negative.
        $this->assertSame(0, $this->load($supplier, $this->t->subYears(2)->addMonths(6))->supplier->membershipYears);
        $this->assertSame(0, $this->load($supplier, $this->t->subYears(3))->supplier->membershipYears);
    }

    // ---------- consistency, immutability, efficiency ----------

    public function test_snapshot_is_immutable_and_model_free(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $products = $this->products($supplier, $parent, 3);

        $snapshot = $this->load($supplier);
        $before = serialize($snapshot);

        // Later admin changes never alter an already loaded snapshot...
        $products[0]->update(['name' => 'اسم جديد', 'price' => 1]);
        $supplier->update(['name' => 'اسم مورد جديد']);
        $parent->update(['name' => 'قسم']);
        $products[1]->images()->delete();
        $this->assertSame($before, serialize($snapshot));

        // ...a new load sees them.
        $fresh = $this->load($supplier);
        $this->assertSame('اسم مورد جديد', $fresh->supplier->name);
        $this->assertSame('قسم', $fresh->sections[0]->name);
        $this->assertNotEquals($snapshot, $fresh);

        // Readonly DTOs.
        foreach ([fn () => $snapshot->supplier->name = 'x', fn () => $snapshot->sections[0]->products = [], fn () => $snapshot->sections[0]->products[0]->images[0]->path = 'x'] as $mutate) {
            try {
                $mutate();
                $this->fail('snapshot must be immutable');
            } catch (Error $e) {
                $this->assertStringContainsString('readonly', $e->getMessage());
            }
        }

        // No Eloquent model (or any non-DTO object besides the time) anywhere inside.
        $walk = function ($value) use (&$walk) {
            if ($value instanceof Model) {
                $this->fail('snapshot contains a model: '.$value::class);
            }
            if (is_object($value) && ! $value instanceof CarbonImmutable) {
                $this->assertStringStartsWith('App\\Support\\Catalog\\', $value::class);
                foreach (get_object_vars($value) as $property) {
                    $walk($property);
                }
            }
            if (is_array($value)) {
                array_walk($value, $walk);
            }
        };
        $walk($snapshot);
    }

    public function test_image_identities_come_from_one_stat_with_ctime_and_inode(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $this->products($supplier, $parent, 8);

        foreach ($this->load($supplier)->images() as $context => $image) {
            $stat = stat(realpath(Storage::disk('public')->path($image->path)));
            $this->assertTrue($image->exists && $image->pathIsValid, $context);
            $this->assertSame([$stat['size'], $stat['mtime'], $stat['ctime'], $stat['ino']], [$image->size, $image->lastModified, $image->ctime, $image->inode], $context);
        }
    }

    public function test_repeated_loads_at_the_same_t_are_identical(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $this->products($supplier, $parent, 4, ['created_at' => '2026-05-01 10:00:00']);
        $this->products($supplier, $this->child($this->parent()), 4, ['created_at' => '2026-05-01 10:00:00']);

        $this->assertEquals($this->load($supplier), $this->load($supplier));
        $this->assertSame(serialize($this->load($supplier)), serialize($this->load($supplier)));
    }

    public function test_all_reads_run_in_one_transaction_with_a_fixed_number_of_queries(): void
    {
        $supplier = $this->supplier();
        $parent = $this->parent();
        $this->products($supplier, $parent, 8, ['featured_from' => $this->t->subDay(), 'featured_until' => $this->t->addDay()]);

        $count = function () use ($supplier): array {
            $events = [];
            Event::listen(TransactionBeginning::class, function () use (&$events) {
                $events[] = 'begin';
            });
            Event::listen(TransactionCommitted::class, function () use (&$events) {
                $events[] = 'commit';
            });
            DB::listen(function ($query) use (&$events) {
                $events[] = 'query';
            });
            $this->load($supplier);

            return $events;
        };

        $small = $count();
        $this->assertSame('begin', $small[0]);
        $this->assertSame('commit', end($small));
        $queries = count(array_filter($small, fn ($e) => $e === 'query'));
        $this->assertLessThanOrEqual(5, $queries, 'supplier, contacts, products, categories, images');

        // 5x the products, more categories and images: same number of queries.
        $this->products($supplier, $this->child($parent), 15, ['featured_from' => $this->t->subDay(), 'featured_until' => $this->t->addDay()]);
        $this->products($supplier, $this->parent(), 17);
        foreach (Product::all() as $product) {
            ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => false]);
        }
        Event::forget(TransactionBeginning::class);
        Event::forget(TransactionCommitted::class);

        $large = $count();
        $this->assertSame($queries, count(array_filter($large, fn ($e) => $e === 'query')));
        $this->assertSame(40, $this->load($supplier)->productsCount());
    }
}
