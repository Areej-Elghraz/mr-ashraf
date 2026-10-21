<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\SupplierCatalog;
use App\Providers\AppServiceProvider;
use App\Services\CatalogGenerationService;
use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\Content\CatalogContentFingerprint;
use App\Support\Catalog\Generation\CatalogRenderBudget;
use App\Support\Catalog\Html\CatalogAssets;
use App\Support\Catalog\Html\CatalogHtml;
use App\Support\Catalog\Html\CatalogHtmlBuilder;
use App\Support\Catalog\Images\CatalogImagePreparer;
use App\Support\Catalog\Images\GdCapabilities;
use App\Support\Catalog\Images\ImagePreparationException;
use App\Support\Catalog\Pdf\CatalogPdfInspector;
use App\Support\Catalog\Pdf\CatalogPdfRenderer;
use App\Support\Catalog\Pdf\CatalogPdfStorage;
use App\Support\Catalog\Pdf\CloudflarePdfRenderer;
use App\Support\Catalog\Pdf\FpdiPdfInspector;
use App\Support\Catalog\Pdf\PdfRenderResult;
use App\Support\Catalog\Pdf\PdfStructure;
use App\Support\Catalog\Pdf\PdfValidationException;
use App\Support\Catalog\Plan\CatalogPlan;
use App\Support\CatalogDelivery\CatalogEligibility;
use App\Support\CatalogDelivery\CatalogPublicState;
use ArrayObject;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\MinimalPdf;
use Tests\TestCase;

/**
 * S6: catalogs:generate — coordination row, atomic claim and fencing, recovery, retries, the
 * Cloudflare request (faked: no real request is ever sent), PDF validation, strict freshness
 * before publication, private immutable storage and cleanup.
 *
 * Each test runs in its own process, like each catalogs:generate run in production: the HTTP
 * client and rendering classes it loads would otherwise stay in the shared test process and
 * reduce the memory left for the image-preparation tests that follow.
 */
