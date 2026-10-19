<?php

namespace Tests\Unit;

use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogSnapshot;
use App\Support\Catalog\CategorySection;
use App\Support\Catalog\FeaturedSpecSlots;
use App\Support\Catalog\ImageRef;
use App\Support\Catalog\Plan\CatalogPage;
use App\Support\Catalog\Plan\CatalogPlan;
use App\Support\Catalog\Plan\CategoryCoverPage;
use App\Support\Catalog\Plan\FeaturedProductPage;
use App\Support\Catalog\Plan\PageType;
use App\Support\Catalog\Plan\ProductGridPage;
use App\Support\Catalog\Plan\TocEntry;
use App\Support\Catalog\Plan\TocPage;
use App\Support\Catalog\ProductData;
use App\Support\Catalog\SpecSlot;
use App\Support\Catalog\SupplierData;
use Carbon\CarbonImmutable;
use Error;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * S3: CatalogPlanner and FeaturedSpecSlots (pure, built from snapshot DTOs — no database).
 */
class CatalogPlannerTest extends TestCase
{
    private int $nextProductId = 1;

    private function image(string $name): ImageRef
    {
        return new ImageRef("product_images/{$name}.jpg", true, 100, 1700000000);
    }

    /** @param  array<string, ?string>  $values */
    private function slots(array $values = []): array
    {
        return array_map(fn (string $field) => new SpecSlot($field, array_key_exists($field, $values) ? $values[$field] : 'v-'.$field), SpecSlot::FIELDS);
    }

    private function product(bool $featured = false, int $images = 1, array $slots = [], int $categoryId = 0): ProductData
    {
        $id = $this->nextProductId++;

        return new ProductData(
            id: $id,
            categoryId: $categoryId,
            name: "منتج {$id}",
            price: '1500.00',
            isFeatured: $featured,
            images: array_map(fn ($i) => $this->image("p{$id}-{$i}"), range(1, $images)),
            skippedGalleryImages: [],
            specSlots: $this->slots($slots),
        );
    }

    /** @return list<ProductData> */
    private function products(int $count, bool $featured = false): array
    {
        return array_map(fn () => $this->product($featured), range(1, $count));
    }

    /** @param  list<ProductData>  $products */
    private function section(int $id, array $products): CategorySection
    {
        return new CategorySection($id, "قسم {$id}", new ImageRef("categories/{$id}.jpg", true, 1, 1), new ImageRef("categories/catalog_covers/{$id}.jpg", true, 1, 1), $products);
    }

    /** @param  list<CategorySection>  $sections */
    private function snapshot(array $sections): CatalogSnapshot
    {
        $supplier = new SupplierData(7, 'معرض النخبة', 'أحمد', 'وصف', true, '01000000000', '01000000001', 3, new ImageRef('suppliers/logos/l.jpg', true, 1, 1), new ImageRef('suppliers/catalog_covers/c.jpg', true, 1, 1));

        return new CatalogSnapshot(CarbonImmutable::parse('2026-10-19 12:00:00'), $supplier, $sections);
    }

    private function plan(array $sections): CatalogPlan
    {
        return (new CatalogPlanner)->plan($this->snapshot($sections));
    }

    /** Compact page sequence: C cover, T<n> toc rows, K category, G<n> grid size, F featured, Z closing. */
    private function sequence(CatalogPlan $plan): string
    {
        return implode(' ', array_map(fn (CatalogPage $page) => match ($page->type()) {
            PageType::Cover => 'C',
            PageType::TableOfContents => 'T'.count($page->entries),
            PageType::CategoryCover => 'K',
            PageType::ProductGrid => 'G'.count($page->products),
            PageType::FeaturedProduct => 'F',
            PageType::Closing => 'Z',
        }, $plan->pages));
    }

    /** @return list<int> product ids in document order (grid and featured pages) */
    private function productIds(CatalogPlan $plan): array
    {
        $ids = [];
        foreach ($plan->pages as $page) {
            if ($page instanceof ProductGridPage) {
                array_push($ids, ...array_map(fn ($p) => $p->id, $page->products));
            }
            if ($page instanceof FeaturedProductPage) {
                $ids[] = $page->product->id;
            }
        }

        return $ids;
    }

    public function test_exactly_eight_ordinary_products_give_the_minimal_catalog(): void
    {
        $plan = $this->plan([$this->section(1, $this->products(8))]);

        $this->assertSame('C T1 K G4 G4 Z', $this->sequence($plan));
        $this->assertSame(6, $plan->pageCount());
        $this->assertSame(range(1, 6), array_map(fn ($page) => $page->number, $plan->pages));
        $this->assertSame('معرض النخبة', $plan->supplier->name);
        $this->assertSame('suppliers/catalog_covers/c.jpg', $plan->pages[0]->catalogCover->path);
    }

