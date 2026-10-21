<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\PlatformNotification;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ProductService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Notification lifecycle: per-activation recording, separate publication (published_seq),
 * activation validity, visibility filtering, feed cursor / latest_id / new-count, the
 * scheduled sync, centralized Featured cancellation and Supplier verification, and the
 * force-delete identity rules.
 */
class PlatformNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const T0 = '2026-11-01 10:00:00';

    private array $headers;

    private Supplier $supplier;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->travelTo(Carbon::parse(self::T0));

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->supplier = Supplier::factory()->create(['name' => 'معرض النور', 'is_verified' => false]);
        $this->category = Category::factory()->create(['image' => 'categories/p.jpg']);
    }

    /*
    | Helpers
    */

    private function admin(string $method, string $uri, array $data = [])
    {
        return $this->withHeaders($this->headers)->json($method, "/api/v1/admin/{$uri}", $data);
    }

    private function product(array $attributes = []): Product
    {
        return Product::factory()->create(array_merge([
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->category->id,
        ], $attributes));
    }

    /** Admin PATCH of the Featured schedule (relative to the current test time, in hours). */
    private function schedule(Product $product, ?int $fromHours, ?int $untilHours)
    {
        return $this->admin('PATCH', "products/{$product->id}", [
            'featured_from' => $fromHours === null ? null : now()->addHours($fromHours)->toIso8601ZuluString(),
            'featured_until' => $untilHours === null ? null : now()->addHours($untilHours)->toIso8601ZuluString(),
        ])->assertOk();
    }

    private function featured(?Product $product = null, string $name = 'كنبة مودرن'): Product
    {
        $product ??= $this->product(['name' => $name]);
        $this->schedule($product, -1, 48);

        return $product;
    }

    private function sync(): array
    {
        return app(NotificationService::class)->sync();
    }

    private function feed(string $query = '')
    {
        return $this->getJson('/api/v1/public/notifications'.$query)->assertOk();
    }

    private function feedIds(string $query = ''): array
    {
        return array_column($this->feed($query)->json('data'), 'id');
    }

    private function newCount(?int $afterId = null): array
    {
        $query = $afterId === null ? '' : "?after_id={$afterId}";

        return $this->getJson('/api/v1/public/notifications/new-count'.$query)->assertOk()->json('data');
    }

    private function latestId(): int
    {
        return $this->newCount()['latest_id'];
    }

    private function productEvents(Product $product)
    {
        return PlatformNotification::where('type', 'product_featured')->where('product_id', $product->id)->orderBy('id')->get();
    }

    private function supplierEvents(Supplier $supplier)
    {
        return PlatformNotification::where('type', 'supplier_verified')->where('supplier_id', $supplier->id)->orderBy('id')->get();
    }

    private function supplierPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'معرض الأمل',
            'manager' => 'أحمد',
            'description' => 'معرض أثاث منزلي',
            'phone' => '0100',
            'whatsapp' => '0111',
            'logo' => UploadedFile::fake()->image('logo.jpg'),
            'cover' => UploadedFile::fake()->image('cover.jpg'),
            'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
        ], $overrides);
    }

    /*
    | Feed, envelope, cursor, latest_id, new-count
    */

    public function test_feed_returns_newest_publication_first_with_the_collection_envelope(): void
    {
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();
        $this->travel(1)->minutes();
        $product = $this->featured();

        $first = $this->supplierEvents($this->supplier)->sole();
        $second = $this->productEvents($product)->sole();

        $response = $this->feed()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم جلب الإشعارات بنجاح.')
            ->assertJsonPath('meta.count', 2)
            ->assertJsonPath('meta.total_count', 2)
            ->assertJsonPath('meta.latest_id', 2);

        $this->assertSame([
            'id' => $second->id,
            'type' => 'product_featured',
            'title' => 'منتج مميز جديد',
            'body' => 'كنبة مودرن',
            'subject' => ['type' => 'product', 'id' => $product->id],
            'image_url' => null, // the factory Product has no images
            'published_at' => $second->published_at->toJSON(),
        ], $response->json('data.0'));
        $this->assertSame([
            'id' => $first->id,
            'type' => 'supplier_verified',
            'title' => 'مورد موثّق جديد',
            'body' => 'معرض النور',
            'subject' => ['type' => 'supplier', 'id' => $this->supplier->id],
            'image_url' => asset('storage/'.$this->supplier->logo),
            'published_at' => $first->published_at->toJSON(),
        ], $response->json('data.1'));
        $this->assertSame([1, 2], [$first->published_seq, $second->published_seq]);
        $this->assertArrayHasKey('next_cursor', $response->json('meta'));
        $this->assertArrayHasKey('links', $response->json());

        // No internal fields (sequence numbers, push bookkeeping, raw FKs) in the payload.
        $this->assertSame(['id', 'type', 'title', 'body', 'subject', 'image_url', 'published_at'], array_keys($response->json('data.0')));
    }

    public function test_empty_feed_is_an_array_and_paginate_zero_is_supported(): void
    {
        $this->feed()->assertJsonPath('data', [])->assertJsonPath('meta.total_count', 0)->assertJsonPath('meta.latest_id', 0);

        $ids = [];
        foreach (range(1, 3) as $i) {
            $ids[] = $this->productEvents($this->featured(name: "منتج {$i}"))->sole()->id;
        }

        $this->feed('?paginate=0&limit=2')
            ->assertJsonPath('meta.count', 2)
            ->assertJsonPath('meta.total_count', 3)
            ->assertJsonPath('meta.latest_id', 3)
            ->assertJsonMissingPath('meta.next_cursor');
        $this->assertSame(array_reverse($ids), $this->feedIds('?paginate=0&limit=16'));
    }

    public function test_cursor_load_more_is_stable_while_new_notifications_arrive(): void
    {
        $ids = [];
        foreach (range(1, 5) as $i) {
            $ids[] = $this->productEvents($this->featured(name: "منتج {$i}"))->sole()->id;
        }

        $page1 = $this->feed('?limit=2')->assertJsonPath('meta.latest_id', 5);
        $this->assertSame([$ids[4], $ids[3]], array_column($page1->json('data'), 'id'));

        // A publication between two Load More requests does not shift the pages.
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();
        $newest = $this->supplierEvents($this->supplier)->sole();

        $page2 = $this->getJson($page1->json('links.next'))->assertOk()->assertJsonMissingPath('meta.latest_id');
        $this->assertSame([$ids[2], $ids[1]], array_column($page2->json('data'), 'id'));

        $page3 = $this->getJson($page2->json('links.next'))->assertOk();
        $this->assertSame([$ids[0]], array_column($page3->json('data'), 'id'));
        $this->assertNull($page3->json('links.next'));

        // A fresh traversal starts from the newest publication.
        $this->feed('?limit=1')->assertJsonPath('meta.latest_id', 6)->assertJsonPath('data.0.id', $newest->id);
    }

    public function test_the_first_page_is_bounded_by_latest_id(): void
    {
        $this->featured();

        // A row numbered above the stored last value is not committed as far as readers know.
        DB::table('platform_notification_locks')->update(['last_published_seq' => 0]);

        $this->feed()->assertJsonPath('data', [])->assertJsonPath('meta.latest_id', 0)->assertJsonPath('meta.total_count', 0);
        $this->assertSame(['new_count' => 0, 'latest_id' => 0], $this->newCount(0));
    }

    public function test_new_count_marker_lifecycle(): void
    {
        $this->assertSame(['new_count' => 0, 'latest_id' => 0], $this->newCount());
        $this->assertSame(['new_count' => 0, 'latest_id' => 0], $this->newCount(0));

        $product = $this->featured();

        // First installation: baseline = current latest, history stays in the feed.
        $baseline = $this->newCount();
        $this->assertSame(['new_count' => 0, 'latest_id' => 1], $baseline);
        $this->assertCount(1, $this->feedIds());

        // Polling again with the same marker does not reset anything.
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();
        $this->assertSame(['new_count' => 1, 'latest_id' => 2], $this->newCount($baseline['latest_id']));
        $this->featured(name: 'طاولة');
        $this->assertSame(['new_count' => 2, 'latest_id' => 3], $this->newCount($baseline['latest_id']));

        // Opening the notifications screen: the app stores meta.latest_id, the count returns to 0.
        $stored = $this->feed()->json('meta.latest_id');
        $this->assertSame(['new_count' => 0, 'latest_id' => 3], $this->newCount($stored));

        // after_id=0 counts every visible notification; a marker ahead of the server counts 0.
        $this->assertSame(['new_count' => 3, 'latest_id' => 3], $this->newCount(0));
        $this->assertSame(['new_count' => 0, 'latest_id' => 3], $this->newCount(103));

        // latest_id is global: it does not go back when the newest one becomes invisible.
        $this->admin('POST', "products/{$product->id}/hide")->assertOk();
        $this->assertSame(['new_count' => 2, 'latest_id' => 3], $this->newCount(0));

        $this->getJson('/api/v1/public/notifications/new-count')
            ->assertJsonPath('message', 'تم جلب عدد الإشعارات الجديدة بنجاح.');
    }

    public function test_invalid_markers_and_limits_are_rejected(): void
    {
        foreach (['abc', '-1', '1.5', '99999999999999999999999', '1e3'] as $value) {
            $this->getJson('/api/v1/public/notifications/new-count?after_id='.urlencode($value))
                ->assertUnprocessable()
                ->assertJsonPath('success', false)
                ->assertJsonValidationErrors(['after_id']);
        }

        $this->getJson('/api/v1/public/notifications?limit=17')->assertUnprocessable()->assertJsonValidationErrors(['limit']);
        $this->getJson('/api/v1/public/notifications?paginate=maybe')->assertUnprocessable()->assertJsonValidationErrors(['paginate']);
    }

    /*
    | image_url: the subject's CURRENT image
    */

    public function test_feed_image_url_is_the_current_product_primary_image_or_supplier_logo(): void
    {
        $product = $this->product(['name' => 'بصورة']);
        $primary = ProductImage::create(['product_id' => $product->id, 'path' => 'product_images/primary.jpg', 'is_primary' => true]);
        $gallery = ProductImage::create(['product_id' => $product->id, 'path' => 'product_images/gallery.jpg', 'is_primary' => false]);
        $this->featured($product);
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify");

        $noLogo = Supplier::factory()->create(['is_verified' => false, 'logo' => null]);
        $this->admin('POST', "suppliers/{$noLogo->id}/verify");
        $noImage = $this->featured(name: 'بدون صورة');

        $byBody = fn () => collect($this->feed()->json('data'))->pluck('image_url', 'body')->all();

        $this->assertSame([
            'بدون صورة' => null,
            $noLogo->name => null,
            'معرض النور' => asset('storage/'.$this->supplier->logo),
            'بصورة' => url('storage/product_images/primary.jpg'),
        ], $byBody());

        // The CURRENT image, not a snapshot: a new primary image / logo shows up immediately.
        app(ProductService::class)->setPrimaryImage($product, $gallery);
        $this->supplier->update(['logo' => 'suppliers/logos/new-logo.png']);
        $this->assertSame(url('storage/product_images/gallery.jpg'), $byBody()['بصورة']);
        $this->assertSame(asset('storage/suppliers/logos/new-logo.png'), $byBody()['معرض النور']);
        $this->assertSame($primary->id, $primary->fresh()->id);
        unset($noImage);
    }

    public function test_feed_queries_stay_constant_with_images(): void
    {
        $measure = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->feed('?limit=16');
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $withImage = function (string $name) {
            $product = $this->product(['name' => $name]);
            ProductImage::create(['product_id' => $product->id, 'path' => "product_images/{$name}.jpg", 'is_primary' => true]);
            $this->featured($product);
        };

        $withImage('a');
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify");
        $before = $measure();

        foreach (range(1, 6) as $i) {
            $withImage("p{$i}");
            $this->admin('POST', 'suppliers/'.Supplier::factory()->create(['is_verified' => false])->id.'/verify');
        }

        $this->assertSame($before, $measure(), 'No N+1: images are eager-loaded.');
        $this->assertCount(14, array_filter(array_column($this->feed('?limit=16')->json('data'), 'image_url')));
    }

    /*
    | UTC: explicit-offset input, activation at the real instant, publication time
    */

    public function test_a_future_schedule_sent_with_an_offset_is_published_at_its_real_utc_instant(): void
    {
        $product = $this->product(['name' => 'موعد']);
        // Now is T0 = 10:00 UTC. 14:00 at +03:00 is 11:00 UTC: the schedule starts in one hour.
        $this->admin('PATCH', "products/{$product->id}", [
            'featured_from' => '2026-11-01T14:00:00+03:00',
            'featured_until' => '2026-11-02T14:00:00+03:00',
        ])->assertOk()
            ->assertJsonPath('data.featured_from', '2026-11-01T11:00:00.000000Z')
            ->assertJsonPath('data.featured_until', '2026-11-02T11:00:00.000000Z');

        $this->travelTo(Carbon::parse('2026-11-01T10:59:59Z'));
        app(NotificationService::class)->sync();
        $this->assertCount(0, $this->productEvents($product), 'Not before its UTC start.');

        $this->travelTo(Carbon::parse('2026-11-01T11:00:30Z'));
        app(NotificationService::class)->sync();
        $event = $this->productEvents($product)->sole();

        // published_at is the PUBLICATION time (the sync run), not featured_from.
        $this->assertSame('2026-11-01T11:00:30.000000Z', $event->published_at->toJSON());
        $this->assertSame('2026-11-01T11:00:30.000000Z', $this->feed()->json('data.0.published_at'));
    }

    /*
    | Featured activations
    */

    public function test_featured_activation_lifecycle_through_the_admin_api(): void
    {
        $product = $this->product(['name' => 'كنبة مودرن']);
        $this->assertSame(0, $product->fresh()->featured_activation_seq);

        // Becoming Featured now: activation 1, recorded and published by the write itself.
        $this->schedule($product, -1, 48);
        $first = $this->productEvents($product)->sole();
        $this->assertSame([1, 1], [$first->activation, $first->published_seq]);
        $this->assertSame(1, $product->fresh()->featured_activation_seq);

        // Editing while it stays Featured continues the same activation (no new notification).
        $this->schedule($product, -2, 72);
        $this->admin('PATCH', "products/{$product->id}", ['name' => 'اسم جديد'])->assertOk();
        $this->assertSame(1, $product->fresh()->featured_activation_seq);
        $this->assertCount(1, $this->productEvents($product));
        $this->assertSame([$first->id], $this->feedIds());
        $this->assertSame('كنبة مودرن', $first->fresh()->body, 'The snapshot is immutable.');

        // Natural expiry: no write, the notification leaves the feed and the count.
        $this->travel(73)->hours();
        $this->assertSame([], $this->feedIds());
        $this->assertSame(0, $this->newCount(0)['new_count']);
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());

        // Featured again later: a NEW activation and a new publication.
        $this->schedule($product, -1, 24);
        $second = $this->productEvents($product)->last();
        $this->assertSame([2, 2], [$second->activation, $second->published_seq]);
        $this->assertSame([$second->id], $this->feedIds());

        // Early cancellation ends the activation; it never comes back.
        $this->admin('POST', "products/{$product->id}/cancel-featured")->assertOk()
            ->assertJsonPath('message', 'تم إلغاء تمييز المنتج بنجاح.');
        $this->assertSame(3, $product->fresh()->featured_activation_seq);
        $this->assertSame([], $this->feedIds());

        // Re-featuring after the cancellation is activation 4, published once.
        $this->schedule($product, -1, 24);
        $this->assertSame([1, 2, 4], $this->productEvents($product)->pluck('activation')->all());
        $this->assertSame([$this->productEvents($product)->last()->id], $this->feedIds());
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());
        $this->assertSame(3, $this->latestId());
    }

    public function test_a_future_schedule_is_published_once_when_it_starts(): void
    {
        $product = $this->product();
        $this->schedule($product, 2, 50);

        $this->assertCount(0, $this->productEvents($product));
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());

        $this->travel(2)->hours();
        $this->travel(1)->seconds();
        $this->assertSame(['recorded' => 1, 'published' => 1], $this->sync());
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync(), 'Idempotent.');
        $this->artisan('notifications:sync')->assertSuccessful()->expectsOutput('Notifications recorded: 0, published: 0.');

        $this->assertCount(1, $this->productEvents($product));
        $this->assertCount(1, $this->feedIds());
    }

    public function test_rescheduling_before_the_start_still_produces_one_notification(): void
    {
        $product = $this->product();
        $this->schedule($product, 2, 50);
        $this->schedule($product, 3, 50);
        $this->admin('POST', "products/{$product->id}/cancel-featured")->assertOk();
        $this->schedule($product, 4, 50);

        $this->travel(5)->hours();
        $this->sync();
        $this->sync();

        $event = $this->productEvents($product)->sole();
        $this->assertSame($product->fresh()->featured_activation_seq, $event->activation);
        $this->assertNotNull($event->published_seq);
    }

    public function test_resubmitting_an_unchanged_schedule_does_not_advance_the_activation(): void
    {
        $product = $this->product();
        $from = now()->addHours(2);
        $until = now()->addHours(50);
        $send = fn (array $data) => $this->admin('PATCH', "products/{$product->id}", $data)->assertOk();

        $send(['featured_from' => $from->toIso8601ZuluString(), 'featured_until' => $until->toIso8601ZuluString()]);
        $this->assertSame(1, $product->fresh()->featured_activation_seq);
        $updatedAt = $product->fresh()->updated_at;
        $this->travel(1)->minutes();

        // Same instants, same format / another accepted format / one of the two keys only.
        $send(['featured_from' => $from->toIso8601ZuluString(), 'featured_until' => $until->toIso8601ZuluString()]);
        $send(['featured_from' => $from->copy()->setTimezone('+03:00')->toIso8601String(), 'featured_until' => $until->copy()->setTimezone('+03:00')->toIso8601String()]);
        $send(['featured_until' => $until->toIso8601ZuluString()]);
        $this->assertSame(1, $product->fresh()->featured_activation_seq);
        $this->assertTrue($product->fresh()->updated_at->eq($updatedAt), 'A no-op resubmission writes nothing.');

        // Removing an absent schedule is a no-op too.
        $plain = $this->product();
        $this->admin('PATCH', "products/{$plain->id}", ['featured_from' => null, 'featured_until' => null])->assertOk();
        $this->assertSame(0, $plain->fresh()->featured_activation_seq);

        // An expired schedule resubmitted unchanged stays the same (inactive) activation.
        $this->travel(51)->hours();
        $send(['featured_from' => $from->toIso8601ZuluString(), 'featured_until' => $until->toIso8601ZuluString()]);
        $this->assertSame(1, $product->fresh()->featured_activation_seq);

        // Genuine changes still advance: extending the ended schedule reactivates it now.
        $send(['featured_until' => now()->addDay()->toIso8601ZuluString()]);
        $this->assertSame(2, $product->fresh()->featured_activation_seq);
        $this->assertSame([2], $this->productEvents($product)->pluck('activation')->all());

        // Resending a cancelled schedule unchanged clears the cancellation: a new activation.
        $this->admin('POST', "products/{$product->id}/cancel-featured")->assertOk();
        $this->assertSame(3, $product->fresh()->featured_activation_seq);
        $fresh = $product->fresh();
        $send(['featured_from' => $fresh->featured_from->toIso8601ZuluString(), 'featured_until' => $fresh->featured_until->toIso8601ZuluString()]);
        $this->assertNull($product->fresh()->featured_cancelled_at);
        $this->assertSame(4, $product->fresh()->featured_activation_seq);
        $this->assertSame([2, 4], $this->productEvents($product)->pluck('activation')->all());
        $this->assertSame([$this->productEvents($product)->last()->id], $this->feedIds());
    }

    public function test_a_schedule_that_started_and_ended_between_two_syncs_is_never_notified(): void
    {
        $product = $this->product();
        $this->schedule($product, 1, 2);

        $this->travel(3)->hours();
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());
        $this->assertCount(0, $this->productEvents($product));
    }

    public function test_creating_a_featured_product_publishes_it_and_a_future_one_waits(): void
    {
        $payload = fn (string $name, int $from) => [
            'name' => $name,
            'price' => 100,
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->category->id,
            'featured_from' => now()->addHours($from)->toIso8601ZuluString(),
            'featured_until' => now()->addHours(48)->toIso8601ZuluString(),
            'images' => [['file' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => 1]],
        ];

        $now = $this->admin('POST', 'products', $payload('الآن', -1))->assertCreated();
        $later = $this->admin('POST', 'products', $payload('لاحقاً', 2))->assertCreated();

        $nowProduct = Product::find($now->json('data.id'));
        $laterProduct = Product::find($later->json('data.id'));
        $this->assertSame([1, 1], [$nowProduct->featured_activation_seq, $laterProduct->featured_activation_seq]);
        $this->assertSame(1, $this->productEvents($nowProduct)->sole()->published_seq);
        $this->assertCount(0, $this->productEvents($laterProduct));

        // Created without a schedule: legacy number 0, nothing to notify.
        $plain = $payload('بدون تمييز', 0);
        unset($plain['featured_from'], $plain['featured_until']);
        $id = $this->admin('POST', 'products', $plain)->assertCreated()->json('data.id');
        $this->assertSame(0, Product::find($id)->featured_activation_seq);

        $this->travel(3)->hours();
        $this->sync();
        $this->assertSame(2, $this->productEvents($laterProduct)->sole()->published_seq);
    }

    public function test_legacy_activations_are_never_notified(): void
    {
        // Rows that existed before the feature: number 0 (see the activation migration).
        $active = $this->product(['featured_from' => now()->subDay(), 'featured_until' => now()->addDay()]);
        $verified = Supplier::factory()->create(['is_verified' => true]);
        $this->assertSame([0, 0], [$active->fresh()->featured_activation_seq, $verified->fresh()->verification_seq]);

        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());

        // Editing the legacy schedule while it stays active continues the legacy activation.
        $this->schedule($active, -2, 30);
        $this->admin('POST', "suppliers/{$verified->id}/verify")->assertOk();
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());
        $this->assertSame(0, PlatformNotification::count());

        // A new activation after the legacy one is notified normally.
        $this->admin('POST', "products/{$active->id}/cancel-featured")->assertOk();
        $this->schedule($active, -1, 10);
        $this->assertSame(2, $this->productEvents($active)->sole()->activation);
    }

    /*
    | Hidden subjects, publication and restoration
    */

    public function test_a_subject_hidden_at_activation_is_published_as_new_when_it_becomes_visible(): void
    {
        $product = $this->product();
        $this->admin('POST', "products/{$product->id}/hide")->assertOk();
        $this->schedule($product, -1, 48);

        // Recorded internally, not published, not in the feed or the count.
        $event = $this->productEvents($product)->sole();
        $this->assertNull($event->published_seq);
        $this->assertSame([], $this->feedIds());
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());

        // Meanwhile another notification is published.
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();
        $marker = $this->latestId();
        $this->assertSame(1, $marker);

        // Shown later: published as NEW (after the marker), counted once.
        $this->travel(10)->minutes();
        $this->admin('POST', "products/{$product->id}/show")->assertOk();
        $this->assertSame(['recorded' => 0, 'published' => 1], $this->sync());

        $event->refresh();
        $this->assertSame(2, $event->published_seq);
        $this->assertTrue($event->published_at->eq(now()));
        $this->assertSame(['new_count' => 1, 'latest_id' => 2], $this->newCount($marker));
        $this->assertSame($event->id, $this->feedIds()[0]);
    }

    public function test_a_published_notification_hidden_and_restored_keeps_its_number(): void
    {
        $product = $this->featured();
        $event = $this->productEvents($product)->sole();
        $marker = $this->latestId();

        $hideShow = [
            fn () => $this->admin('POST', "products/{$product->id}/hide")->assertOk(),
            fn () => $this->admin('POST', "products/{$product->id}/show")->assertOk(),
            fn () => $this->admin('DELETE', "products/{$product->id}", ['confirm' => true])->assertOk(),
            fn () => $this->admin('POST', "products/{$product->id}/restore")->assertOk(),
            fn () => $this->admin('POST', "suppliers/{$this->supplier->id}/hide")->assertOk(),
            fn () => $this->admin('POST', "suppliers/{$this->supplier->id}/show")->assertOk(),
            fn () => $this->admin('POST', "categories/{$this->category->id}/hide")->assertOk(),
            fn () => $this->admin('POST', "categories/{$this->category->id}/show")->assertOk(),
        ];

        foreach (array_chunk($hideShow, 2) as [$hide, $show]) {
            $hide();
            $this->assertSame([], $this->feedIds());
            $this->assertSame(0, $this->newCount(0)['new_count']);
            $this->sync();

            $show();
            $this->sync();
            $this->assertSame([$event->id], $this->feedIds());
        }

        // Never re-published, never counted again after the marker, no new push bookkeeping.
        $this->assertSame(1, $event->fresh()->published_seq);
        $this->assertSame(['new_count' => 0, 'latest_id' => $marker], $this->newCount($marker));
        $this->assertSame(1, PlatformNotification::count());
        $this->assertNull($event->fresh()->pushed_at);
    }

    public function test_an_obsolete_activation_is_never_published_or_restored(): void
    {
        // Hidden + Featured => recorded only; the schedule is cancelled while hidden.
        $product = $this->product();
        $this->admin('POST', "products/{$product->id}/hide")->assertOk();
        $this->schedule($product, -1, 48);
        $this->admin('POST', "products/{$product->id}/cancel-featured")->assertOk();
        $this->admin('POST', "products/{$product->id}/show")->assertOk();
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());
        $this->assertNull($this->productEvents($product)->sole()->published_seq);

        // A published activation that ended while hidden does not come back on show.
        $other = $this->featured(name: 'طاولة');
        $this->admin('POST', "products/{$other->id}/hide")->assertOk();
        $this->admin('POST', "products/{$other->id}/cancel-featured")->assertOk();
        $this->admin('POST', "products/{$other->id}/show")->assertOk();
        $this->sync();
        $this->assertSame([], $this->feedIds());

        // Same for a Supplier unverified (and re-verified) while hidden.
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();
        $first = $this->supplierEvents($this->supplier)->sole();
        $this->admin('POST', "suppliers/{$this->supplier->id}/unverify")->assertOk();
        $this->assertNotContains($first->id, $this->feedIds());
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();
        $this->assertSame([2, 3], $this->supplierEvents($this->supplier)->pluck('published_seq')->all());
        $this->assertSame([$this->supplierEvents($this->supplier)->last()->id], $this->feedIds());
    }

    public function test_soft_deleted_or_ineligible_subjects_leave_the_feed_and_the_count(): void
    {
        $product = $this->featured();
        $productEvent = $this->productEvents($product)->sole();
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();
        $supplierEvent = $this->supplierEvents($this->supplier)->sole();
        $otherSupplier = Supplier::factory()->create(['is_verified' => false]);
        $this->admin('POST', "suppliers/{$otherSupplier->id}/verify")->assertOk();
        $otherEvent = $this->supplierEvents($otherSupplier)->sole();

        $this->assertSame([$otherEvent->id, $supplierEvent->id, $productEvent->id], $this->feedIds());

        // Hiding the Supplier hides its own notification AND makes its Products ineligible.
        $this->admin('POST', "suppliers/{$this->supplier->id}/hide")->assertOk();
        $this->assertSame([$otherEvent->id], $this->feedIds());
        $this->assertSame(['new_count' => 1, 'latest_id' => 3], $this->newCount(0));
        $this->admin('POST', "suppliers/{$this->supplier->id}/show")->assertOk();

        // Soft-deleted Supplier.
        $this->admin('DELETE', "suppliers/{$otherSupplier->id}", ['confirm' => true])->assertOk();
        $this->assertSame([$supplierEvent->id, $productEvent->id], $this->feedIds());
        $this->assertSame(['new_count' => 1, 'latest_id' => 3], $this->newCount(1));

        // Records are never removed by visibility changes.
        $this->assertSame(3, PlatformNotification::count());
    }

    /*
    | Supplier verification
    */

    public function test_supplier_verification_transitions(): void
    {
        $supplier = $this->supplier;

        $this->admin('POST', "suppliers/{$supplier->id}/verify")->assertOk()
            ->assertJsonPath('message', 'تم توثيق المورد بنجاح.')
            ->assertJsonPath('data.is_verified', true);
        $this->assertSame(1, $supplier->fresh()->verification_seq);

        // true => true is a no-op.
        $updatedAt = $supplier->fresh()->updated_at;
        $this->travel(1)->minutes();
        $this->admin('POST', "suppliers/{$supplier->id}/verify")->assertOk();
        $this->admin('PATCH', "suppliers/{$supplier->id}", ['is_verified' => true])->assertOk();
        $this->assertSame(1, $supplier->fresh()->verification_seq);
        $this->assertTrue($supplier->fresh()->updated_at->eq($updatedAt));
        $this->assertCount(1, $this->supplierEvents($supplier));

        // true => false invalidates; false => false is a no-op.
        $this->admin('POST', "suppliers/{$supplier->id}/unverify")->assertOk()
            ->assertJsonPath('message', 'تم إلغاء توثيق المورد بنجاح.')
            ->assertJsonPath('data.is_verified', false);
        $this->admin('POST', "suppliers/{$supplier->id}/unverify")->assertOk();
        $this->assertSame([], $this->feedIds());
        $this->assertSame(1, $supplier->fresh()->verification_seq);

        // Re-verification through update is a new activation.
        $this->admin('PATCH', "suppliers/{$supplier->id}", ['is_verified' => '1'])->assertOk()->assertJsonPath('data.is_verified', true);
        $this->assertSame([1, 2], $this->supplierEvents($supplier)->pluck('activation')->all());
        $this->assertSame([$this->supplierEvents($supplier)->last()->id], $this->feedIds());

        // Update with is_verified omitted keeps the state.
        $this->admin('PATCH', "suppliers/{$supplier->id}", ['manager' => 'مدير'])->assertOk()->assertJsonPath('data.is_verified', true);
        $this->assertSame(2, $supplier->fresh()->verification_seq);
    }

    public function test_creating_a_supplier_verified_publishes_it_and_unverified_does_not(): void
    {
        $verified = $this->admin('POST', 'suppliers', $this->supplierPayload(['is_verified' => '1']))->assertCreated()
            ->assertJsonPath('data.is_verified', true);
        $plain = $this->admin('POST', 'suppliers', $this->supplierPayload(['name' => 'معرض آخر']))->assertCreated()
            ->assertJsonPath('data.is_verified', false);
        $hidden = $this->admin('POST', 'suppliers', $this->supplierPayload(['name' => 'معرض مخفي', 'is_verified' => true, 'is_visible' => false]))
            ->assertCreated();

        $this->assertSame(1, $this->supplierEvents(Supplier::find($verified->json('data.id')))->sole()->published_seq);
        $this->assertSame(0, Supplier::find($plain->json('data.id'))->verification_seq);
        $this->assertCount(0, $this->supplierEvents(Supplier::find($plain->json('data.id'))));

        // Created hidden: recorded, published once shown.
        $hiddenSupplier = Supplier::find($hidden->json('data.id'));
        $this->assertNull($this->supplierEvents($hiddenSupplier)->sole()->published_seq);
        $this->admin('POST', "suppliers/{$hiddenSupplier->id}/show")->assertOk();
        $this->sync();
        $this->assertSame(2, $this->supplierEvents($hiddenSupplier)->sole()->published_seq);
    }

    /*
    | Centralized cancel-featured contract
    */

    public function test_cancel_featured_keeps_its_contract(): void
    {
        $product = $this->featured();

        $this->admin('POST', "products/{$product->id}/cancel-featured")->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم إلغاء تمييز المنتج بنجاح.')
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.is_featured', false);
        $this->assertTrue($product->fresh()->featured_cancelled_at->eq(now()));

        $this->admin('POST', "products/{$product->id}/cancel-featured")->assertOk()
            ->assertJsonPath('message', 'المنتج ملغى تمييزه مسبقاً.');
        $this->assertSame(2, $product->fresh()->featured_activation_seq, 'An already-cancelled call changes nothing.');

        $none = $this->product();
        $this->admin('POST', "products/{$none->id}/cancel-featured")->assertUnprocessable()
            ->assertJsonPath('errors.featured.0', 'المنتج غير مميز أو لا يملك فترة تمييز مكتملة.');

        $ended = $this->product(['featured_from' => now()->subDays(3), 'featured_until' => now()->subDay()]);
        $this->admin('POST', "products/{$ended->id}/cancel-featured")->assertUnprocessable()
            ->assertJsonPath('errors.featured.0', 'لا يمكن إلغاء تمييز منتج انتهت فترة تمييزه.');
        $this->assertNull($ended->fresh()->featured_cancelled_at);
        $this->assertSame(0, $ended->fresh()->featured_activation_seq);

        $this->admin('POST', 'products/999999/cancel-featured')->assertNotFound();
    }

    /*
    | Force delete and identity
    */

    public function test_force_deleted_subjects_keep_history_and_a_reused_id_is_a_new_subject(): void
    {
        $product = $this->featured();
        $otherSupplier = Supplier::factory()->create(['is_verified' => false]);
        $supplierProduct = $this->featured($this->product(['supplier_id' => $otherSupplier->id]));
        $this->admin('POST', "suppliers/{$otherSupplier->id}/verify")->assertOk();
        $events = PlatformNotification::orderBy('id')->get();
        $this->assertCount(3, $events);

        $this->admin('DELETE', "products/{$product->id}/force", ['confirm' => true])->assertOk();
        $this->admin('DELETE', "suppliers/{$otherSupplier->id}/force", ['confirm' => true])->assertOk();
        $this->assertNull(Product::withTrashed()->find($product->id));
        $this->assertNull(Supplier::withTrashed()->find($otherSupplier->id));

        foreach ($events as $event) {
            $row = $event->fresh();
            $this->assertNotNull($row, 'History is kept.');
            $this->assertNull($row->product_id);
            $this->assertNull($row->supplier_id);
            $this->assertSame($event->published_seq, $row->published_seq);
        }

        $this->assertSame([], $this->feedIds());
        $this->assertSame(['new_count' => 0, 'latest_id' => 3], $this->newCount(0));

        // A new Product that reuses the id (e.g. restored AUTO_INCREMENT): its activation 1
        // is a new event, never merged with or linked to the historical row.
        $reused = $this->product(['id' => $product->id, 'name' => 'منتج جديد']);
        $this->featured($reused);
        $new = $this->productEvents($reused)->sole();
        $this->assertSame([1, 4], [$new->activation, $new->published_seq]);
        $this->assertSame([$new->id], $this->feedIds());
        $this->assertSame('منتج جديد', $this->feed()->json('data.0.body'));
        $this->assertSame(4, PlatformNotification::count());

        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());
        unset($supplierProduct);
    }

    /*
    | Publication guarantees and database constraints
    */

    public function test_a_rolled_back_write_records_and_allocates_nothing(): void
    {
        $product = $this->product();

        try {
            DB::transaction(function () use ($product) {
                $this->schedule($product, -1, 48);
                throw new \RuntimeException('caller failed');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, PlatformNotification::count());
        $this->assertSame(0, $this->latestId());
        $this->assertSame(0, $product->fresh()->featured_activation_seq);

        $this->featured($product);
        $this->assertSame(1, $this->productEvents($product)->sole()->published_seq);
    }

    public function test_publication_requires_the_lock_row(): void
    {
        $this->assertSame([['id' => 1, 'last_published_seq' => 0]], DB::table('platform_notification_locks')->get()->map(fn ($r) => (array) $r)->all());

        DB::table('platform_notification_locks')->delete();
        $product = $this->product();

        // Publishing without the lock row fails loudly and the whole write rolls back.
        $this->withoutExceptionHandling();
        try {
            $this->schedule($product, -1, 48);
            $this->fail('Publishing without the lock row must fail.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('platform_notification_locks', $e->getMessage());
        }

        $this->assertNull($product->fresh()->featured_from);
        $this->assertSame(0, PlatformNotification::count());
    }

    public function test_database_constraints(): void
    {
        $product = $this->featured();
        $row = fn (array $overrides) => array_merge([
            'type' => 'product_featured', 'activation' => 1, 'product_id' => $product->id,
            'supplier_id' => null, 'title' => 't', 'body' => 'b',
        ], $overrides);

        // Duplicate event.
        try {
            DB::table('platform_notifications')->insert($row([]));
            $this->fail('A duplicate event must be rejected.');
        } catch (UniqueConstraintViolationException) {
        }

        // Duplicate published_seq.
        try {
            DB::table('platform_notifications')->insert($row(['activation' => 9, 'published_seq' => 1, 'published_at' => now()]));
            $this->fail('A duplicate published_seq must be rejected.');
        } catch (UniqueConstraintViolationException) {
        }

        // Unknown type (CHECK / trigger, the same condition on every driver). The type/subject
        // pairing is not a database rule (MariaDB refuses a CHECK on the nullOnDelete foreign
        // keys); the model enforces it, see the next test.
        try {
            DB::table('platform_notifications')->insert($row(['activation' => 2, 'type' => 'something_else']));
            $this->fail('An unknown type must be rejected.');
        } catch (QueryException $e) {
            $this->assertNotInstanceOf(UniqueConstraintViolationException::class, $e);
        }

        $existing = $this->productEvents($product)->sole();
        $this->expectException(QueryException::class);
        DB::table('platform_notifications')->where('id', $existing->id)->update(['type' => 'something_else']);
    }

    public function test_the_model_keeps_type_and_subject_consistent(): void
    {
        $product = $this->featured();
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();
        $productEvent = $this->productEvents($product)->sole();
        $supplierEvent = $this->supplierEvents($this->supplier)->sole();

        // The service writes only the type's own subject column.
        $this->assertSame([$product->id, null], [$productEvent->product_id, $productEvent->supplier_id]);
        $this->assertSame([null, $this->supplier->id], [$supplierEvent->product_id, $supplierEvent->supplier_id]);

        $base = ['activation' => 7, 'title' => 't', 'body' => 'b'];
        foreach ([
            ['type' => 'product_featured', 'product_id' => $product->id, 'supplier_id' => $this->supplier->id],
            ['type' => 'product_featured', 'supplier_id' => $this->supplier->id],
            ['type' => 'product_featured'],
            ['type' => 'supplier_verified', 'supplier_id' => $this->supplier->id, 'product_id' => $product->id],
            ['type' => 'supplier_verified', 'product_id' => $product->id],
            ['type' => 'supplier_verified'],
            ['type' => 'something_else', 'product_id' => $product->id],
        ] as $invalid) {
            try {
                PlatformNotification::create($base + $invalid);
                $this->fail('An inconsistent notification must be rejected: '.json_encode($invalid));
            } catch (\LogicException) {
            }
        }

        // Type and subject never change after recording.
        foreach ([
            ['supplier_id' => $this->supplier->id],
            ['product_id' => null],
            ['product_id' => $this->product()->id],
            ['type' => 'supplier_verified', 'product_id' => null, 'supplier_id' => $this->supplier->id],
        ] as $change) {
            try {
                $productEvent->fresh()->forceFill($change)->save();
                $this->fail('Changing the type or subject must be rejected: '.json_encode($change));
            } catch (\LogicException) {
            }
        }

        $this->assertSame(2, PlatformNotification::count());
        $this->assertSame(
            ['product_featured', $product->id, null],
            [$productEvent->fresh()->type, $productEvent->fresh()->product_id, $productEvent->fresh()->supplier_id],
        );

        // Other columns can still be written.
        $productEvent->fresh()->forceFill(['push_attempts' => 1])->save();
        $this->assertSame(1, $productEvent->fresh()->push_attempts);
    }

    public function test_force_deleted_subjects_leave_consistent_rows_that_are_never_published(): void
    {
        // Published: a Product, a verified Supplier and that Supplier's Featured Product.
        $product = $this->featured();
        $otherSupplier = Supplier::factory()->create(['is_verified' => false]);
        $cascaded = $this->featured($this->product(['supplier_id' => $otherSupplier->id]));
        $this->admin('POST', "suppliers/{$otherSupplier->id}/verify")->assertOk();

        // Recorded only (hidden at activation), then force-deleted before it becomes visible.
        $hidden = $this->product();
        $this->admin('POST', "products/{$hidden->id}/hide")->assertOk();
        $this->schedule($hidden, -1, 48);
        $pending = $this->productEvents($hidden)->sole();
        $this->assertNull($pending->published_seq);

        $events = PlatformNotification::orderBy('id')->get();
        $this->assertCount(4, $events);
        $latest = $this->latestId();

        $this->admin('DELETE', "products/{$product->id}/force", ['confirm' => true])->assertOk();
        $this->admin('DELETE', "products/{$hidden->id}/force", ['confirm' => true])->assertOk();
        // The Supplier force delete also force-deletes its Products (both foreign keys null).
        $this->admin('DELETE', "suppliers/{$otherSupplier->id}/force", ['confirm' => true])->assertOk();
        $this->assertNull(Product::withTrashed()->find($cascaded->id));

        foreach ($events as $event) {
            $row = $event->fresh();
            $this->assertSame($event->type, $row->type, 'The type is kept.');
            $this->assertSame([null, null], [$row->product_id, $row->supplier_id]);
            $this->assertSame($event->published_seq, $row->published_seq);
        }

        // Never shown, counted, published or recorded again.
        $this->assertSame([], $this->feedIds());
        $this->assertSame(['new_count' => 0, 'latest_id' => $latest], $this->newCount(0));
        $this->assertSame(0, PlatformNotification::query()->withCurrentVisibleSubject()->count());
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());
        $this->assertNull($pending->fresh()->published_seq);

        // The historical rows stay writable for bookkeeping (the guard accepts NULL subjects).
        $pending->fresh()->forceFill(['push_attempts' => 2])->save();
        $this->assertSame(2, $pending->fresh()->push_attempts);
    }

    /**
     * MariaDB/MySQL only (SQLite serializes writers itself and ignores FOR UPDATE): while one
     * transaction has published, a second connection cannot take the publication lock, and it
     * sees neither the row nor the new last value until commit.
     */
    public function test_an_open_publication_holds_the_lock_against_other_connections(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Row locks are only enforced on MySQL/MariaDB.');
        }

        config(['database.connections.notification_lock_probe' => config('database.connections.'.DB::getDefaultConnection())]);
        $probe = fn () => DB::connection('notification_lock_probe');

        try {
            $this->assertCount(1, $probe()->select('SELECT id FROM platform_notification_locks WHERE id = 1 FOR UPDATE NOWAIT'));

            // RefreshDatabase keeps this test inside an open transaction: the lock stays held.
            $this->featured();

            try {
                $probe()->select('SELECT id FROM platform_notification_locks WHERE id = 1 FOR UPDATE NOWAIT');
                $this->fail('The publication lock must block other connections until commit.');
            } catch (QueryException $e) {
                // 1205 = lock wait timeout (MariaDB NOWAIT), 3572 = MySQL NOWAIT.
                $this->assertContains($e->errorInfo[1] ?? null, [1205, 3572], $e->getMessage());
            }

            $this->assertSame(0, (int) $probe()->table('platform_notification_locks')->value('last_published_seq'));
            $this->assertSame(0, $probe()->table('platform_notifications')->count());
        } finally {
            DB::disconnect('notification_lock_probe');
        }
    }

    public function test_feed_and_count_queries_do_not_grow_with_notifications(): void
    {
        $measure = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($url)->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $urls = ['/api/v1/public/notifications?limit=16', '/api/v1/public/notifications?paginate=0&limit=16', '/api/v1/public/notifications/new-count?after_id=0'];

        $this->featured();
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();
        $before = array_map($measure, $urls);

        foreach (range(2, 7) as $i) {
            $this->featured(name: "منتج {$i}");
            $supplier = Supplier::factory()->create(['is_verified' => false]);
            $this->admin('POST', "suppliers/{$supplier->id}/verify")->assertOk();
        }

        $this->assertSame($before, array_map($measure, $urls));
        $this->assertSame(14, $this->feed('?limit=16')->json('meta.count'));
    }

    public function test_internal_sequences_are_not_exposed_or_fillable(): void
    {
        $product = $this->featured();
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify")->assertOk();

        foreach ([
            $this->getJson("/api/v1/public/products/{$product->id}")->json('data'),
            $this->admin('GET', "products/{$product->id}")->json('data'),
            $this->getJson("/api/v1/public/suppliers/{$this->supplier->id}")->json('data'),
            $this->admin('GET', "suppliers/{$this->supplier->id}")->json('data'),
        ] as $data) {
            $this->assertArrayNotHasKey('featured_activation_seq', $data);
            $this->assertArrayNotHasKey('verification_seq', $data);
        }

        $this->assertNotContains('featured_activation_seq', (new Product)->getFillable());
        $this->assertNotContains('verification_seq', (new Supplier)->getFillable());
    }

    public function test_sync_is_scheduled_every_minute_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'notifications:sync'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_schema(): void
    {
        $this->assertTrue(Schema::hasIndex('platform_notifications', ['type', 'product_id', 'activation'], 'unique'));
        $this->assertTrue(Schema::hasIndex('platform_notifications', ['type', 'supplier_id', 'activation'], 'unique'));
        $this->assertTrue(Schema::hasIndex('platform_notifications', ['published_seq'], 'unique'));
        $this->assertTrue(Schema::hasColumns('platform_notifications', [
            'id', 'type', 'activation', 'product_id', 'supplier_id', 'title', 'body', 'published_seq',
            'published_at', 'pushed_at', 'push_attempts', 'push_last_attempted_at', 'created_at', 'updated_at',
        ]));
        $this->assertFalse(Schema::hasColumn('platform_notifications', 'subject_id'));
        $this->assertFalse(Schema::hasColumn('platform_notifications', 'read_at'));
        $this->assertTrue(Schema::hasColumns('platform_notification_locks', ['id', 'last_published_seq']));
        $this->assertTrue(Schema::hasColumn('products', 'featured_activation_seq'));
        $this->assertTrue(Schema::hasColumn('suppliers', 'verification_seq'));
        $this->assertFalse(Schema::hasTable('notifications'));
    }

    /**
     * Both drivers: the guard refuses BEFORE any DDL, so nothing is committed on MariaDB.
     */
    public function test_activation_migration_rollback_is_refused_while_notifications_exist(): void
    {
        $product = $this->featured();
        $migration = require database_path('migrations/2026_10_15_200000_add_activation_sequences_to_products_and_suppliers.php');

        try {
            $migration->down();
            $this->fail('Rolling back the activation sequences with notifications present must be refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('platform_notifications has rows', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('products', 'featured_activation_seq'));
        $this->assertTrue(Schema::hasColumn('suppliers', 'verification_seq'));
        $this->assertSame(1, $product->fresh()->featured_activation_seq);
        $this->assertSame(1, PlatformNotification::count());
    }

    /**
     * SQLite only (DDL inside the test transaction): with no notification rows, both Phase 2
     * migrations roll back in order (activation numbers, then the feed tables and their
     * guard triggers) and migrate again. MariaDB is verified separately on a disposable DB.
     */
    public function test_notification_migrations_roll_back_and_reapply_cleanly(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Re-running DDL inside the test transaction is SQLite-only.');
        }

        $activation = require database_path('migrations/2026_10_15_200000_add_activation_sequences_to_products_and_suppliers.php');
        $feed = require database_path('migrations/2026_10_15_100000_create_platform_notifications_table.php');
        $triggers = fn () => DB::table('sqlite_master')->where('type', 'trigger')->where('name', 'like', 'platform_notifications%')->pluck('name')->sort()->values()->all();
        $this->assertSame(['platform_notifications_subject_check_insert', 'platform_notifications_subject_check_update'], $triggers());

        $activation->down();
        $feed->down();

        $this->assertFalse(Schema::hasTable('platform_notifications'));
        $this->assertFalse(Schema::hasTable('platform_notification_locks'));
        $this->assertFalse(Schema::hasColumn('products', 'featured_activation_seq'));
        $this->assertSame([], $triggers());
        $this->assertTrue(Schema::hasTable('products') && Schema::hasTable('suppliers'));

        $feed->up();
        $activation->up();

        $this->assertSame(['platform_notifications_subject_check_insert', 'platform_notifications_subject_check_update'], $triggers());
        $this->featured();
        $this->assertSame(1, PlatformNotification::sole()->published_seq);
    }

    /**
     * SQLite only: the activation migration is re-run inside the test transaction (MariaDB
     * DDL would commit it; the MariaDB run of this migration is verified separately).
     */
    public function test_activation_migration_backfills_only_valid_future_schedules(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Re-running DDL inside the test transaction is SQLite-only.');
        }

        $migration = require database_path('migrations/2026_10_15_200000_add_activation_sequences_to_products_and_suppliers.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('products', 'featured_activation_seq'));

        $make = fn (?string $from, ?string $until, ?string $cancelled = null) => DB::table('products')->insertGetId([
            'supplier_id' => $this->supplier->id, 'category_id' => $this->category->id, 'name' => 'p', 'price' => 1,
            'featured_from' => $from, 'featured_until' => $until, 'featured_cancelled_at' => $cancelled,
            'is_visible' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $at = fn (int $hours) => now()->addHours($hours)->format('Y-m-d H:i:s');

        $future = $make($at(2), $at(5));
        $exactlyNow = $make($at(0), $at(5));
        $active = $make($at(-1), $at(5));
        $expired = $make($at(-5), $at(-1));
        $cancelled = $make($at(2), $at(5), $at(-1));
        $inverted = $make($at(5), $at(2));
        $none = $make(null, null);
        $verified = Supplier::factory()->create(['is_verified' => true]);

        $migration->up();

        $seq = fn (int $id) => (int) DB::table('products')->where('id', $id)->value('featured_activation_seq');
        $this->assertSame(1, $seq($future));
        foreach ([$exactlyNow, $active, $expired, $cancelled, $inverted, $none] as $id) {
            $this->assertSame(0, $seq($id));
        }
        $this->assertSame(0, (int) DB::table('suppliers')->where('id', $verified->id)->value('verification_seq'));
        $this->assertSame(0, PlatformNotification::count(), 'The migration creates no notification.');

        // The backfilled schedule is published exactly once when it starts.
        $this->travel(3)->hours();
        $this->assertSame(['recorded' => 1, 'published' => 1], $this->sync());
        $this->assertSame(['recorded' => 0, 'published' => 0], $this->sync());
        $this->assertSame($future, PlatformNotification::sole()->product_id);
    }
}