#[RunTestsInSeparateProcesses]
class CatalogGenerationTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://api.cloudflare.com/client/v4/accounts/test-account/browser-run/pdf';

    private CarbonImmutable $t;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Storage::fake('catalogs');
        Http::preventStrayRequests();
        Sleep::fake();
        config([
            'mr_ashraf.catalog.enabled' => true,
            'services.cloudflare_browser_run.account_id' => 'test-account',
            'services.cloudflare_browser_run.token' => 'test-token',
        ]);
        $this->app->instance(CatalogPdfInspector::class, new FakePdfInspector);
        $this->t = CarbonImmutable::parse('2026-06-10 12:00:00', 'UTC');
        $this->travelTo($this->t);
    }

    private function service(): CatalogGenerationService
    {
        return app(CatalogGenerationService::class);
    }

    private function jpeg(int $w = 400, int $h = 300): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, random_int(0, 255), 80, 40));
        ob_start();
        imagejpeg($im, null, 80);

        return (string) ob_get_clean();
    }

    private function file(string $directory, ?string $bytes = null): string
    {
        $path = $directory.'/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, $bytes ?? $this->jpeg());

        return $path;
    }

    /** A ready catalog: 8 products in one Parent, product 1 Featured (until 2026-07-01) with 3 images. */
    private function catalog(array $featured = []): array
    {
        $supplier = Supplier::factory()->create([
            'logo' => $this->file('suppliers/logos'), 'catalog_cover' => $this->file('suppliers/catalog_covers'),
            'created_at' => '2023-03-01 08:00:00',
        ]);
        $parent = Category::factory()->create(['image' => $this->file('categories'), 'catalog_cover' => $this->file('categories/catalog_covers')]);

        $products = [];
        foreach (range(1, 8) as $i) {
            $products[] = $product = Product::factory()->create([
                'supplier_id' => $supplier->id, 'category_id' => $parent->id, 'name' => "منتج {$i}",
                'created_at' => CarbonImmutable::parse('2026-01-01')->addDays($i),
            ] + ($i === 1 ? $featured + ['featured_from' => '2026-06-01 00:00:00', 'featured_until' => '2026-07-01 00:00:00'] : []));
            foreach (range(1, $i === 1 ? 3 : 1) as $n) {
                ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => $n === 1]);
            }
        }

        return [$supplier, $products];
    }

    private function plan(Supplier $supplier): CatalogPlan
    {
        $result = app(CatalogReadiness::class)->evaluate($supplier->id, now());

        return app(CatalogPlanner::class)->plan($result->snapshot);
    }

    private function contentHash(Supplier $supplier): string
    {
        $result = app(CatalogReadiness::class)->evaluate($supplier->id, now());

        return app(CatalogContentFingerprint::class)->key($result->snapshot, app(CatalogPlanner::class)->plan($result->snapshot))->hash;
    }

    /** A minimal PDF understood by FakePdfInspector (pages + one MediaBox for all pages). */
    private static function pdf(int $pages, float $width = 595.28, float $height = 841.89): string
    {
        $body = "%PDF-1.4\n1 0 obj << /Type /Pages /Count {$pages} /MediaBox [0 0 {$width} {$height}] >> endobj\n";

        return $body.'startxref'."\n9\n%%EOF\n";
    }

    private function fakeRenderer(Closure|string|null $body = null, int $status = 200, array $headers = [], ?Closure $during = null): void
    {
        Http::fake(['api.cloudflare.com/*' => function (Request $request) use ($body, $status, $headers, $during) {
            if ($during) {
                $during($request);
            }
            $bytes = $body instanceof Closure ? $body($request) : $body;

            return Http::response($bytes ?? self::pdf($this->pagesFor($request)), $status, $headers + ['Content-Type' => 'application/pdf', 'x-browser-ms-used' => '3200']);
        }]);
    }

    /** Pages of the HTML sent (one <section class="catalog-page …"> per page). */
    private function pagesFor(Request $request): int
    {
        return substr_count((string) $request->data()['html'], '<section class="catalog-page ');
    }

    private function row(Supplier $supplier): SupplierCatalog
    {
        return SupplierCatalog::query()->where('supplier_id', $supplier->id)->firstOrFail();
    }

    // ---------------------------------------------------------------- requests and uniqueness

    public function test_one_row_per_supplier_and_requests_coalesce(): void
    {
        [$supplier] = $this->catalog();

        $first = $this->service()->request($supplier->id);
        $second = $this->service()->request($supplier->id);

        $this->assertSame(1, SupplierCatalog::query()->count());
        $this->assertSame($first->id, $second->id);
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $second->status);
        $this->assertSame(2, $second->request_seq);

        $this->expectException(QueryException::class);
        DB::table('supplier_catalogs')->insert(['supplier_id' => $supplier->id, 'status' => 'idle']);
    }

    public function test_a_request_for_the_already_published_content_changes_nothing(): void
    {
        [$supplier] = $this->catalog();
        $this->fakeRenderer();
        $this->service()->request($supplier->id);
        $this->assertSame('published', $this->service()->processNext()['status']);

        $row = $this->service()->request($supplier->id, $this->contentHash($supplier));

        $this->assertSame(SupplierCatalog::STATUS_IDLE, $row->status);
        $this->assertSame(1, $row->request_seq);
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $this->service()->request($supplier->id, str_repeat('a', 64))->status);
    }

    // ---------------------------------------------------------------- publication

    public function test_a_queued_catalog_is_rendered_validated_and_published_privately(): void
    {
        [$supplier] = $this->catalog();
        $pages = $this->plan($supplier)->pageCount();
        $hash = $this->contentHash($supplier);
        $this->fakeRenderer();
        $this->service()->request($supplier->id);

        $summary = $this->service()->processNext();

        $this->assertSame('published', $summary['status'], json_encode($summary));
        $row = $this->row($supplier);
        $this->assertSame(SupplierCatalog::STATUS_IDLE, $row->status);
        $this->assertTrue(CatalogPdfStorage::isPublishedPath($row->pdf_path));
        $this->assertStringStartsWith("pdfs/{$supplier->id}/".substr($hash, 0, 16).'-', $row->pdf_path);
        Storage::disk('catalogs')->assertExists($row->pdf_path);
        $this->assertSame(self::pdf($pages), Storage::disk('catalogs')->get($row->pdf_path));
        $this->assertSame(hash('sha256', self::pdf($pages)), $row->pdf_sha256);
        $this->assertSame(strlen(self::pdf($pages)), $row->pdf_bytes);
        $this->assertSame($pages, $row->pdf_pages);
        $this->assertSame($hash, $row->pdf_content_hash);
        $this->assertSame(CatalogContentFingerprint::SCHEMA, $row->pdf_schema);
        $this->assertSame('2026-07-01 00:00:01', $row->pdf_valid_until->format('Y-m-d H:i:s'), 'Featured end + 1 s');
        $this->assertNull($row->lease_owner);
        $this->assertSame(0, $row->attempts);
        $this->assertSame([], Storage::disk('catalogs')->files('tmp'), 'no temp file left');
        $this->assertSame(3200, (int) DB::table('catalog_render_usage')->value('reserved_ms'), 'settled to x-browser-ms-used');

        $this->assertFalse((bool) config('filesystems.disks.catalogs.serve'));
        $this->assertArrayNotHasKey('url', config('filesystems.disks.catalogs'));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($pages) {
            $data = $request->data();

            return $request->url() === self::ENDPOINT
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $data['viewport'] === ['width' => 794, 'height' => 1123]
                && $data['pdfOptions'] === ['preferCSSPageSize' => true, 'printBackground' => true]
                && $data['gotoOptions']['waitUntil'] === 'networkidle0'
                && $this->pagesFor($request) === $pages
                && ! str_contains($data['html'], 'http://') && ! str_contains($data['html'], 'https://');
        });
    }

    public function test_each_run_processes_at_most_one_catalog(): void
    {
        [$a] = $this->catalog();
        [$b] = $this->catalog();
        $this->fakeRenderer();
        $this->service()->request($a->id);
        $this->service()->request($b->id);

        $this->artisan('catalogs:generate')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame(SupplierCatalog::STATUS_IDLE, $this->row($a)->status, 'oldest request first');
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $this->row($b)->status);
    }

    public function test_a_republished_catalog_gets_a_new_immutable_path_and_the_old_file_stays_for_cleanup(): void
    {
        [$supplier, $products] = $this->catalog();
        $this->fakeRenderer();
        $this->service()->request($supplier->id);
        $this->service()->processNext();
        $old = $this->row($supplier)->pdf_path;
        touch(Storage::disk('catalogs')->path($old), time() - 7200);

        $products[3]->update(['name' => 'اسم جديد']);
        $this->service()->request($supplier->id);
        $this->assertSame('published', $this->service()->processNext()['status']);

        $new = $this->row($supplier)->pdf_path;
        $this->assertNotSame($old, $new);
        Storage::disk('catalogs')->assertExists([$old, $new]);
        $this->assertGreaterThan(time() - 60, filemtime(Storage::disk('catalogs')->path($old)), 'grace period restarted at replacement');
    }

    // ---------------------------------------------------------------- guards and locking

    public function test_nothing_runs_without_a_pdf_structure_parser_or_renderer_credentials(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);

        $this->withoutPdfParser();
        $this->assertSame(['status' => PdfValidationException::VALIDATOR_UNAVAILABLE, 'recovered' => 0], $this->service()->processNext());
        $this->artisan('catalogs:generate')->assertFailed();

        $this->app->instance(CatalogPdfInspector::class, new FakePdfInspector);
        config(['services.cloudflare_browser_run.token' => '']);
        $this->assertSame(['status' => 'renderer_not_configured', 'recovered' => 0], $this->service()->processNext());

        config(['mr_ashraf.catalog.enabled' => false]);
        $this->assertSame(['status' => 'disabled'], $this->service()->processNext());

        Http::assertNothingSent();
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $this->row($supplier)->status);
        $this->assertSame(0, $this->row($supplier)->attempts);
    }

    /**
     * GD without JPEG + PNG (or disabled GD functions): a missing dependency like the renderer /
     * parser — nothing claimed, no request, no attempt consumed, and publicly the EXISTING
     * temporarily_unavailable reason (no new API value).
     */
    public function test_nothing_runs_without_a_usable_gd_image_library(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->app->instance(GdCapabilities::class, new class extends GdCapabilities
        {
            protected function types(): int
            {
                return IMG_GIF;   // no JPEG / PNG
            }
        });

        $this->assertSame(CatalogGenerationService::IMAGE_LIBRARY_UNAVAILABLE, $this->service()->blockedReason());
        $this->assertSame(['status' => CatalogGenerationService::IMAGE_LIBRARY_UNAVAILABLE, 'recovered' => 0], $this->service()->processNext());
        $this->artisan('catalogs:generate')->assertFailed();
        $this->assertSame(CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE, app(CatalogEligibility::class)->check($supplier));

        Http::assertNothingSent();
        $this->assertSame(SupplierCatalog::STATUS_QUEUED, $this->row($supplier)->status);
        $this->assertSame(0, $this->row($supplier)->attempts);

        // A disabled GD function is detected through function_exists, never called.
        $this->app->instance(GdCapabilities::class, new class extends GdCapabilities
        {
            protected function functionExists(string $function): bool
            {
                return $function !== 'imagecreatefromstring';
            }
        });
        $this->assertSame(CatalogGenerationService::IMAGE_LIBRARY_UNAVAILABLE, $this->service()->blockedReason());

        $this->app->forgetInstance(GdCapabilities::class);
        $this->assertNull($this->service()->blockedReason(), 'the real GD of this PHP is usable');
    }

    public function test_the_fpdi_parser_is_bound_by_default(): void
    {
        $this->app->forgetInstance(CatalogPdfInspector::class);
        $this->app->offsetUnset(CatalogPdfInspector::class);
        (new AppServiceProvider($this->app))->register();

        $this->assertInstanceOf(FpdiPdfInspector::class, app(CatalogPdfInspector::class));
        $this->assertTrue(app(CatalogPdfInspector::class)->available());
    }

    /** I5: expired leases are recovered (database only) even while generation is blocked. */
    #[DataProvider('missingDependencies')]
    public function test_expired_leases_are_recovered_while_a_dependency_is_missing(string $missing): void
    {
        [$supplier] = $this->catalog();
        [$other] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->service()->request($other->id);
        DB::table('supplier_catalogs')->where('supplier_id', $supplier->id)
            ->update(['status' => 'generating', 'lease_token' => 3, 'lease_owner' => 'dead', 'attempts' => 1, 'lease_expires_at' => $this->t->subSecond()]);
        $missing === 'renderer_not_configured'
            ? config(['services.cloudflare_browser_run.account_id' => ''])
            : $this->withoutPdfParser();
        $this->fakeRenderer();

        $this->assertSame(['status' => $missing, 'recovered' => 1], $this->service()->processNext());

        $row = $this->row($supplier);
        $this->assertSame([SupplierCatalog::STATUS_QUEUED, 'lease_expired', null, 1], [$row->status, $row->last_error_code, $row->lease_owner, $row->attempts]);
        $this->assertSame([SupplierCatalog::STATUS_QUEUED, 0, 0], [$this->row($other)->status, $this->row($other)->attempts, $this->row($other)->lease_token], 'nothing claimed');
        $this->travel(2)->minutes();
        $this->assertSame(['status' => $missing, 'recovered' => 0], $this->service()->processNext(), 'still nothing claimed or rendered');
        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('catalogs')->allFiles());
    }

    public static function missingDependencies(): array
    {
        return ['no credentials' => ['renderer_not_configured'], 'no PDF parser' => [PdfValidationException::VALIDATOR_UNAVAILABLE]];
    }

    public function test_recovery_does_not_run_while_the_catalog_is_disabled_or_another_worker_holds_the_lock(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        DB::table('supplier_catalogs')->update(['status' => 'generating', 'lease_owner' => 'dead', 'attempts' => 1, 'lease_expires_at' => $this->t->subSecond()]);

        config(['mr_ashraf.catalog.enabled' => false]);
        $this->assertSame(['status' => 'disabled'], $this->service()->processNext());
        config(['mr_ashraf.catalog.enabled' => true]);
        $lock = Cache::lock(CatalogGenerationService::WORKER_LOCK, 900);
        $lock->get();
        $this->assertSame(['status' => 'busy'], $this->service()->processNext());
        $lock->release();

        $this->assertSame(SupplierCatalog::STATUS_GENERATING, $this->row($supplier)->status);
    }

    /** I1: no signed-URL route serves (or accepts uploads into) the private disk holding the PDFs. */
    public function test_no_storage_route_serves_or_receives_private_files(): void
    {
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
        $this->assertFalse((bool) config('filesystems.disks.catalogs.serve'));
        $this->assertStringStartsWith(realpath(storage_path('app/private')), str_replace('/', DIRECTORY_SEPARATOR, config('filesystems.disks.catalogs.root')), 'catalogs lives inside the local root');

        $routes = collect(app('router')->getRoutes()->getRoutes());
        $this->assertFalse(app('router')->has('storage.local'));
        $this->assertFalse(app('router')->has('storage.local.upload'));
        $this->assertFalse(app('router')->has('storage.catalogs'));
        $this->assertSame([], $routes->filter(fn ($route) => str_starts_with($route->uri(), 'storage/'))->map->uri()->values()->all());

        $relative = 'catalogs/pdfs/1/'.str_repeat('a', 16).'-'.str_repeat('b', 32).'.pdf';
        Storage::disk('local')->put($relative, self::pdf(1));
        $this->get('/storage/'.$relative)->assertNotFound();
        $this->put('/storage/'.$relative.'?upload=1', ['x'])->assertNotFound();
    }

    private function withoutPdfParser(): void
    {
        $this->app->instance(CatalogPdfInspector::class, new class implements CatalogPdfInspector
        {
            public function available(): bool
            {
                return false;
            }

            public function inspect(string $absolutePath): PdfStructure
            {
                throw new PdfValidationException(PdfValidationException::VALIDATOR_UNAVAILABLE);
            }
        });
    }

    public function test_a_second_worker_while_the_lock_is_held_does_nothing(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $lock = Cache::lock(CatalogGenerationService::WORKER_LOCK, 900);
        $this->assertTrue($lock->get());

        $this->assertSame(['status' => 'busy'], $this->service()->processNext());
        Http::assertNothingSent();
        $lock->release();
    }

    // ---------------------------------------------------------------- leases and fencing

    public function test_an_expired_lease_is_recovered_with_backoff_and_fails_as_worker_lost_after_max_attempts(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        DB::table('supplier_catalogs')->update(['status' => 'generating', 'lease_token' => 5, 'lease_owner' => 'dead', 'attempts' => 1, 'lease_expires_at' => $this->t->subSecond()]);

        $this->assertSame(['status' => 'nothing_to_do', 'recovered' => 1], $this->service()->processNext());
        $row = $this->row($supplier);
        $this->assertSame([SupplierCatalog::STATUS_QUEUED, 'lease_expired', null, 1], [$row->status, $row->last_error_code, $row->lease_owner, $row->attempts]);
        $this->assertTrue($row->next_attempt_at->equalTo($this->t->addSeconds(60)));

        DB::table('supplier_catalogs')->update(['status' => 'generating', 'lease_token' => 6, 'lease_owner' => 'dead', 'attempts' => 4, 'lease_expires_at' => $this->t->subSecond()]);
        $this->service()->recoverExpiredLeases();
        $row = $this->row($supplier);
        $this->assertSame([SupplierCatalog::STATUS_FAILED, 'worker_lost'], [$row->status, $row->last_error_code]);
        $this->assertTrue($row->next_attempt_at->equalTo($this->t->addHour()), 'failed cooldown');

        // A live lease is never touched.
        DB::table('supplier_catalogs')->update(['status' => 'generating', 'lease_owner' => 'alive', 'lease_expires_at' => $this->t->addMinute()]);
        $this->assertSame(0, $this->service()->recoverExpiredLeases());
        Http::assertNothingSent();
    }

    public function test_a_worker_whose_lease_was_taken_over_cannot_publish(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer(during: function () {
            // The lease expired and another worker re-claimed the row while this request ran.
            $this->travel(11)->minutes();
            DB::table('supplier_catalogs')->update(['lease_token' => DB::raw('lease_token + 1'), 'lease_owner' => 'other', 'lease_expires_at' => now()->addMinutes(10)]);
        });

        $this->assertSame('lease_lost', $this->service()->processNext()['status']);

        $row = $this->row($supplier);
        $this->assertNull($row->pdf_path);
        $this->assertSame(['generating', 'other', 2], [$row->status, $row->lease_owner, $row->lease_token]);
        $this->assertSame([], Storage::disk('catalogs')->allFiles(), 'candidate deleted');
    }

    public function test_the_fencing_token_alone_blocks_a_stale_worker(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer(during: fn () => DB::table('supplier_catalogs')->update(['lease_token' => DB::raw('lease_token + 1')]));

        $this->assertSame('lease_lost', $this->service()->processNext()['status']);
        $this->assertNull($this->row($supplier)->pdf_path);
        $this->assertSame(2, $this->row($supplier)->lease_token);
    }

    public function test_a_worker_that_overran_its_lease_does_not_publish_and_retries(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer(during: fn () => $this->travel(11)->minutes());

        $this->assertSame(['status' => 'retry', 'code' => 'lease_expired'], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $this->assertNull($this->row($supplier)->pdf_path);
        $this->assertSame([], Storage::disk('catalogs')->allFiles());
    }

    // ---------------------------------------------------------------- freshness

    public function test_content_changed_during_rendering_is_never_published_and_the_latest_state_is_rendered_next(): void
    {
        [$supplier, $products] = $this->catalog();
        $this->service()->request($supplier->id);
        $calls = 0;
        $this->fakeRenderer(during: function () use (&$calls, $products) {
            if (++$calls === 1) {
                $products[2]->update(['name' => 'تغير أثناء التوليد']);
            }
        });

        $this->assertSame(['status' => 'requeued', 'code' => 'content_changed'], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $row = $this->row($supplier);
        $this->assertNull($row->pdf_path);
        $this->assertSame([SupplierCatalog::STATUS_QUEUED, 1, 0], [$row->status, $row->churn, $row->attempts]);
        $this->assertSame([], Storage::disk('catalogs')->allFiles());

        $this->assertSame('published', $this->service()->processNext()['status']);
        $this->assertSame($this->contentHash($supplier), $this->row($supplier)->pdf_content_hash, 'the current content');
        $this->assertStringContainsString('تغير أثناء التوليد', Http::recorded()[1][0]->data()['html']);
    }

    /** I2: validity is checked again at the instant of the publish UPDATE (boundary inclusive). */
    public function test_validity_ending_between_the_freshness_check_and_the_publish_update_blocks_publication(): void
    {
        [$supplier] = $this->catalog(['featured_until' => '2026-06-10 12:02:00']); // validUntil 12:02:01
        $this->service()->request($supplier->id);
        $this->fakeRenderer();
        $this->publishingAt(CarbonImmutable::parse('2026-06-10 12:02:01', 'UTC'));

        $this->assertSame(['status' => 'requeued', 'code' => 'validity_expired'], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $row = $this->row($supplier);
        $this->assertNull($row->pdf_path);
        $this->assertSame([SupplierCatalog::STATUS_QUEUED, 1, 0], [$row->status, $row->churn, $row->attempts]);
        $this->assertSame([], Storage::disk('catalogs')->allFiles(), 'candidate removed');
    }

    public function test_publication_one_second_before_the_validity_boundary_succeeds(): void
    {
        [$supplier] = $this->catalog(['featured_until' => '2026-06-10 12:02:00']);
        $this->service()->request($supplier->id);
        $this->fakeRenderer();
        $this->publishingAt(CarbonImmutable::parse('2026-06-10 12:02:00', 'UTC'));

        $this->assertSame('published', $this->service()->processNext()['status']);
        $row = $this->row($supplier);
        $this->assertSame('2026-06-10 12:02:01', $row->pdf_valid_until->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-10 12:02:00', $row->published_at->format('Y-m-d H:i:s'));
    }

    /** Moves the clock to $at right after the candidate was moved into place (just before the UPDATE). */
    private function publishingAt(CarbonImmutable $at): void
    {
        $this->app->instance(CatalogPdfStorage::class, new class($at) extends CatalogPdfStorage
        {
            public function __construct(private CarbonImmutable $at) {}

            public function publish(string $temporaryAbsolute, int $supplierId, string $contentHash): string
            {
                $path = parent::publish($temporaryAbsolute, $supplierId, $contentHash);
                Carbon::setTestNow($this->at);
                CarbonImmutable::setTestNow($this->at);

                return $path;
            }
        });
    }

    public function test_featured_expiration_during_rendering_blocks_publication(): void
    {
        [$supplier] = $this->catalog(['featured_until' => '2026-06-10 12:00:30']);
        $this->service()->request($supplier->id);
        $this->fakeRenderer(during: fn () => $this->travel(1)->minutes());

        $this->assertSame('requeued', $this->service()->processNext()['status']);
        $this->assertNull($this->row($supplier)->pdf_path);
    }

    public function test_content_that_never_stops_changing_fails_after_max_churn(): void
    {
        [$supplier, $products] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer(during: fn () => $products[2]->update(['name' => 'اسم '.Str::random(6)]));

        foreach (range(1, 3) as $i) {
            $this->assertSame('requeued', $this->service()->processNext()['status']);
        }
        $this->assertSame(['status' => 'failed', 'code' => 'content_unstable'], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $this->assertNull($this->row($supplier)->pdf_path);
    }

    public function test_a_newer_request_for_other_content_supersedes_the_render_but_one_for_the_same_content_does_not(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer(during: fn () => $this->service()->request($supplier->id, str_repeat('b', 64)));
        $this->assertSame(['status' => 'requeued', 'code' => 'superseded_by_request'], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $this->assertSame([], Storage::disk('catalogs')->allFiles());

        $hash = $this->contentHash($supplier);
        $this->fakeRenderer(during: fn () => $this->service()->request($supplier->id, $hash));
        $this->assertSame('published', $this->service()->processNext()['status']);
    }

    public function test_a_supplier_no_longer_ready_is_not_published(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer(during: fn () => DB::table('suppliers')->where('id', $supplier->id)->update(['is_visible' => false]));

        $this->assertSame('not_ready', $this->service()->processNext()['status']);
        $row = $this->row($supplier);
        $this->assertSame([SupplierCatalog::STATUS_IDLE, 'not_ready', null], [$row->status, $row->last_error_code, $row->pdf_path]);

        // Not ready before rendering: no request at all.
        $this->service()->request($supplier->id);
        $this->assertSame('not_ready', $this->service()->processNext()['status']);
        Http::assertSentCount(1);
    }

    // ---------------------------------------------------------------- images

    public function test_a_gallery_image_dropped_for_memory_blocks_publication_but_a_missing_one_is_a_warning(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer();
        $this->builderAddingWarning(ImagePreparationException::INSUFFICIENT_MEMORY);

        $this->assertSame(['status' => 'retry', 'code' => 'gallery_image_insufficient_memory'], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        Http::assertNothingSent();

        $this->travel(2)->minutes();
        $this->builderAddingWarning(ImagePreparationException::MISSING);
        $this->assertSame('published', $this->service()->processNext()['status']);
        $this->assertSame([['context' => 'product.1.gallery', 'reason' => 'missing']], $this->row($supplier)->warnings);
    }

    public function test_an_unusable_mandatory_image_fails_the_catalog(): void
    {
        [$supplier, $products] = $this->catalog();
        ProductImage::query()->where('product_id', $products[4]->id)->update(['path' => $this->file('product_images', 'not an image')]);
        $this->service()->request($supplier->id);
        $this->fakeRenderer();

        $summary = $this->service()->processNext();

        $this->assertSame('failed', $summary['status']);
        $this->assertStringStartsWith('image_', $summary['code']);
        Http::assertNothingSent();
    }

    private function builderAddingWarning(string $reason): void
    {
        $this->app->bind(CatalogHtmlBuilder::class, fn ($app) => new class($app->make(CatalogAssets::class), $app->make(CatalogImagePreparer::class), $reason) extends CatalogHtmlBuilder
        {
            public function __construct($assets, $preparer, private string $reason)
            {
                parent::__construct($assets, $preparer);
            }

            public function build(CatalogPlan $plan): CatalogHtml
            {
                $html = parent::build($plan);

                return new CatalogHtml($html->html, $html->pageCount, $html->imageCount, [['context' => 'product.1.gallery', 'path' => 'product_images/x.jpg', 'reason' => $this->reason]]);
            }
        });
    }

    // ---------------------------------------------------------------- PDF validation

    /** Plain values only: the class runs in separate processes, so provider data is serialized. */
    public static function invalidPdfs(): array
    {
        return [
            'empty body' => ['empty', PdfValidationException::EMPTY],
            'not a PDF' => ['html', PdfValidationException::NOT_A_PDF],
            'truncated' => ['truncated', PdfValidationException::TRUNCATED],
            'wrong page count' => ['one_page_short', PdfValidationException::PAGE_COUNT],
            'US Letter' => ['letter', PdfValidationException::PAGE_SIZE],
            'unparsable' => ['garbage', PdfValidationException::MALFORMED],
        ];
    }

    #[DataProvider('invalidPdfs')]
    public function test_an_invalid_pdf_is_rejected_and_retried(string $variant, string $reason): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer(fn (Request $request) => match ($variant) {
            'empty' => '',
            'html' => '<html>error</html>',
            'truncated' => substr(self::pdf($this->pagesFor($request)), 0, -12),
            'one_page_short' => self::pdf($this->pagesFor($request) - 1),
            'letter' => self::pdf($this->pagesFor($request), 612, 792),
            'garbage' => "%PDF-1.4\ngarbage\nstartxref\n9\n%%EOF\n",
        });

        $this->assertSame(['status' => 'retry', 'code' => $reason], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $this->assertNull($this->row($supplier)->pdf_path);
        $this->assertSame([], Storage::disk('catalogs')->allFiles());
    }

    public function test_with_the_real_fpdi_parser_a_valid_render_is_published(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->app->instance(CatalogPdfInspector::class, new FpdiPdfInspector);
        $this->fakeRenderer(fn (Request $request) => MinimalPdf::pages($this->pagesFor($request), MinimalPdf::CHROME_A4));

        $this->assertSame('published', $this->service()->processNext()['status']);
        $this->assertSame($this->plan($supplier)->pageCount(), $this->row($supplier)->pdf_pages);
    }

    public static function unrecoverablePdfs(): array
    {
        return [
            'encrypted' => ['encrypted', PdfValidationException::ENCRYPTED],
            'compressed cross-reference' => ['xref_stream', PdfValidationException::UNSUPPORTED],
        ];
    }

    #[DataProvider('unrecoverablePdfs')]
    public function test_with_the_real_fpdi_parser_an_unsupported_pdf_fails_without_retry(string $variant, string $reason): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->app->instance(CatalogPdfInspector::class, new FpdiPdfInspector);
        $this->fakeRenderer(fn (Request $request) => $variant === 'encrypted'
            ? MinimalPdf::build(array_fill(0, $this->pagesFor($request), []), ['encrypt' => true])
            : MinimalPdf::withCrossReferenceStream());

        $this->assertSame(['status' => 'failed', 'code' => $reason], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $this->assertSame([], Storage::disk('catalogs')->allFiles());
    }

    public function test_an_oversized_pdf_fails_without_retry(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        config(['mr_ashraf.catalog.storage.max_pdf_bytes' => 50]);
        $this->fakeRenderer();

        $this->assertSame(['status' => 'failed', 'code' => PdfValidationException::TOO_LARGE], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $this->assertSame([], Storage::disk('catalogs')->allFiles());
    }

    // ---------------------------------------------------------------- retries and the renderer

    public function test_transient_failures_back_off_then_fail_and_a_new_request_is_accepted_after_the_cooldown(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer('{"success":false,"errors":[{"code":10001,"message":"secret detail"}]}', 503, ['Content-Type' => 'application/json']);

        foreach ([60, 300, 900] as $attempt => $delay) {
            $this->assertSame(['status' => 'retry', 'code' => 'renderer_http_503:10001'], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
            $row = $this->row($supplier);
            $this->assertSame($attempt + 1, $row->attempts);
            $this->assertTrue($row->next_attempt_at->equalTo(now()->addSeconds($delay)->startOfSecond()), "backoff {$delay}");
            $this->assertSame('nothing_to_do', $this->service()->processNext()['status'], 'not due yet');
            $this->travel($delay)->seconds();
        }

        $this->assertSame('failed', $this->service()->processNext()['status']);
        Http::assertSentCount(4);

        $this->assertSame(SupplierCatalog::STATUS_FAILED, $this->service()->request($supplier->id)->status, 'inside the cooldown');
        $this->travel(61)->minutes();
        $row = $this->service()->request($supplier->id);
        $this->assertSame([SupplierCatalog::STATUS_QUEUED, 0, null], [$row->status, $row->attempts, $row->last_error_code]);
    }

    public function test_cloudflare_unreachable_is_retried(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        Http::fake(['api.cloudflare.com/*' => Http::failedConnection()]);

        $summary = $this->service()->processNext();

        $this->assertSame('retry', $summary['status']);
        $this->assertStringStartsWith('renderer_network', $summary['code']);
    }

    public function test_a_rate_limit_defers_without_counting_and_pauses_all_requests(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer('{}', 429, ['Content-Type' => 'application/json', 'Retry-After' => '120']);

        $summary = $this->service()->processNext();

        $this->assertSame('deferred', $summary['status']);
        $row = $this->row($supplier);
        $this->assertSame([SupplierCatalog::STATUS_QUEUED, 0], [$row->status, $row->attempts]);
        $this->assertTrue($row->next_attempt_at->equalTo($this->t->addSeconds(120)));
        $this->assertSame('renderer_paused', $this->service()->processNext()['status']);
        Http::assertSentCount(1);
    }

    /** I4: 401 / 403 pause every request for an hour AND count, so they end in `failed`. */
    #[DataProvider('authStatuses')]
    public function test_authentication_failures_pause_the_renderer_and_end_after_max_attempts(int $status): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function ($event) use (&$logged) {
            $logged[] = $event->message.' '.json_encode($event->context);
        });
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer('{"success":false,"errors":[{"code":10000,"message":"Authentication error for token abc"}]}', $status, ['Content-Type' => 'application/json']);

        foreach (range(1, 3) as $attempt) {
            $this->assertSame(['status' => 'retry', 'code' => "renderer_http_{$status}:10000"], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
            $this->assertSame($attempt, $this->row($supplier)->attempts);
            $this->travel(59)->minutes();
            $this->assertSame('renderer_paused', $this->service()->processNext()['status'], 'global pause of one hour');
            $this->travel(2)->minutes();
        }
        $this->assertSame(['status' => 'failed', 'code' => "renderer_http_{$status}:10000"], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $this->travel(2)->hours();
        $this->assertSame('nothing_to_do', $this->service()->processNext()['status'], 'no further request without a new one');

        Http::assertSentCount(4);
        $this->assertSame(SupplierCatalog::STATUS_FAILED, $this->row($supplier)->status);
        $all = implode("\n", $logged);
        $this->assertStringContainsString('catalog.renderer_auth_failed', $all);
        $this->assertStringNotContainsString('Authentication error', $all);
        $this->assertStringNotContainsString('test-token', $all);
    }

    public static function authStatuses(): array
    {
        return ['401' => [401], '403' => [403]];
    }

    // ---------------------------------------------------------------- I3: budget reconciliation

    private function reservedMs(): int
    {
        return (int) DB::table('catalog_render_usage')->where('day', '2026-06-10')->value('reserved_ms');
    }

    private function estimateFor(Supplier $supplier): int
    {
        return 2000 + 200 * $this->plan($supplier)->pageCount();
    }

    public function test_a_response_without_x_browser_ms_used_keeps_at_least_the_estimate(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        Http::fake(['api.cloudflare.com/*' => fn (Request $request) => Http::response(self::pdf($this->pagesFor($request)), 200, ['Content-Type' => 'application/pdf'])]);

        $this->assertSame('published', $this->service()->processNext()['status']);
        // The faked exchange takes far less than the estimate, so the estimate is booked.
        $this->assertSame($this->estimateFor($supplier), $this->reservedMs());
        $this->assertSame(1, (int) DB::table('catalog_render_usage')->value('requests'));
    }

    public function test_without_the_header_a_longer_exchange_than_the_estimate_is_booked_in_full(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->app->instance(CatalogPdfRenderer::class, new StubPdfRenderer(new PdfRenderResult(PdfRenderResult::TRANSIENT, 'network:28', durationMs: 95_000)));

        $this->assertSame('retry', $this->service()->processNext()['status']);
        $this->assertSame(95_000, $this->reservedMs(), 'interrupted request: wall time of the exchange');
    }

    public function test_the_reported_browser_time_replaces_the_reservation_even_on_errors(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->app->instance(CatalogPdfRenderer::class, new StubPdfRenderer(new PdfRenderResult(PdfRenderResult::TRANSIENT, 'http_500', 500, browserMs: 750, durationMs: 40_000)));

        $this->service()->processNext();
        $this->assertSame(750, $this->reservedMs());
    }

    public function test_a_request_refused_before_sending_releases_its_reservation_and_does_not_pace(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->app->instance(CatalogPdfRenderer::class, new StubPdfRenderer(new PdfRenderResult(PdfRenderResult::PERMANENT, 'payload_too_large', sent: false)));

        $this->assertSame(['status' => 'failed', 'code' => 'renderer_payload_too_large'], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $this->assertSame(0, $this->reservedMs());
        $this->assertNull(Cache::get('catalog:renderer:next_request_at'));
    }

    public function test_an_exception_after_the_reservation_never_releases_it(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->app->instance(CatalogPdfRenderer::class, new StubPdfRenderer(new \RuntimeException('connection reset mid-transfer')));

        $this->assertSame(['status' => 'retry', 'code' => 'exception'], array_intersect_key($this->service()->processNext(), ['status' => 1, 'code' => 1]));
        $this->assertSame($this->estimateFor($supplier), $this->reservedMs(), 'the request may have reached Cloudflare');
    }

    public function test_reservations_accumulate_per_utc_day_and_a_new_day_starts_empty(): void
    {
        [$a] = $this->catalog();
        [$b] = $this->catalog();
        $this->fakeRenderer();
        $this->service()->request($a->id);
        $this->service()->request($b->id);

        $this->service()->processNext();
        $this->travelTo(CarbonImmutable::parse('2026-06-10 23:59:59', 'UTC'));
        $this->service()->processNext();
        $this->assertSame(6400, $this->reservedMs());

        $this->travelTo(CarbonImmutable::parse('2026-06-11 00:00:00', 'UTC'));
        $this->assertSame(540_000, app(CatalogRenderBudget::class)->remainingMs(now()));
    }

    public function test_the_renderer_marks_a_locally_refused_payload_as_not_sent(): void
    {
        config(['mr_ashraf.catalog.max_html_bytes' => 10]);

        $result = app(CloudflarePdfRenderer::class)->render(str_repeat('a', 5 * 1024 * 1024), Storage::disk('catalogs')->path('x.part'));

        $this->assertSame([PdfRenderResult::PERMANENT, 'payload_too_large', false], [$result->outcome, $result->code, $result->sent]);
        Http::assertNothingSent();
    }

    public function test_the_renderer_measures_an_interrupted_exchange_and_reports_it_as_sent(): void
    {
        Http::fake(['api.cloudflare.com/*' => Http::failedConnection()]);

        $result = app(CloudflarePdfRenderer::class)->render('<html></html>', Storage::disk('catalogs')->path('x.part'));

        $this->assertSame([PdfRenderResult::TRANSIENT, true, null], [$result->outcome, $result->sent, $result->browserMs]);
        $this->assertGreaterThanOrEqual(0, $result->durationMs);
    }

    public function test_an_exhausted_daily_budget_waits_for_the_next_utc_day_without_failing(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer();
        DB::table('catalog_render_usage')->insert(['day' => '2026-06-10', 'reserved_ms' => 540_000 - 2500, 'requests' => 99]);

        // The smallest catalog would fit, this one (≥ 10 pages) does not: deferred, not counted.
        $summary = $this->service()->processNext();
        $this->assertSame(['status' => 'deferred', 'code' => 'render_budget_exhausted'], array_intersect_key($summary, ['status' => 1, 'code' => 1]));
        $row = $this->row($supplier);
        $this->assertSame([SupplierCatalog::STATUS_QUEUED, 0], [$row->status, $row->attempts]);
        $this->assertSame('2026-06-11 00:05:00', $row->next_attempt_at->format('Y-m-d H:i:s'));
        $this->assertSame('renderer_paused', $this->service()->processNext()['status']);
        Http::assertNothingSent();

        $this->travelTo(CarbonImmutable::parse('2026-06-11 00:05:00', 'UTC'));
        $this->assertSame('published', $this->service()->processNext()['status']);
    }

    public function test_logs_never_contain_the_token_the_html_or_provider_messages(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function ($event) use (&$logged) {
            $logged[] = $event->message.' '.json_encode($event->context, JSON_UNESCAPED_UNICODE);
        });
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $this->fakeRenderer('{"success":false,"errors":[{"code":10001,"message":"secret detail"}]}', 500, ['Content-Type' => 'application/json']);
        $this->service()->processNext();

        $all = implode("\n", $logged);
        $this->assertStringContainsString('catalog.render_request', $all);
        $this->assertStringContainsString('catalog.retry_scheduled', $all);
        foreach (['test-token', 'secret detail', 'data:image', $supplier->name] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }

    public function test_the_worker_image_budget_is_applied_only_during_the_run(): void
    {
        [$supplier] = $this->catalog();
        $this->service()->request($supplier->id);
        $seen = new ArrayObject;
        $this->fakeRenderer();
        $this->app->bind(CatalogHtmlBuilder::class, fn ($app) => new class($app->make(CatalogAssets::class), $app->make(CatalogImagePreparer::class), $seen) extends CatalogHtmlBuilder
        {
            public function __construct($assets, $preparer, private ArrayObject $seen)
            {
                parent::__construct($assets, $preparer);
            }

            public function build(CatalogPlan $plan): CatalogHtml
            {
                $this->seen['limit'] = config('mr_ashraf.catalog.images.memory_limit_bytes');

                return parent::build($plan);
            }
        });
        config(['mr_ashraf.catalog.generation.image_memory_limit_bytes' => 300 * 1024 * 1024]);

        $this->service()->processNext();

        $ini = ini_get('memory_limit');
        $this->assertSame($ini === '-1' ? 300 * 1024 * 1024 : min(300 * 1024 * 1024, (int) $ini * 1024 ** 2), $seen['limit']);
        $this->assertNull(config('mr_ashraf.catalog.images.memory_limit_bytes'), 'restored');
    }

    public function test_stored_paths_are_accepted_only_in_the_published_form(): void
    {
        $storage = app(CatalogPdfStorage::class);
        Storage::disk('catalogs')->put('secret.pdf', 'x');

        foreach (['secret.pdf', '../secret.pdf', 'pdfs/1/../../secret.pdf', 'pdfs/1/'.str_repeat('a', 16).'-'.str_repeat('b', 32).'.pdf/../x', '/etc/passwd', 'tmp/'.str_repeat('a', 32).'.pdf.part', null] as $path) {
            $this->assertFalse(CatalogPdfStorage::isPublishedPath($path), (string) $path);
            $this->assertNull($storage->absolutePath($path));
        }
        $storage->delete('secret.pdf');
        Storage::disk('catalogs')->assertExists('secret.pdf');
    }

    // ---------------------------------------------------------------- cleanup

    public function test_cleanup_keeps_referenced_and_recent_files_and_deletes_old_unreferenced_ones(): void
    {
        [$supplier] = $this->catalog();
        $this->fakeRenderer();
        $this->service()->request($supplier->id);
        $this->service()->processNext();
        $referenced = $this->row($supplier)->pdf_path;
        $disk = Storage::disk('catalogs');

        $old = "pdfs/{$supplier->id}/".str_repeat('1', 16).'-'.str_repeat('a', 32).'.pdf';
        $recent = "pdfs/{$supplier->id}/".str_repeat('2', 16).'-'.str_repeat('b', 32).'.pdf';
        $oldTmp = 'tmp/'.str_repeat('c', 32).'.pdf.part';
        $foreign = 'notes.txt';
        foreach ([$old, $recent, $oldTmp, $foreign] as $path) {
            $disk->put($path, 'x');
        }
        foreach ([$referenced, $old, $oldTmp, $foreign] as $path) {
            touch($disk->path($path), time() - 7200);
        }

        $this->artisan('catalogs:clean')->assertSuccessful();

        $disk->assertExists([$referenced, $recent, $foreign]);
        $disk->assertMissing([$old, $oldTmp]);
    }
}

/** Renderer double: returns (or throws) a fixed outcome without any HTTP request. */
class StubPdfRenderer implements CatalogPdfRenderer
{
    public function __construct(private PdfRenderResult|\Throwable $outcome) {}

    public function configured(): bool
    {
        return true;
    }

    public function render(string $html, string $targetPath): PdfRenderResult
    {
        if ($this->outcome instanceof \Throwable) {
            throw $this->outcome;
        }

        return $this->outcome;
    }
}

/** PDF parser double for the generation flow: reads the /Count and /MediaBox of self::pdf() (FPDI itself: CatalogPdfInspectorTest). */
class FakePdfInspector implements CatalogPdfInspector
{
    public function available(): bool
    {
        return true;
    }

    public function inspect(string $absolutePath): PdfStructure
    {
        $pdf = (string) file_get_contents($absolutePath);
        if (! preg_match('#/Count (\d+) /MediaBox \[0 0 ([\d.]+) ([\d.]+)\]#', $pdf, $m)) {
            throw new PdfValidationException(PdfValidationException::MALFORMED);
        }

        return new PdfStructure((int) $m[1], array_fill(0, (int) $m[1], [(float) $m[2], (float) $m[3]]));
    }
}