    public function test_ordinary_product_counts_around_grid_page_boundaries(): void
    {
        foreach ([1 => 'G1', 4 => 'G4', 5 => 'G4 G1', 8 => 'G4 G4', 9 => 'G4 G4 G1'] as $count => $grids) {
            $this->assertSame("C T1 K {$grids} Z", $this->sequence($this->plan([$this->section(1, $this->products($count))])), "{$count} ordinary");
        }
    }

    public function test_featured_and_ordinary_pages_are_interleaved_in_snapshot_order(): void
    {
        $cases = [
            'no featured' => [8, 0, 'G4 G4'],
            'all featured' => [0, 8, 'F F F F F F F F'],
            '9 ordinary / 1 featured' => [9, 1, 'G4 F G4 G1'],
            '8 ordinary / 3 featured' => [8, 3, 'G4 F G4 F F'],
            '2 ordinary / 3 featured' => [2, 3, 'G2 F F F'],
            '5 ordinary / 2 featured' => [5, 2, 'G4 F G1 F'],
        ];

        foreach ($cases as $label => [$ordinary, $featured, $expected]) {
            // Featured and ordinary products mixed in the (created_at DESC) snapshot order.
            $products = [];
            for ($i = 0; $i < max($ordinary, $featured); $i++) {
                if ($i < $featured) {
                    $products[] = $this->product(true);
                }
                if ($i < $ordinary) {
                    $products[] = $this->product();
                }
            }
            $plan = $this->plan([$this->section(1, $products)]);

            $this->assertSame("C T1 K {$expected} Z", $this->sequence($plan), $label);

            // Each kind keeps the snapshot order.
            $ids = $this->productIds($plan);
            $featuredIds = array_values(array_map(fn ($p) => $p->id, array_filter($products, fn ($p) => $p->isFeatured)));
            $ordinaryIds = array_values(array_map(fn ($p) => $p->id, array_filter($products, fn ($p) => ! $p->isFeatured)));
            $this->assertSame($featuredIds, array_values(array_intersect($ids, $featuredIds)), $label);
            $this->assertSame($ordinaryIds, array_values(array_intersect($ids, $ordinaryIds)), $label);
        }
    }

    public function test_toc_pages_hold_six_parent_categories_with_a_running_index(): void
    {
        foreach ([1 => 'T1', 6 => 'T6', 7 => 'T6 T1', 12 => 'T6 T6', 13 => 'T6 T6 T1'] as $count => $toc) {
            $sections = array_map(fn ($id) => $this->section($id, $this->products(1)), range(1, $count));
            $plan = $this->plan($sections);

            $this->assertSame("C {$toc}", implode(' ', array_slice(explode(' ', $this->sequence($plan)), 0, 1 + (int) ceil($count / 6))), "{$count} categories");
            $this->assertCount((int) ceil($count / 6), $plan->pagesOfType(PageType::TableOfContents));

            $entries = array_merge(...array_map(fn (TocPage $page) => $page->entries, $plan->pagesOfType(PageType::TableOfContents)));
            $this->assertSame(range(1, $count), array_map(fn (TocEntry $e) => $e->index, $entries));
            $this->assertSame(range(1, $count), array_map(fn (TocEntry $e) => $e->categoryId, $entries));

            // The category cover carries the same index as its TOC row.
            $covers = $plan->pagesOfType(PageType::CategoryCover);
            $this->assertSame(range(1, $count), array_map(fn (CategoryCoverPage $c) => $c->index, $covers));
        }

        // TOC rows have no page numbers.
        $this->assertSame(['index', 'categoryId', 'name', 'image'], array_keys(get_object_vars(new TocEntry(1, 1, 'x', null))));
    }

    public function test_sections_group_child_products_and_keep_snapshot_order(): void
    {
        // Parent 10 holds products of two Children (category ids 11 and 12) and of itself.
        $parent = $this->section(10, [
            $this->product(categoryId: 11), $this->product(true, categoryId: 12), $this->product(categoryId: 10),
            $this->product(categoryId: 12), $this->product(categoryId: 11),
        ]);
        $other = $this->section(20, $this->products(3));

        $plan = $this->plan([$parent, $other]);

        $this->assertSame('C T2 K G4 F K G3 Z', $this->sequence($plan));
        $grid = $plan->pages[3];
        $this->assertInstanceOf(ProductGridPage::class, $grid);
        $this->assertSame([10, 'قسم 10'], [$grid->categoryId, $grid->categoryName]);
        $this->assertSame([1, 3, 4, 5], array_map(fn ($p) => $p->id, $grid->products));
        $this->assertSame(10, $plan->pages[4]->categoryId);
        $this->assertSame(2, $plan->pages[4]->product->id);
        $this->assertSame([20, 2], [$plan->pages[5]->categoryId, $plan->pages[5]->index]);
    }

    public function test_every_product_appears_exactly_once(): void
    {
        $sections = [];
        $all = [];
        foreach ([[9, 2], [0, 3], [5, 0], [1, 1], [4, 4], [2, 0], [7, 1]] as $i => [$ordinary, $featured]) {
            $products = array_merge($this->products($ordinary), $this->products($featured, true));
            array_push($all, ...array_map(fn ($p) => $p->id, $products));
            $sections[] = $this->section($i + 1, $products);
        }

        $ids = $this->productIds($this->plan($sections));

        $this->assertCount(count($all), $ids);
        $this->assertSame(count($ids), count(array_unique($ids)));
        $this->assertEqualsCanonicalizing($all, $ids);
    }

