<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\SupplierCatalog;
use App\Services\CatalogDeliveryService;
use App\Services\CatalogGenerationService;
use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\CatalogSnapshotLoader;
use App\Support\Catalog\Content\CatalogContentFingerprint;
use App\Support\Catalog\Content\CatalogContentKey;
use App\Support\Catalog\Generation\CatalogRenderBudget;
use App\Support\Catalog\Html\CatalogAssets;
use App\Support\Catalog\Html\CatalogHtmlBuilder;
use App\Support\Catalog\Pdf\CatalogPdfRenderer;
use App\Support\Catalog\Pdf\PdfRenderResult;
use App\Support\CatalogDelivery\CatalogDownloadName;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\MinimalPdf;
use Tests\TestCase;

/**
 * S7: public supplier catalog API — request (POST), Smart Polling status (GET) and verified
 * download, on top of S6. No real Cloudflare request is ever sent: the renderer is a local stub
 * (end-to-end tests) or not involved at all (published rows are written directly).
 */
class SupplierCatalogApiTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $t;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Storage::fake('catalogs');
        Http::preventStrayRequests();
        // Lock waits and worker pacing advance the (frozen) test clock instead of sleeping.
        Sleep::fake(syncWithCarbon: true);
        $unlimited = ['status' => 1000, 'eligibility' => 1000, 'request' => 1000, 'download' => 1000];
        config([
            'mr_ashraf.catalog.enabled' => true,
            'mr_ashraf.catalog.public.rate_limits' => $unlimited,
            'mr_ashraf.catalog.public.client_rate_limits' => $unlimited,
            // Renderer "configured" (generation not blocked); stray HTTP requests are prevented.
            'services.cloudflare_browser_run.account_id' => 'test-account',
            'services.cloudflare_browser_run.token' => 'test-token',
        ]);
        $this->t = CarbonImmutable::parse('2026-06-10 12:00:00', 'UTC');
        $this->travelTo($this->t);
    }

    // ---------------------------------------------------------------------------- helpers

    private function jpeg(): string
    {
        $im = imagecreatetruecolor(400, 300);
        imagefill($im, 0, 0, imagecolorallocate($im, random_int(0, 255), 80, 40));
        ob_start();
        imagejpeg($im, null, 80);

        return (string) ob_get_clean();
    }

    private function file(string $directory): string
    {
        $path = $directory.'/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, $this->jpeg());

        return $path;
    }

    /**
     * A ready catalog ($count eligible Products in one Parent). With $featured, product 1 is
     * Featured from 2026-06-01 until 2026-07-01 00:00:00 (inclusive).
     *
     * @return array{0: Supplier, 1: list<Product>}
     */
    private function catalog(int $count = 8, bool $featured = false, string $createdAt = '2023-03-01 08:00:00', string $name = 'الرواد للأثاث'): array
    {
        $supplier = Supplier::factory()->create([
            'name' => $name,
            'logo' => $this->file('suppliers/logos'), 'catalog_cover' => $this->file('suppliers/catalog_covers'),
            'created_at' => $createdAt,
        ]);
        $parent = Category::factory()->create(['image' => $this->file('categories')]);

        $products = [];
        foreach (range(1, $count) as $i) {
            $products[] = $product = Product::factory()->create([
                'supplier_id' => $supplier->id, 'category_id' => $parent->id, 'name' => "منتج {$i}",
                'created_at' => CarbonImmutable::parse('2026-01-01')->addDays($i),
            ] + ($featured && $i === 1 ? ['featured_from' => '2026-06-01 00:00:00', 'featured_until' => '2026-07-01 00:00:00'] : []));
            ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => true]);
        }

        return [$supplier, $products];
    }

    private function currentKey(Supplier $supplier): CatalogContentKey
    {
        $result = app(CatalogReadiness::class)->evaluate($supplier->id, now());
        $this->assertTrue($result->available, 'the test catalog must be ready');

        return app(CatalogContentFingerprint::class)->key($result->snapshot, app(CatalogPlanner::class)->plan($result->snapshot));
    }

    /**
     * Writes a published catalog for the CURRENT content (as S6 would): a private file and an
     * idle row. Returns the relative path.
     */
    private function publish(Supplier $supplier, ?string $bytes = null, array $row = []): string
    {
        $key = $this->currentKey($supplier);
        $bytes ??= MinimalPdf::pages(3, MinimalPdf::CHROME_A4);
        $path = 'pdfs/'.$supplier->id.'/'.substr($key->hash, 0, 16).'-'.bin2hex(random_bytes(16)).'.pdf';
        Storage::disk('catalogs')->put($path, $bytes);

        DB::table('supplier_catalogs')->updateOrInsert(['supplier_id' => $supplier->id], $row + [
            'pdf_path' => $path, 'pdf_content_hash' => $key->hash, 'pdf_schema' => $key->schema,
            'pdf_bytes' => strlen($bytes), 'pdf_sha256' => hash('sha256', $bytes), 'pdf_pages' => 3,
            'pdf_valid_until' => $key->validUntil, 'published_at' => now(),
            'status' => SupplierCatalog::STATUS_IDLE, 'request_seq' => 1, 'claimed_seq' => 1, 'requested_key' => $key->hash,
            'requested_at' => now(), 'lease_token' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $path;
    }

    private function row(Supplier $supplier): ?SupplierCatalog
    {
        return SupplierCatalog::query()->where('supplier_id', $supplier->id)->first();
    }

    private function setRow(Supplier $supplier, array $values): void
    {
        DB::table('supplier_catalogs')->updateOrInsert(['supplier_id' => $supplier->id], $values + [
            'status' => SupplierCatalog::STATUS_IDLE, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function base(Supplier|int $supplier): string
    {
        return '/api/v1/public/suppliers/'.($supplier instanceof Supplier ? $supplier->id : $supplier).'/catalog';
    }

    private function catalogStatus(Supplier $supplier): TestResponse
    {
        return $this->getJson($this->base($supplier));
    }

    private function requestCatalog(Supplier $supplier): TestResponse
    {
        return $this->postJson($this->base($supplier));
    }

    private function download(Supplier $supplier, array $headers = []): TestResponse
    {
        return $this->get($this->base($supplier).'/download', $headers);
    }

    private function eligibility(Supplier $supplier): TestResponse
    {
        return $this->getJson($this->base($supplier).'/eligibility');
    }

    /**
     * Catalogs failing one readiness rule each, with the expected public reason and message.
     *
     * @return array<string, array{0: Closure(): Supplier, 1: string, 2: string}>
     */
    private function ineligibleCases(): array
    {
        $images = 'الكتالوج غير متاح لهذا المورد حالياً.';

        return [
            'seven products' => [fn () => $this->catalog(7, name: 'سبعة')[0], 'not_enough_products', 'لا يتوفر عدد كافٍ من المنتجات لإنشاء كتالوج لهذا المورد.'],
            'no supplier logo' => [function () {
                [$s] = $this->catalog(name: 'بدون شعار');
                $s->update(['logo' => null]);

                return $s;
            }, 'missing_required_images', $images],
            'no parent category image (TOC and cover page)' => [function () {
                [$s, $p] = $this->catalog(name: 'بدون صورة قسم');
                Category::query()->whereKey($p[0]->category_id)->update(['image' => null]);

                return $s;
            }, 'missing_required_images', $images],
            'missing product image file' => [function () {
                [$s, $p] = $this->catalog(name: 'صورة مفقودة');
                Storage::disk('public')->delete(ProductImage::query()->where('product_id', $p[4]->id)->value('path'));

                return $s;
            }, 'missing_required_images', $images],
            'product without any image' => [function () {
                [$s, $p] = $this->catalog(name: 'منتج بلا صور');
                ProductImage::query()->where('product_id', $p[2]->id)->delete();

                return $s;
            }, 'missing_required_images', $images],
            'invalid product image path' => [function () {
                [$s, $p] = $this->catalog(name: 'مسار غير صالح');
                ProductImage::query()->where('product_id', $p[3]->id)->update(['path' => '../../.env']);

                return $s;
            }, 'missing_required_images', $images],
        ];
    }

    /** Stub renderer (no HTTP): writes a valid A4 PDF with one page per rendered section. */
    private function stubRenderer(?Closure $during = null): void
    {
        $this->app->instance(CatalogPdfRenderer::class, new class($during) implements CatalogPdfRenderer
        {
            public function __construct(private ?Closure $during) {}

            public function configured(): bool
            {
                return true;
            }

            public function render(string $html, string $targetPath): PdfRenderResult
            {
                if ($this->during) {
                    ($this->during)();
                }
                file_put_contents($targetPath, MinimalPdf::pages(substr_count($html, '<section class="catalog-page '), MinimalPdf::CHROME_A4));

                return new PdfRenderResult(PdfRenderResult::OK, 'ok', 200, browserMs: 100, durationMs: 5);
            }
        });
    }

    /** @return list<string> SQL of every write captured while $run runs */
    private function writesDuring(Closure $run): array
    {
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $run();

        return $writes;
    }

    private function assertState(TestResponse $response, int $status, string $state, string $action, array $extra = []): void
    {
        $response->assertStatus($status)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.state', $state)
            ->assertJsonPath('data.action', $action);
        foreach ($extra as $path => $value) {
            $response->assertJsonPath("data.{$path}", $value);
        }
        $this->assertSame(['state', 'action', 'poll_after_seconds', 'retry_after_seconds', 'reason_code', 'download_url', 'catalog'], array_keys($response->json('data')));
    }

    // ---------------------------------------------------------------------- request (POST)

    public function test_the_first_request_queues_exactly_one_generation(): void
    {
        [$supplier] = $this->catalog();

        $response = $this->requestCatalog($supplier);

        $this->assertState($response, 202, 'queued', 'poll', ['poll_after_seconds' => 5, 'reason_code' => null, 'download_url' => null, 'catalog' => null]);
        $response->assertHeader('Retry-After', '5')->assertJsonPath('message', 'جاري تجهيز الكتالوج.');
        $this->assertSame(1, SupplierCatalog::query()->count());
        $row = $this->row($supplier);
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $row->status);
        $this->assertSame(1, $row->request_seq);
        $this->assertSame($this->currentKey($supplier)->hash, $row->requested_key);
    }

    public function test_a_repeated_request_for_the_same_content_keeps_the_queue_position_and_sequence(): void
    {
        [$supplier] = $this->catalog();
        $this->requestCatalog($supplier)->assertStatus(202);
        $before = $this->row($supplier);

        $this->travel(30)->seconds();
        $writes = $this->writesDuring(fn () => $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll'));

        $this->assertSame([], $writes);
        $after = $this->row($supplier);
        $this->assertSame($before->request_seq, $after->request_seq);
        $this->assertTrue($before->requested_at->equalTo($after->requested_at));
        $this->assertTrue($before->updated_at->equalTo($after->updated_at));
    }

    public function test_a_request_for_changed_content_updates_the_pending_request(): void
    {
        [$supplier, $products] = $this->catalog();
        $this->requestCatalog($supplier);
        $products[0]->update(['price' => 999]);

        $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll');

        $row = $this->row($supplier);
        $this->assertSame(2, $row->request_seq);
        $this->assertSame($this->currentKey($supplier)->hash, $row->requested_key);
    }

    public function test_a_ready_catalog_is_returned_at_once_without_any_write(): void
    {
        [$supplier] = $this->catalog();
        $this->publish($supplier);
        $before = $this->row($supplier)->getAttributes();

        $writes = $this->writesDuring(function () use ($supplier) {
            $response = $this->requestCatalog($supplier);
            $this->assertState($response, 200, 'ready', 'download', [
                'download_url' => url($this->base($supplier).'/download'),
                'catalog.pages' => 3,
                'catalog.file_name' => 'الرواد للأثاث-كتالوج-mr ashraf.pdf',
            ]);
            $response->assertHeaderMissing('Retry-After')->assertJsonPath('message', 'الكتالوج جاهز للتحميل.');
        });

        $this->assertSame([], $writes);
        $this->assertSame($before, $this->row($supplier)->getAttributes());
    }

    #[RunInSeparateProcess]
    public function test_concurrent_requests_coalesce_into_one_row_and_one_generation(): void
    {
        [$supplier] = $this->catalog();
        $this->stubRenderer();

        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson($this->base($supplier))->assertStatus(202);
        }
        $this->assertSame(1, SupplierCatalog::query()->count());
        $this->assertSame(1, $this->row($supplier)->request_seq);

        $this->assertSame('published', app(CatalogGenerationService::class)->processNext()['status']);
        $this->assertSame('nothing_to_do', app(CatalogGenerationService::class)->processNext()['status']);
        $this->assertSame(1, $this->row($supplier)->lease_token, 'exactly one claim');

        $this->assertState($this->requestCatalog($supplier), 200, 'ready', 'download');
    }

    // ------------------------------------------------------------------------ status (GET)

    public function test_status_is_read_only_and_never_builds_the_catalog(): void
    {
        [$supplier] = $this->catalog();
        $this->publish($supplier);
        [$queuedSupplier] = $this->catalog(name: 'معرض آخر');
        $this->setRow($queuedSupplier, ['status' => SupplierCatalog::STATUS_QUEUED, 'request_seq' => 1, 'requested_at' => now()]);

        foreach ([
            CatalogReadiness::class => ['evaluate'],
            CatalogSnapshotLoader::class => ['load'],
            CatalogPlanner::class => ['plan'],
            CatalogContentFingerprint::class => ['key', 'canonical'],
            CatalogGenerationService::class => ['request', 'processNext'],
        ] as $class => $methods) {
            $this->mock($class)->shouldNotReceive(...$methods);
        }

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->assertState($this->catalogStatus($supplier), 200, 'ready', 'download');
        $this->assertState($this->catalogStatus($queuedSupplier), 200, 'queued', 'poll');

        $this->assertNotSame([], $queries);
        foreach ($queries as $sql) {
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
        }
        $this->assertLessThanOrEqual(8, count($queries), 'two status reads: supplier + row (+ pause usage and queue count when queued)');
    }

    public function test_every_row_state_maps_to_its_public_state(): void
    {
        [$supplier] = $this->catalog();
        $now = CarbonImmutable::now();

        $this->assertState($this->catalogStatus($supplier), 200, 'not_requested', 'request', ['reason_code' => null]);
        $this->catalogStatus($supplier)->assertJsonPath('message', 'يرجى طلب الكتالوج.');

        $preparing = 'جاري تجهيز الكتالوج.';
        $longWait = 'تجهيز الكتالوج يستغرق وقتاً أطول من المعتاد. يرجى المحاولة لاحقاً.';
        $paused = 'خدمة تجهيز الكتالوج غير متاحة مؤقتاً. يرجى المحاولة لاحقاً.';
        $failed = 'تعذر تجهيز الكتالوج حالياً. يرجى المحاولة لاحقاً.';
        $cases = [
            'queued, due' => [['status' => 'queued', 'requested_at' => $now, 'next_attempt_at' => null], 'queued', 'poll', ['poll_after_seconds' => 5, 'reason_code' => null], $preparing, '5'],
            'queued, backoff 12 s' => [['status' => 'queued', 'requested_at' => $now, 'next_attempt_at' => $now->addSeconds(12)], 'queued', 'poll', ['poll_after_seconds' => 12], $preparing, '12'],
            'queued, backoff 60 s' => [['status' => 'queued', 'requested_at' => $now, 'next_attempt_at' => $now->addSeconds(60)], 'queued', 'poll', ['poll_after_seconds' => 30], $preparing, '30'],
            'queued, backoff 300 s' => [['status' => 'queued', 'requested_at' => $now, 'next_attempt_at' => $now->addSeconds(300)], 'queued', 'poll', ['poll_after_seconds' => 30], $preparing, '30'],
            'queued, backoff 900 s' => [['status' => 'queued', 'requested_at' => $now, 'next_attempt_at' => $now->addSeconds(900)], 'delayed', 'stop', ['retry_after_seconds' => 900, 'reason_code' => 'long_wait'], $longWait, '900'],
            'queued, not claimed long after' => [['status' => 'queued', 'requested_at' => $now->subSeconds(400), 'updated_at' => $now->subSeconds(400), 'next_attempt_at' => null], 'delayed', 'stop', ['retry_after_seconds' => 180, 'reason_code' => 'temporarily_unavailable'], $paused, '180'],
            'generating' => [['status' => 'generating', 'lease_expires_at' => $now->addSeconds(500)], 'generating', 'poll', ['poll_after_seconds' => 5], $preparing, '5'],
            'generating, lease long expired' => [['status' => 'generating', 'lease_expires_at' => $now->subSeconds(200)], 'delayed', 'stop', ['reason_code' => 'temporarily_unavailable'], $paused, '180'],
            'failed, cooldown' => [['status' => 'failed', 'next_attempt_at' => $now->addSeconds(3600)], 'failed', 'stop', ['retry_after_seconds' => 3600, 'reason_code' => 'generation_failed'], $failed, '3600'],
            'failed, cooldown over' => [['status' => 'failed', 'next_attempt_at' => $now->subSecond()], 'failed', 'request', ['retry_after_seconds' => null, 'reason_code' => 'generation_failed'], $failed, null],
            'idle, not ready' => [['status' => 'idle', 'last_error_code' => 'not_ready', 'pdf_path' => null], 'unavailable', 'stop', ['reason_code' => 'not_eligible'], 'الكتالوج غير متاح لهذا المورد حالياً.', null],
        ];
        foreach ($cases as $label => [$row, $state, $action, $extra, $message, $retryAfter]) {
            $this->setRow($supplier, $row + ['next_attempt_at' => null, 'lease_expires_at' => null, 'last_error_code' => null, 'updated_at' => $now]);
            $response = $this->catalogStatus($supplier);
            $this->assertSame($state, $response->json('data.state'), $label);
            $this->assertState($response, 200, $state, $action, $extra);
            $this->assertSame($message, $response->json('message'), $label);
            $this->assertSame($retryAfter, $response->headers->get('Retry-After'), $label);
        }

        // Published: ready (a hint); expired validity: not_requested.
        $this->publish($supplier, row: ['last_error_code' => null, 'next_attempt_at' => null, 'lease_expires_at' => null]);
        $this->assertState($this->catalogStatus($supplier), 200, 'ready', 'download', ['catalog.file_name' => 'الرواد للأثاث-كتالوج-mr ashraf.pdf']);
        $this->setRow($supplier, ['pdf_valid_until' => $now]);
        $this->assertState($this->catalogStatus($supplier), 200, 'not_requested', 'request');

        config(['mr_ashraf.catalog.enabled' => false]);
        $this->assertState($this->catalogStatus($supplier), 200, 'unavailable', 'stop', ['reason_code' => 'temporarily_unavailable']);
    }

    public function test_a_long_queue_and_a_paused_renderer_are_reported_as_delayed_not_failed(): void
    {
        [$supplier] = $this->catalog();
        $now = CarbonImmutable::now();
        foreach (range(1, 3) as $i) {
            [$other] = $this->catalog(name: "معرض {$i}");
            $this->setRow($other, ['status' => 'queued', 'requested_at' => $now->subSeconds(1000 - $i)]);
        }
        $this->setRow($supplier, ['status' => 'queued', 'requested_at' => $now]);

        // 3 catalogs ahead, one per minute: a known 180 s, inside the window: keep polling.
        $this->assertState($this->catalogStatus($supplier), 200, 'queued', 'poll', ['poll_after_seconds' => 30, 'reason_code' => null]);

        // Waiting past the stall threshold is not a stall while the worker is active (it
        // transitioned another row 30 s ago) ...
        $this->setRow($supplier, ['status' => 'queued', 'requested_at' => $now->subSeconds(300), 'updated_at' => $now->subSeconds(300)]);
        DB::table('supplier_catalogs')->where('supplier_id', '!=', $supplier->id)->limit(1)->update(['last_error_at' => $now->subSeconds(30)]);
        $this->assertState($this->catalogStatus($supplier), 200, 'queued', 'poll');
        // ... but it is once the worker has shown no activity for longer than the threshold.
        DB::table('supplier_catalogs')->update(['last_error_at' => $now->subSeconds(181)]);
        $this->assertState($this->catalogStatus($supplier), 200, 'delayed', 'stop', ['retry_after_seconds' => 180, 'reason_code' => 'temporarily_unavailable']);

        // Daily render budget exhausted: no request before the next UTC day + 5 min.
        DB::table('supplier_catalogs')->where('supplier_id', '!=', $supplier->id)->delete();
        $this->setRow($supplier, ['status' => 'queued', 'requested_at' => $now, 'updated_at' => $now]);
        DB::table('catalog_render_usage')->insert(['day' => $now->toDateString(), 'reserved_ms' => 540_000, 'requests' => 99, 'updated_at' => $now]);
        $until = $now->utc()->startOfDay()->addDay()->addSeconds(300);
        $this->assertState($this->catalogStatus($supplier), 200, 'delayed', 'stop', [
            'retry_after_seconds' => $until->getTimestamp() - $now->getTimestamp(), 'reason_code' => 'temporarily_unavailable',
        ]);
    }

    public function test_the_polling_window_separates_known_long_waits_from_ordinary_polling(): void
    {
        [$supplier] = $this->catalog();
        $now = CarbonImmutable::now();
        $status = fn () => $this->catalogStatus($supplier);

        // Retry backoff (exact): stop only beyond the 600 s window.
        foreach ([599 => ['queued', 'poll'], 600 => ['queued', 'poll'], 601 => ['delayed', 'stop']] as $seconds => [$state, $action]) {
            $this->setRow($supplier, ['status' => 'queued', 'requested_at' => $now, 'next_attempt_at' => $now->addSeconds($seconds)]);
            $this->assertState($status(), 200, $state, $action, $action === 'poll'
                ? ['poll_after_seconds' => 30, 'retry_after_seconds' => null]
                : ['poll_after_seconds' => null, 'retry_after_seconds' => 601, 'reason_code' => 'long_wait']);
        }

        // Queue position: 10 catalogs ahead = a known 600 s (poll), 11 = 660 s (stop).
        $this->setRow($supplier, ['status' => 'queued', 'requested_at' => $now, 'next_attempt_at' => null]);
        foreach (range(1, 11) as $i) {
            [$other] = $this->catalog(name: "معرض {$i}");
            $this->setRow($other, ['status' => 'queued', 'requested_at' => $now->subSeconds(20 - $i)]);
            if ($i === 10) {
                $this->assertState($status(), 200, 'queued', 'poll', ['poll_after_seconds' => 30]);
            }
        }
        $this->assertState($status(), 200, 'delayed', 'stop', ['retry_after_seconds' => 660, 'reason_code' => 'long_wait']);
        $status()->assertHeader('Retry-After', '660');
        DB::table('supplier_catalogs')->where('supplier_id', '!=', $supplier->id)->delete();

        // Renderer pause (cache, exact): inside the window keep polling, beyond it stop.
        $budget = app(CatalogRenderBudget::class);
        $budget->pause(120, $now);
        $this->assertState($status(), 200, 'queued', 'poll', ['poll_after_seconds' => 30]);
        $budget->pause(700, $now);
        $this->assertState($status(), 200, 'delayed', 'stop', ['retry_after_seconds' => 700, 'reason_code' => 'temporarily_unavailable']);
        Cache::flush();

        // A pause inside the window plus the queue behind it beyond: a long wait, not a pause.
        $budget->pause(500, $now);
        foreach (range(1, 2) as $i) {
            [$other] = $this->catalog(name: "صف {$i}");
            $this->setRow($other, ['status' => 'queued', 'requested_at' => $now->subSeconds(10 + $i)]);
        }
        $this->assertState($status(), 200, 'delayed', 'stop', ['retry_after_seconds' => 620, 'reason_code' => 'long_wait']);
    }

    public function test_an_ended_renderer_pause_gives_the_worker_the_full_stall_threshold_to_resume(): void
    {
        [$supplier] = $this->catalog();
        [$first] = $this->catalog(name: 'الأول في الطابور');
        $t = CarbonImmutable::now();
        // Requested long before the pause; nothing else in the database shows worker activity.
        $this->setRow($supplier, ['status' => 'queued', 'requested_at' => $t->subSeconds(1800), 'updated_at' => $t->subSeconds(1800)]);
        $status = fn () => $this->catalogStatus($supplier);

        // 429: the worker deferred the first row until the pause end (as S6 does) and paused all.
        $this->setRow($first, ['status' => 'queued', 'requested_at' => $t->subSeconds(1900), 'next_attempt_at' => $t->addSeconds(900),
            'last_error_code' => 'renderer_http_429', 'last_error_at' => $t->subSeconds(1000), 'updated_at' => $t->subSeconds(1000)]);
        app(CatalogRenderBudget::class)->pause(900, $t);
        $this->assertState($status(), 200, 'delayed', 'stop', ['reason_code' => 'temporarily_unavailable']);

        $this->travelTo($t->addSeconds(901));
        $this->assertState($status(), 200, 'queued', 'poll', ['poll_after_seconds' => 30]);
        $this->travelTo($t->addSeconds(900 + 180));
        $this->assertState($status(), 200, 'queued', 'poll');
        $this->travelTo($t->addSeconds(900 + 181)); // the cached pause value is long gone too
        $this->assertState($status(), 200, 'delayed', 'stop', ['reason_code' => 'temporarily_unavailable', 'retry_after_seconds' => 180]);

        // The next cron run claims the first row: activity again, no stall.
        $this->setRow($first, ['status' => 'generating', 'next_attempt_at' => null, 'lease_expires_at' => now()->addSeconds(600), 'generation_started_at' => now()]);
        $this->assertState($status(), 200, 'queued', 'poll');
    }

    public function test_an_ended_authentication_pause_never_reports_a_stall_too_early(): void
    {
        [$supplier] = $this->catalog();
        [$failing] = $this->catalog(name: 'رفض المصادقة');
        $t = CarbonImmutable::now();
        $this->setRow($supplier, ['status' => 'queued', 'requested_at' => $t->subSeconds(600), 'updated_at' => $t->subSeconds(600)]);
        // A 401 (as S6 records it): the row retries after 60 s, the renderer pauses for an hour.
        $this->setRow($failing, ['status' => 'queued', 'requested_at' => $t->subSeconds(700), 'next_attempt_at' => $t->addSeconds(60),
            'last_error_code' => 'renderer_http_401:10000', 'last_error_at' => $t, 'updated_at' => $t]);
        app(CatalogRenderBudget::class)->pause(3600, $t);
        $this->assertState($this->catalogStatus($supplier), 200, 'delayed', 'stop', ['retry_after_seconds' => 3600, 'reason_code' => 'temporarily_unavailable']);

        foreach ([3601 => 'poll', 3600 + 180 => 'poll', 3600 + 181 => 'stop'] as $offset => $action) {
            $this->travelTo($t->addSeconds($offset));
            $this->assertState($this->catalogStatus($supplier), 200, $action === 'poll' ? 'queued' : 'delayed', $action);
        }
    }

    public function test_the_daily_budget_reset_gives_the_worker_the_full_stall_threshold(): void
    {
        [$supplier] = $this->catalog();
        $this->travelTo(CarbonImmutable::parse('2026-06-10 23:50:00', 'UTC'));
        $this->setRow($supplier, ['status' => 'queued', 'requested_at' => now(), 'updated_at' => now()]);
        DB::table('catalog_render_usage')->insert(['day' => '2026-06-10', 'reserved_ms' => 540_000, 'requests' => 99, 'updated_at' => now()]);
        $this->assertState($this->catalogStatus($supplier), 200, 'delayed', 'stop', ['retry_after_seconds' => 900, 'reason_code' => 'temporarily_unavailable']);

        // New UTC day: the budget is available again at midnight ...
        foreach (['2026-06-11 00:03:00' => 'poll', '2026-06-11 00:03:01' => 'stop'] as $at => $action) {
            $this->travelTo(CarbonImmutable::parse($at, 'UTC'));
            $this->assertState($this->catalogStatus($supplier), 200, $action === 'poll' ? 'queued' : 'delayed', $action);
        }

        // ... or, after a refused reservation (cached pause until 00:05), 300 s later.
        $this->travelTo(CarbonImmutable::parse('2026-06-10 23:59:00', 'UTC'));
        app(CatalogRenderBudget::class)->pause(360, now());
        foreach (['2026-06-11 00:04:59' => 'poll', '2026-06-11 00:08:00' => 'poll', '2026-06-11 00:08:01' => 'stop'] as $at => $action) {
            $this->travelTo(CarbonImmutable::parse($at, 'UTC'));
            $this->assertState($this->catalogStatus($supplier), 200, $action === 'poll' ? 'queued' : 'delayed', $action);
        }
    }

    // ------------------------------------------------------------------- freshness (download)

    public function test_a_ready_status_followed_by_a_data_change_downloads_202_and_requests_the_new_content(): void
    {
        [$supplier, $products] = $this->catalog();
        $this->publish($supplier);
        $this->assertState($this->catalogStatus($supplier), 200, 'ready', 'download');

        $products[2]->update(['price' => 12345]);

        $response = $this->download($supplier);
        $this->assertState($response, 202, 'queued', 'poll');
        $this->assertStringStartsWith('application/json', $response->headers->get('Content-Type'));
        $this->assertSame($this->currentKey($supplier)->hash, $this->row($supplier)->requested_key);
        $this->assertState($this->catalogStatus($supplier), 200, 'queued', 'poll');
    }

    public function test_no_stale_pdf_is_served_after_any_catalog_change(): void
    {
        $changes = [
            'price' => fn (Supplier $s, array $p) => $p[0]->update(['price' => 777]),
            'product name' => fn (Supplier $s, array $p) => $p[3]->update(['name' => 'اسم جديد']),
            'primary image replaced' => fn (Supplier $s, array $p) => ProductImage::query()->where('product_id', $p[1]->id)->update(['path' => $this->file('product_images')]),
            'supplier name' => fn (Supplier $s, array $p) => $s->update(['name' => 'اسم المورد الجديد']),
            'ninth product added' => fn (Supplier $s, array $p) => ProductImage::create([
                'product_id' => Product::factory()->create(['supplier_id' => $s->id, 'category_id' => $p[0]->category_id])->id,
                'path' => $this->file('product_images'), 'is_primary' => true,
            ]),
        ];

        foreach ($changes as $label => $change) {
            [$supplier, $products] = $this->catalog(name: "مورد {$label}");
            $this->publish($supplier);
            $this->download($supplier)->assertOk();

            $change($supplier->fresh(), $products);

            $response = $this->download($supplier);
            $this->assertSame(202, $response->getStatusCode(), $label);
            $this->assertNull($response->headers->get('Content-Disposition'), $label);
        }
    }

    public function test_featured_boundaries_invalidate_the_pdf(): void
    {
        [$supplier] = $this->catalog(featured: true);
        $this->publish($supplier);
        $this->assertSame('2026-07-01 00:00:01', $this->row($supplier)->pdf_valid_until->format('Y-m-d H:i:s'));

        $this->travelTo('2026-07-01 00:00:00');
        $this->download($supplier)->assertOk();

        $this->travelTo('2026-07-01 00:00:01');
        $this->assertState($this->download($supplier), 202, 'queued', 'poll');
    }

    public function test_cairo_year_and_membership_boundaries_invalidate_the_pdf(): void
    {
        // Cairo is UTC+2 in December: the cover year changes at 22:00:00 UTC.
        [$year] = $this->catalog(createdAt: '2023-12-31 23:00:00', name: 'مورد السنة');
        $this->publish($year);
        $this->travelTo('2026-12-31 21:59:59');
        $this->download($year)->assertOk();
        $this->travelTo('2026-12-31 22:00:00');
        $this->assertState($this->download($year), 202, 'queued', 'poll');

        // Membership years change at the exact anniversary instant (UTC).
        $this->travelTo($this->t);
        [$member] = $this->catalog(createdAt: '2023-08-01 08:00:00', name: 'مورد العضوية');
        $this->publish($member);
        $this->travelTo('2026-08-01 07:59:59');
        $this->download($member)->assertOk();
        $this->travelTo('2026-08-01 08:00:00');
        $this->assertState($this->download($member), 202, 'queued', 'poll');
    }

    // ----------------------------------------------------------------- unusable files, repair

    public function test_a_missing_file_is_repaired_with_one_keyless_request(): void
    {
        [$supplier] = $this->catalog();
        $path = $this->publish($supplier);
        Storage::disk('catalogs')->delete($path);
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message;
        });

        $this->assertState($this->catalogStatus($supplier), 200, 'not_requested', 'request');
        $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll');

        $row = $this->row($supplier);
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $row->status);
        $this->assertSame(2, $row->request_seq);
        $this->assertNull($row->requested_key);
        $this->assertContains('catalog.repair_requested', $logged);
        $this->assertIsInt(Cache::get('catalog:repair:'.$supplier->id));
    }

    public function test_a_file_with_the_wrong_size_is_never_served_and_is_repaired(): void
    {
        [$supplier] = $this->catalog();
        $path = $this->publish($supplier);
        Storage::disk('catalogs')->put($path, MinimalPdf::pages(3, MinimalPdf::CHROME_A4).'% truncated or replaced');

        $this->assertState($this->catalogStatus($supplier), 200, 'not_requested', 'request');
        $this->assertState($this->download($supplier), 202, 'queued', 'poll');
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $this->row($supplier)->status);
    }

    public function test_invalid_paths_and_another_suppliers_file_are_never_served(): void
    {
        [$a] = $this->catalog(name: 'المورد أ');
        [$b] = $this->catalog(name: 'المورد ب');
        $bPath = $this->publish($b);
        $this->publish($a);

        // A's row pointing at B's (existing, published) file.
        $this->setRow($a, ['pdf_path' => $bPath, 'pdf_bytes' => Storage::disk('catalogs')->size($bPath)]);
        $this->assertState($this->catalogStatus($a), 200, 'not_requested', 'request');
        $response = $this->download($a);
        $this->assertSame(202, $response->getStatusCode());
        $this->assertNull($response->headers->get('Content-Disposition'));

        foreach (['../../../.env', 'pdfs/'.$a->id.'/../'.$b->id.'/x.pdf', 'tmp/'.str_repeat('a', 32).'.pdf.part', '/etc/passwd'] as $invalid) {
            $this->setRow($a, ['status' => 'idle', 'pdf_path' => $invalid, 'request_seq' => 1, 'claimed_seq' => 1]);
            Cache::forget('catalog:repair:'.$a->id);
            $response = $this->download($a);
            $this->assertSame(202, $response->getStatusCode(), $invalid);
            $this->assertNull($response->headers->get('Content-Disposition'), $invalid);
        }
    }

    public function test_concurrent_repairs_queue_only_once(): void
    {
        [$supplier] = $this->catalog();
        Storage::disk('catalogs')->delete($this->publish($supplier));

        $this->requestCatalog($supplier)->assertStatus(202);
        $this->download($supplier)->assertStatus(202);
        $this->requestCatalog($supplier)->assertStatus(202);

        $this->assertSame(2, $this->row($supplier)->request_seq, 'one repair request, then joins');

        // While another request holds the Supplier's lock, nothing is recorded.
        $this->setRow($supplier, ['status' => 'idle', 'request_seq' => 1, 'claimed_seq' => 1]);
        Cache::forget('catalog:repair:'.$supplier->id);
        config(['mr_ashraf.catalog.public.request_lock_wait_seconds' => 1]);
        $peer = Cache::lock('catalog-request:'.$supplier->id, 10);
        $this->assertTrue($peer->get());
        $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll');
        $this->assertSame(1, $this->row($supplier)->request_seq);
        $this->assertSame(SupplierCatalog::STATUS_IDLE, $this->row($supplier)->status);
        $peer->release();
    }

    public function test_a_missing_file_never_disturbs_an_active_render(): void
    {
        [$supplier] = $this->catalog();
        Storage::disk('catalogs')->delete($this->publish($supplier));
        // A render for the current content is in progress (claimed after a repair).
        $this->setRow($supplier, [
            'status' => 'generating', 'request_seq' => 2, 'claimed_seq' => 2, 'requested_key' => null,
            'lease_token' => 2, 'lease_owner' => str_repeat('a', 32), 'lease_expires_at' => now()->addSeconds(600), 'requested_at' => now(),
        ]);
        $before = $this->row($supplier)->getAttributes();

        $writes = $this->writesDuring(function () use ($supplier) {
            $this->assertState($this->requestCatalog($supplier), 202, 'generating', 'poll');
            $this->assertState($this->download($supplier), 202, 'generating', 'poll');
        });

        $this->assertSame([], $writes);
        $this->assertSame($before, $this->row($supplier)->getAttributes());
    }

    #[RunInSeparateProcess]
    public function test_requests_during_a_repair_render_let_it_publish(): void
    {
        [$supplier] = $this->catalog();
        Storage::disk('catalogs')->delete($this->publish($supplier));
        $this->requestCatalog($supplier)->assertStatus(202);

        // While the repair render runs, more visitors ask for the catalog (file still missing).
        $this->stubRenderer(function () use ($supplier) {
            $delivery = app(CatalogDeliveryService::class);
            $this->assertSame('generating', $delivery->prepare($supplier)->state);
            $this->assertFalse($delivery->download($supplier)->isFile());
        });

        $this->assertSame('published', app(CatalogGenerationService::class)->processNext()['status']);

        $this->download($supplier)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_the_repair_cooldown_limits_repairs_without_hiding_a_good_file(): void
    {
        [$supplier] = $this->catalog();
        $path = $this->publish($supplier);
        $bytes = Storage::disk('catalogs')->get($path);
        Storage::disk('catalogs')->delete($path);

        $this->requestCatalog($supplier)->assertStatus(202);
        $this->assertSame(2, $this->row($supplier)->request_seq);

        // The repair "published" again, but the file is gone again: no second repair yet.
        $this->setRow($supplier, ['status' => 'idle', 'claimed_seq' => 2, 'requested_key' => null]);
        $this->assertState($this->requestCatalog($supplier), 202, 'delayed', 'stop', ['reason_code' => 'temporarily_unavailable', 'retry_after_seconds' => 600]);
        $this->assertSame(2, $this->row($supplier)->request_seq);
        $this->assertSame(SupplierCatalog::STATUS_IDLE, $this->row($supplier)->status);

        // A good file is served at once, cooldown or not.
        Storage::disk('catalogs')->put($path, $bytes);
        $this->assertState($this->requestCatalog($supplier), 200, 'ready', 'download');
        $this->download($supplier)->assertOk();

        // After the cooldown, a persistently unusable file is repaired again.
        Storage::disk('catalogs')->delete($path);
        $this->travel(601)->seconds();
        $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll');
        $this->assertSame(3, $this->row($supplier)->request_seq);
    }

    public function test_the_repair_cooldown_never_blocks_a_request_for_changed_content(): void
    {
        [$supplier, $products] = $this->catalog();
        Storage::disk('catalogs')->delete($this->publish($supplier));
        $this->requestCatalog($supplier)->assertStatus(202);
        // The repair "published", its file is gone again, and the cooldown is running.
        $this->setRow($supplier, ['status' => 'idle', 'claimed_seq' => 2, 'requested_key' => null]);
        $this->assertState($this->requestCatalog($supplier), 202, 'delayed', 'stop');

        $products[0]->update(['price' => 4321]);

        $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll');
        $row = $this->row($supplier);
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $row->status);
        $this->assertSame(3, $row->request_seq);
        $this->assertSame($this->currentKey($supplier)->hash, $row->requested_key);
    }

    public function test_no_repair_cooldown_is_recorded_when_no_repair_was_accepted(): void
    {
        [$supplier] = $this->catalog();
        Storage::disk('catalogs')->delete($this->publish($supplier));
        $this->setRow($supplier, ['status' => 'failed', 'next_attempt_at' => now()->addSeconds(3600)]);

        $this->assertState($this->requestCatalog($supplier), 200, 'failed', 'stop', ['retry_after_seconds' => 3600]);
        $this->assertState($this->download($supplier), 409, 'failed', 'stop');
        $this->assertNull(Cache::get('catalog:repair:'.$supplier->id));
        $this->assertSame(SupplierCatalog::STATUS_FAILED, $this->row($supplier)->status);

        // Cooldown over: a regular request (with the key) re-queues it.
        $this->travel(3601)->seconds();
        $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll');
        $this->assertSame($this->currentKey($supplier)->hash, $this->row($supplier)->requested_key);
    }

    // ------------------------------------------------------------- eligibility and failures

    public function test_hidden_deleted_or_unknown_suppliers_are_404_on_every_endpoint(): void
    {
        [$hidden] = $this->catalog(name: 'مخفي');
        $this->publish($hidden);
        $hidden->update(['is_visible' => false]);
        [$deleted] = $this->catalog(name: 'محذوف');
        $this->publish($deleted);
        $deleted->delete();

        foreach ([$hidden->id, $deleted->id, 999999] as $id) {
            foreach ([$this->getJson($this->base($id)), $this->postJson($this->base($id)), $this->getJson($this->base($id).'/download'), $this->getJson($this->base($id).'/eligibility')] as $response) {
                $response->assertNotFound()->assertJsonPath('success', false)->assertJsonPath('message', 'المورد غير متاح.')
                    ->assertHeader('Cache-Control', 'no-store, private');
            }
        }
        $this->getJson('/api/v1/public/suppliers/abc/catalog')->assertNotFound();
        $this->assertSame(2, SupplierCatalog::query()->count(), 'nothing was requested');
    }

    public function test_ineligible_catalogs_are_unavailable_without_queueing_and_never_downloaded(): void
    {
        foreach ($this->ineligibleCases() as $label => [$make, $reason, $message]) {
            $supplier = $make();
            // The same public reason and message on eligibility, POST and download.
            $this->eligibility($supplier)->assertOk()->assertExactJson(['success' => true, 'message' => $message, 'data' => ['eligible' => false, 'reason_code' => $reason]]);
            $response = $this->requestCatalog($supplier);
            $this->assertSame('unavailable', $response->json('data.state'), $label);
            $this->assertState($response, 200, 'unavailable', 'stop', ['reason_code' => $reason]);
            $this->assertSame($message, $response->json('message'), $label);
            $this->assertNull($this->row($supplier), $label);
            $download = $this->download($supplier);
            $this->assertState($download, 409, 'unavailable', 'stop', ['reason_code' => $reason]);
            $this->assertSame($message, $download->json('message'), $label);
        }

        // A published PDF of a catalog that has since become ineligible is never downloaded.
        [$supplier, $products] = $this->catalog(name: 'أصبح غير مؤهل');
        $this->publish($supplier);
        $products[0]->update(['is_visible' => false]);
        $this->assertState($this->download($supplier), 409, 'unavailable', 'stop', ['reason_code' => 'not_enough_products']);

        config(['mr_ashraf.catalog.enabled' => false]);
        $this->assertState($this->requestCatalog($supplier), 200, 'unavailable', 'stop', ['reason_code' => 'temporarily_unavailable']);
    }

    public function test_failed_cooldown_and_exhausted_budget_are_respected_on_request(): void
    {
        [$supplier] = $this->catalog();
        $this->setRow($supplier, ['status' => 'failed', 'next_attempt_at' => now()->addSeconds(900), 'request_seq' => 4]);

        $writes = $this->writesDuring(fn () => $this->assertState($this->requestCatalog($supplier), 200, 'failed', 'stop', ['retry_after_seconds' => 900]));
        $this->assertSame([], $writes);

        $this->travel(901)->seconds();
        DB::table('catalog_render_usage')->insert(['day' => now()->toDateString(), 'reserved_ms' => 540_000, 'requests' => 1, 'updated_at' => now()]);
        // Accepted (queued for when the budget is available again), but reported as delayed.
        $this->assertState($this->requestCatalog($supplier), 202, 'delayed', 'stop', ['reason_code' => 'temporarily_unavailable']);
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $this->row($supplier)->status);
        $this->assertSame(5, $this->row($supplier)->request_seq);
    }

    public function test_the_failed_cooldown_boundary_holds_even_for_changed_content(): void
    {
        [$supplier, $products] = $this->catalog();
        $this->setRow($supplier, ['status' => 'failed', 'next_attempt_at' => now()->addSeconds(10), 'request_seq' => 4, 'last_error_code' => 'content_unstable']);
        $products[0]->update(['price' => 777]);

        // Inside the cooldown (S6 policy): no write, retry not allowed yet — even for new content.
        $writes = $this->writesDuring(function () use ($supplier) {
            $this->assertState($this->requestCatalog($supplier), 200, 'failed', 'stop', ['retry_after_seconds' => 10, 'reason_code' => 'generation_failed']);
            $this->assertState($this->download($supplier), 409, 'failed', 'stop', ['retry_after_seconds' => 10]);
        });
        $this->assertSame([], $writes);
        $this->travel(9)->seconds();
        $this->assertState($this->catalogStatus($supplier), 200, 'failed', 'stop', ['retry_after_seconds' => 1]);

        // At the boundary: a retry is allowed (action request), and only a POST performs it.
        $this->travel(1)->seconds();
        $this->assertState($this->catalogStatus($supplier), 200, 'failed', 'request', ['retry_after_seconds' => null]);
        $this->assertSame(SupplierCatalog::STATUS_FAILED, $this->row($supplier)->status, 'status never requests');
        $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll');
        $this->assertSame(5, $this->row($supplier)->request_seq);
        $this->assertSame($this->currentKey($supplier)->hash, $this->row($supplier)->requested_key);
    }

    // ------------------------------------------------------------------------- eligibility

    public function test_a_supplier_without_a_custom_catalog_cover_is_eligible_with_the_default_cover(): void
    {
        [$supplier] = $this->catalog(name: 'بالغلاف الافتراضي');
        $supplier->update(['catalog_cover' => null]);

        $this->eligibility($supplier)->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'يمكن طلب كتالوج هذا المورد.', 'data' => ['eligible' => true, 'reason_code' => null]]);
        $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll', ['reason_code' => null]);
    }

    public function test_a_missing_design_asset_makes_the_catalog_temporarily_unavailable_not_an_error(): void
    {
        [$supplier] = $this->catalog(name: 'أصل مفقود');
        // The default Supplier cover (or any required design file) is missing on disk.
        $this->app->instance(CatalogAssets::class, new class extends CatalogAssets
        {
            public function requiredFiles(): array
            {
                return [...parent::requiredFiles(), $this->root().'/assets/images/missing-default-cover.webp'];
            }
        });

        $this->eligibility($supplier)->assertOk()->assertJsonPath('data.eligible', true);
        $this->assertState($this->requestCatalog($supplier), 200, 'unavailable', 'stop', ['reason_code' => 'temporarily_unavailable']);
        $this->assertNull($this->row($supplier));
    }

    public function test_eligibility_requires_at_least_eight_eligible_products(): void
    {
        foreach ([7 => false, 8 => true, 9 => true] as $count => $eligible) {
            [$supplier] = $this->catalog($count, name: "مورد {$count}");
            $response = $this->eligibility($supplier);

            $response->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeaderMissing('Retry-After')
                ->assertExactJson(['success' => true,
                    'message' => $eligible ? 'يمكن طلب كتالوج هذا المورد.' : 'لا يتوفر عدد كافٍ من المنتجات لإنشاء كتالوج لهذا المورد.',
                    'data' => ['eligible' => $eligible, 'reason_code' => $eligible ? null : 'not_enough_products']]);
        }
    }

    public function test_eligibility_reports_every_missing_requirement_without_details(): void
    {
        foreach ($this->ineligibleCases() as $label => [$make, $reason]) {
            $response = $this->eligibility($make());
            $this->assertSame(['eligible' => false, 'reason_code' => $reason], $response->json('data'), $label);
            // No path, file name, directory or internal reason ever leaks.
            foreach (['.jpg', 'product_images', 'catalog_covers', '.env', 'missing_image_files', 'invalid_image_paths'] as $secret) {
                $this->assertStringNotContainsString($secret, (string) $response->getContent(), $label);
            }
        }
    }

    public function test_eligibility_is_read_only_and_never_plans_renders_or_requests(): void
    {
        [$supplier] = $this->catalog();
        foreach ([
            CatalogPlanner::class => ['plan'],
            CatalogContentFingerprint::class => ['key', 'canonical'],
            CatalogHtmlBuilder::class => ['build'],
        ] as $class => $methods) {
            $this->mock($class)->shouldNotReceive(...$methods);
        }
        $this->mock(CatalogPdfRenderer::class, function ($mock) {
            $mock->shouldReceive('configured')->andReturn(true);
            $mock->shouldNotReceive('render');
        });

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $writes = $this->writesDuring(fn () => $this->eligibility($supplier)->assertOk()->assertJsonPath('data.eligible', true));

        $this->assertSame([], $writes);
        $this->assertNull($this->row($supplier), 'no catalog row is created');
        $this->assertLessThanOrEqual(8, count($queries), 'Supplier lookup + one snapshot read (fixed number of queries)');
    }

    public function test_eligibility_reflects_configuration_blocks_but_not_renderer_pauses(): void
    {
        [$supplier] = $this->catalog();
        $this->publish($supplier);
        $blocked = ['success' => true, 'message' => 'خدمة الكتالوج غير متاحة حالياً.', 'data' => ['eligible' => false, 'reason_code' => 'temporarily_unavailable']];

        // A renderer pause or an exhausted daily budget: still eligible, the stored PDF downloads.
        app(CatalogRenderBudget::class)->pause(3600, now());
        DB::table('catalog_render_usage')->insert(['day' => now()->toDateString(), 'reserved_ms' => 540_000, 'requests' => 99, 'updated_at' => now()]);
        $this->eligibility($supplier)->assertOk()->assertJsonPath('data', ['eligible' => true, 'reason_code' => null]);
        $this->download($supplier)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Feature disabled.
        config(['mr_ashraf.catalog.enabled' => false]);
        $this->eligibility($supplier)->assertOk()->assertExactJson($blocked);
        config(['mr_ashraf.catalog.enabled' => true]);

        // Renderer not configured: ineligible, and POST / download never queue work no worker can run.
        config(['services.cloudflare_browser_run.token' => '']);
        $this->eligibility($supplier)->assertOk()->assertExactJson($blocked);
        // A current stored PDF is still verified and served ...
        $this->assertState($this->requestCatalog($supplier), 200, 'ready', 'download');
        $this->download($supplier)->assertOk();
        // ... but nothing is requested once it is not current.
        [$other] = $this->catalog(name: 'بلا ملف');
        $writes = $this->writesDuring(function () use ($other) {
            $this->assertState($this->requestCatalog($other), 200, 'unavailable', 'stop', ['reason_code' => 'temporarily_unavailable']);
            $this->assertState($this->download($other), 409, 'unavailable', 'stop', ['reason_code' => 'temporarily_unavailable']);
        });
        $this->assertSame([], $writes);
        $this->assertNull($this->row($other));
        // An already queued row is not joined either (it could not be generated).
        $this->setRow($other, ['status' => 'queued', 'requested_at' => now()]);
        $this->assertState($this->requestCatalog($other), 200, 'unavailable', 'stop', ['reason_code' => 'temporarily_unavailable']);
        $this->assertSame(0, (int) $this->row($other)->request_seq);
    }

    public function test_errors_never_leak_details_and_are_never_cached(): void
    {
        [$supplier] = $this->catalog();
        $this->mock(CatalogReadiness::class)->shouldReceive('evaluate')->andThrow(new \RuntimeException('secret path /var/www/storage'));

        foreach ([$this->eligibility($supplier), $this->requestCatalog($supplier)] as $response) {
            $response->assertStatus(500)
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertExactJson(['success' => false, 'message' => 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.', 'errors' => []]);
        }
    }

    // --------------------------------------------------------------------------- rate limits

    public function test_rate_limits_answer_the_application_429_contract_per_ip_and_supplier(): void
    {
        [$supplier] = $this->catalog();
        [$other] = $this->catalog(name: 'مورد آخر');
        config(['mr_ashraf.catalog.public.rate_limits.status' => 3]);

        foreach (range(1, 3) as $i) {
            $this->catalogStatus($supplier)->assertOk();
        }
        // A forwarded-for header does not change the client IP (no trusted proxies).
        $response = $this->withHeaders(['X-Forwarded-For' => '203.0.113.9'])->getJson($this->base($supplier));

        $response->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.')
            ->assertHeader('Cache-Control', 'no-store, private');
        $retryAfter = $response->json('errors.retry_after_seconds');
        $this->assertIsInt($retryAfter);
        $this->assertGreaterThan(0, $retryAfter);
        $response->assertHeader('Retry-After', (string) $retryAfter);

        // Separate buckets: another Supplier, another client IP.
        $this->catalogStatus($other)->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->getJson($this->base($supplier))->assertOk();
    }

    public function test_the_per_client_limit_applies_across_suppliers_together_with_the_per_supplier_limit(): void
    {
        [$a] = $this->catalog(name: 'أ');
        [$b] = $this->catalog(name: 'ب');
        [$c] = $this->catalog(name: 'ج');
        config(['mr_ashraf.catalog.public.rate_limits.eligibility' => 2, 'mr_ashraf.catalog.public.client_rate_limits.eligibility' => 3]);

        $this->eligibility($a)->assertOk();
        $this->eligibility($a)->assertOk();
        // Per-supplier limit reached; the refused request is not counted against the client limit.
        $this->eligibility($a)->assertStatus(429)->assertHeader('Cache-Control', 'no-store, private');
        $this->eligibility($b)->assertOk(); // 3rd counted request of this client
        $response = $this->eligibility($c);
        $response->assertStatus(429)->assertJsonPath('success', false);
        $response->assertHeader('Retry-After', (string) $response->json('errors.retry_after_seconds'));

        // The other endpoints keep their own buckets; another client IP is unaffected.
        $this->catalogStatus($c)->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->getJson($this->base($c).'/eligibility')->assertOk();
    }

    public function test_default_rate_limits_allow_normal_polling(): void
    {
        $defaults = (require config_path('mr_ashraf.php'))['catalog']['public'];

        $this->assertSame(['status' => 120, 'eligibility' => 30, 'request' => 6, 'download' => 10], $defaults['rate_limits']);
        $this->assertSame(['status' => 240, 'eligibility' => 120, 'request' => 20, 'download' => 30], $defaults['client_rate_limits']);
        $this->assertSame([5, 30, 600], [$defaults['poll_interval_seconds'], $defaults['max_poll_interval_seconds'], $defaults['delayed_threshold_seconds']]);
        // Upward-only jitter never polls below 5 s: at most 12 requests a minute per client.
        $this->assertGreaterThanOrEqual(10 * 12, $defaults['rate_limits']['status']);
        $this->assertGreaterThanOrEqual(20 * 12, $defaults['client_rate_limits']['status']);
        foreach (['status', 'eligibility', 'request', 'download'] as $endpoint) {
            $this->assertGreaterThan($defaults['rate_limits'][$endpoint], $defaults['client_rate_limits'][$endpoint], $endpoint);
        }
    }

    public function test_approved_s6_policy_values_are_unchanged(): void
    {
        $catalog = (require config_path('mr_ashraf.php'))['catalog'];

        $this->assertSame(8, $catalog['min_products']);
        $this->assertSame(4, $catalog['generation']['max_attempts']);
        $this->assertSame([60, 300, 900], $catalog['generation']['backoff_seconds']);
        $this->assertSame(3600, $catalog['generation']['failed_cooldown_seconds']);
        $this->assertSame(600, $catalog['generation']['lease_seconds']);
    }

    // ------------------------------------------------------------------------------ delivery

    public function test_the_pdf_response_headers_and_body(): void
    {
        [$supplier] = $this->catalog();
        $path = $this->publish($supplier);
        $bytes = Storage::disk('catalogs')->get($path);

        $response = $this->download($supplier);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Length', (string) strlen($bytes))
            ->assertHeader('Content-Disposition', "attachment; filename=mr-ashraf-catalog.pdf; filename*=utf-8''".rawurlencode('الرواد للأثاث-كتالوج-mr ashraf.pdf'))
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Accept-Ranges', 'none');
        $this->assertSame($bytes, $response->streamedContent());
    }

    public function test_range_requests_get_the_complete_file_and_head_has_no_body(): void
    {
        [$supplier] = $this->catalog();
        $bytes = Storage::disk('catalogs')->get($this->publish($supplier));

        $ranged = $this->download($supplier, ['Range' => 'bytes=0-9']);
        $ranged->assertOk()->assertHeader('Content-Length', (string) strlen($bytes))->assertHeaderMissing('Content-Range');
        $this->assertSame($bytes, $ranged->streamedContent());

        $head = $this->call('HEAD', $this->base($supplier).'/download');
        $head->assertOk()->assertHeader('Content-Length', (string) strlen($bytes))->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('', $head->getContent());
    }

    public function test_downloads_stream_in_bounded_memory(): void
    {
        [$supplier] = $this->catalog();
        $size = 8 * 1024 * 1024;
        $this->publish($supplier, MinimalPdf::pages(1).str_repeat('%', $size));

        $response = $this->download($supplier)->baseResponse;

        $received = 0;
        ob_start(function (string $chunk) use (&$received) {
            $received += strlen($chunk);

            return '';
        }, 64 * 1024);
        $before = memory_get_usage();
        memory_reset_peak_usage();
        $response->sendContent();
        $peak = memory_get_peak_usage() - $before;
        ob_end_clean();

        $this->assertGreaterThan($size, $received);
        $this->assertLessThan(2 * 1024 * 1024, $peak, 'the PDF is never held in memory as a whole');
    }

    public function test_a_file_removed_after_verification_still_streams_completely(): void
    {
        [$supplier] = $this->catalog();
        $path = $this->publish($supplier);
        $bytes = Storage::disk('catalogs')->get($path);

        $response = $this->download($supplier);
        $response->assertOk();

        // catalogs:clean (or a replacement) removes the file between verification and streaming.
        $this->assertTrue(@unlink(Storage::disk('catalogs')->path($path)), 'the open file can be unlinked');
        $this->assertSame($bytes, $response->streamedContent());
    }

    public function test_the_current_file_survives_cleanup(): void
    {
        [$supplier] = $this->catalog();
        $path = $this->publish($supplier);
        $this->travel(3)->hours();

        $this->artisan('catalogs:clean')->assertSuccessful();

        Storage::disk('catalogs')->assertExists($path);
    }

    // ---------------------------------------------------------------------------- end to end

    #[RunInSeparateProcess]
    public function test_request_then_worker_then_verified_download(): void
    {
        [$supplier] = $this->catalog(featured: true);
        $this->stubRenderer();

        $this->assertState($this->requestCatalog($supplier), 202, 'queued', 'poll');
        $this->assertState($this->catalogStatus($supplier), 200, 'queued', 'poll');

        $this->assertSame('published', app(CatalogGenerationService::class)->processNext()['status']);

        $status = $this->catalogStatus($supplier);
        $this->assertState($status, 200, 'ready', 'download', ['catalog.file_name' => CatalogDownloadName::for('الرواد للأثاث')]);
        $row = $this->row($supplier);

        $download = $this->get($status->json('data.download_url'));
        $download->assertOk()->assertHeader('Content-Length', (string) $row->pdf_bytes);
        $body = $download->streamedContent();
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertSame($row->pdf_sha256, hash('sha256', $body));
        $this->assertSame($row->pdf_pages, $status->json('data.catalog.pages'));
    }
}