    public function test_featured_page_hero_gallery_and_one_to_five_images(): void
    {
        foreach (range(1, 5) as $count) {
            $product = $this->product(true, $count);
            $page = $this->plan([$this->section(1, [$product])])->pages[3];

            $this->assertInstanceOf(FeaturedProductPage::class, $page);
            $this->assertSame($product->images[0], $page->product->hero);
            $this->assertSame(array_slice($product->images, 1), $page->product->gallery, "{$count} images");
            $this->assertCount($count - 1, $page->product->gallery);
            $this->assertSame([$product->name, $product->price], [$page->product->name, $page->product->price]);
        }

        // An ordinary card uses image 1.
        $ordinary = $this->product(false);
        $this->assertSame($ordinary->images[0], $this->plan([$this->section(1, [$ordinary])])->pages[3]->products[0]->image);
    }

    public function test_four_spec_cards_with_per_card_fallback_for_all_combinations(): void
    {
        foreach (range(0, 15) as $mask) {
            $values = [];
            foreach (SpecSlot::FIELDS as $bit => $field) {
                $values[$field] = ($mask >> $bit) & 1 ? null : "قيمة {$field}";
            }
            $cards = FeaturedSpecSlots::cards($this->slots($values));

            $this->assertSame([1, 2, 3, 4], array_map(fn ($c) => $c->slot, $cards));
            $this->assertSame(SpecSlot::FIELDS, array_map(fn ($c) => $c->field, $cards));
            foreach ($cards as $bit => $card) {
                $fallback = (bool) (($mask >> $bit) & 1);
                $definition = FeaturedSpecSlots::CARDS[$card->field][$fallback ? 'fallback' : 'value'];
                $this->assertSame($fallback, $card->isFallback, "mask {$mask} slot {$card->slot}");
                $this->assertSame([$definition[0], $definition[1]], [$card->icon, $card->label]);
                $this->assertSame($fallback ? $definition[2] : "قيمة {$card->field}", $card->text);
            }
        }

        // Slot 3: drop for a colour, shield for the fallback; the others keep their icon.
        $this->assertSame(['leaf', 'ruler', 'drop', 'star'], array_map(fn ($c) => $c->icon, FeaturedSpecSlots::cards($this->slots())));
        $this->assertSame(['leaf', 'ruler', 'shield', 'star'], array_map(fn ($c) => $c->icon, FeaturedSpecSlots::cards($this->slots(array_fill_keys(SpecSlot::FIELDS, null)))));
    }

    public function test_spec_card_texts_match_the_approved_featured_template(): void
    {
        $template = file_get_contents(__DIR__.'/../../catalog-templates/html/featured.html');

        foreach (FeaturedSpecSlots::CARDS as $card) {
            $this->assertStringContainsString('>'.$card['value'][1].'<', $template);
            $this->assertStringContainsString('>'.$card['fallback'][1].'<', $template);
            $this->assertStringContainsString('>'.$card['fallback'][2].'<', $template);
        }
    }

    public function test_invalid_spec_slots_and_empty_snapshots_are_rejected(): void
    {
        $this->expectException(LogicException::class);
        FeaturedSpecSlots::cards(array_reverse($this->slots()));
    }

    public function test_a_snapshot_without_sections_cannot_be_planned(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->plan([]);
    }

    public function test_plan_is_deterministic_and_immutable(): void
    {
        $sections = [$this->section(1, array_merge($this->products(6), $this->products(2, true))), $this->section(2, $this->products(3))];
        $snapshot = $this->snapshot($sections);
        $planner = new CatalogPlanner;

        $first = $planner->plan($snapshot);
        $this->assertEquals($first, $planner->plan($snapshot));
        $this->assertSame(serialize($first), serialize($planner->plan($snapshot)));

        foreach ([fn () => $first->pages = [], fn () => $first->pages[0]->number = 9, fn () => $first->pages[3]->products = []] as $mutate) {
            try {
                $mutate();
                $this->fail('the plan must be immutable');
            } catch (Error $e) {
                $this->assertStringContainsString('readonly', $e->getMessage());
            }
        }

        // Only catalog DTOs (and the evaluation time) inside — no models, no mutable objects.
        $walk = function ($value) use (&$walk) {
            if (is_object($value) && ! $value instanceof CarbonImmutable && ! $value instanceof PageType) {
                $this->assertStringStartsWith('App\\Support\\Catalog\\', $value::class);
                $this->assertTrue((new \ReflectionClass($value))->isReadOnly(), $value::class.' must be readonly');
                foreach (get_object_vars($value) as $property) {
                    $walk($property);
                }
            }
            if (is_array($value)) {
                array_walk($value, $walk);
            }
        };
        $walk($first);
    }
}
