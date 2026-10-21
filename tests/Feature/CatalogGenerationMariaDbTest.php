<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\SupplierCatalog;
use App\Services\CatalogGenerationService;
use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\Content\CatalogContentFingerprint;
use App\Support\Catalog\Generation\CatalogRenderBudget;
use App\Support\Catalog\Pdf\CatalogPdfInspector;
use App\Support\Catalog\Pdf\CatalogPdfRenderer;
use App\Support\Catalog\Pdf\CatalogPdfStorage;
use App\Support\Catalog\Pdf\FpdiPdfInspector;
use App\Support\Catalog\Pdf\PdfRenderResult;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use ReflectionMethod;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Tests\Support\MariaDbGate;
use Tests\Support\MinimalPdf;
use Tests\TestCase;

/**
 * S6 on a real MariaDB server (opt-in: MARIADB_VERIFY=1 plus MARIADB_EXPECTED_*; skipped
 * otherwise). Every test passes MariaDbGate before `migrate:fresh` on the isolated scratch
 * database. No transaction wraps the tests: writes are committed, so a second connection and two
 * worker processes (tests/Fixtures/catalog-mariadb-worker.php, 30 s limit each) see them.
 */
class CatalogGenerationMariaDbTest extends TestCase
{
    private CarbonImmutable $t;

    protected function setUp(): void
    {
        parent::setUp();

        if (! MariaDbGate::enabled()) {
            $this->markTestSkipped('Opt-in MariaDB verification (MARIADB_VERIFY=1, see Tests\Support\MariaDbGate).');
        }
        $identity = MariaDbGate::assert();
        $this->recordResult('gate', $identity);

        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));

        Storage::fake('public');
        Storage::fake('local');
        Storage::fake('catalogs');
        Http::preventStrayRequests();
        Sleep::fake();
        config([
            'mr_ashraf.catalog.enabled' => true,
            'services.cloudflare_browser_run.account_id' => 'stub-account',
            'services.cloudflare_browser_run.token' => 'stub-token',
            'database.connections.second' => config('database.connections.mysql'),
        ]);
        $this->app->instance(CatalogPdfInspector::class, new FpdiPdfInspector);
        $this->t = CarbonImmutable::parse('2026-06-10 12:00:00', 'UTC');
    }

    protected function tearDown(): void
    {
        if (MariaDbGate::enabled()) {
            DB::purge('second');
        }

        parent::tearDown();
    }

    private function service(): CatalogGenerationService
    {
        return app(CatalogGenerationService::class);
    }

    private function second(): Connection
    {
        return DB::connection('second');
    }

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

    /** A ready catalog: 8 products in one Parent, one image each. */
    private function catalog(): Supplier
    {
        $supplier = Supplier::factory()->create([
            'logo' => $this->file('suppliers/logos'), 'catalog_cover' => $this->file('suppliers/catalog_covers'),
            'created_at' => '2023-03-01 08:00:00',
        ]);
        $parent = Category::factory()->create(['image' => $this->file('categories'), 'catalog_cover' => $this->file('categories/catalog_covers')]);
        foreach (range(1, 8) as $i) {
            $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id, 'created_at' => CarbonImmutable::parse('2026-01-01')->addDays($i)]);
            ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => true]);
        }

        return $supplier;
    }

    /** Stub renderer: runs $during (the render is "in flight"), then writes a valid A4 PDF. */
    private function renderer(?Closure $during = null): void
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

    private function row(int $supplierId): object
    {
        return DB::table('supplier_catalogs')->where('supplier_id', $supplierId)->first();
    }

    /** The claim UPDATE of CatalogGenerationService::claimNext (private), invoked directly. */
    private function claimNext(): mixed
    {
        return (new ReflectionMethod(CatalogGenerationService::class, 'claimNext'))->invoke($this->service());
    }

    private function errorCode(QueryException $e): int
    {
        return (int) ($e->errorInfo[1] ?? 0);
    }

    private function recordResult(string $name, array $data): void
    {
        $dir = (string) getenv('MARIADB_RESULTS_DIR');
        if ($dir !== '' && is_dir($dir)) {
            file_put_contents($dir.'/'.$this->name().'-'.$name.'.json', json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 1 ------------------------------------------------------------------------------- schema

    public function test_schema_constraints_and_column_types(): void
    {
        $columns = collect(DB::select("SELECT COLUMN_NAME AS name, DATA_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'supplier_catalogs'"))
            ->pluck('type', 'name');
        foreach (['pdf_valid_until', 'published_at', 'requested_at', 'next_attempt_at', 'last_error_at', 'lease_expires_at', 'generation_started_at', 'created_at', 'updated_at'] as $column) {
            $this->assertSame('datetime', $columns[$column], $column);
        }
        foreach (['request_seq', 'claimed_seq', 'lease_token', 'pdf_bytes'] as $column) {
            $this->assertSame('bigint', $columns[$column], $column);
        }
        $this->assertSame('char', $columns['pdf_content_hash']);
        $this->assertSame('longtext', $columns['warnings'], 'MariaDB 10.4 JSON is LONGTEXT + json_valid CHECK');

        $indexes = collect(DB::select('SHOW INDEX FROM supplier_catalogs'))->groupBy('Key_name')
            ->map(fn ($rows) => ['unique' => (int) $rows[0]->Non_unique === 0, 'columns' => $rows->sortBy('Seq_in_index')->pluck('Column_name')->all()]);
        $this->assertContains(['unique' => true, 'columns' => ['supplier_id']], $indexes->values()->all());
        $this->assertContains(['unique' => false, 'columns' => ['status', 'next_attempt_at']], $indexes->values()->all());
        $this->assertContains(['unique' => false, 'columns' => ['status', 'lease_expires_at']], $indexes->values()->all());

        $fk = DB::selectOne("SELECT DELETE_RULE AS rule, REFERENCED_TABLE_NAME AS ref FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'supplier_catalogs'");
        $this->assertSame(['CASCADE', 'suppliers'], [$fk->rule, $fk->ref]);
        $check = DB::selectOne("SELECT CHECK_CLAUSE AS clause FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'supplier_catalogs'");
        $this->assertStringContainsString('json_valid', $check->clause);

        $usage = collect(DB::select("SELECT COLUMN_NAME AS name, DATA_TYPE AS type, COLUMN_KEY AS k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'catalog_render_usage'"))->keyBy('name');
        $this->assertSame(['date', 'PRI'], [$usage['day']->type, $usage['day']->k]);
        $this->assertSame('bigint', $usage['reserved_ms']->type);

        $supplier = Supplier::factory()->create();
        $this->service()->request($supplier->id);
        try {
            DB::table('supplier_catalogs')->insert(['supplier_id' => $supplier->id, 'status' => 'idle']);
            $this->fail('duplicate supplier row accepted');
        } catch (QueryException $e) {
            $this->assertSame(1062, $this->errorCode($e));
        }
        try {
            DB::table('supplier_catalogs')->where('supplier_id', $supplier->id)->update(['warnings' => 'not json']);
            $this->fail('invalid JSON accepted');
        } catch (QueryException $e) {
            $this->assertSame(4025, $this->errorCode($e), 'CHECK constraint violated');
        }
        DB::table('supplier_catalogs')->where('supplier_id', $supplier->id)->update(['warnings' => json_encode([['context' => 'product.1.gallery', 'reason' => 'missing']])]);
        $this->assertSame([['context' => 'product.1.gallery', 'reason' => 'missing']], SupplierCatalog::query()->where('supplier_id', $supplier->id)->first()->warnings);

        DB::table('suppliers')->where('id', $supplier->id)->delete();
        $this->assertSame(0, DB::table('supplier_catalogs')->count(), 'removed with the supplier');
    }

    // 2 ---------------------------------------------------------------------- atomic claim

    public function test_the_claim_is_one_atomic_conditional_update(): void
    {
        $this->travelTo($this->t);
        $supplier = $this->catalog();
        foreach (range(1, 3) as $i) {
            $this->service()->request($supplier->id);
        }
        $seen = null;
        $this->renderer(function () use ($supplier, &$seen) {
            $seen = (array) $this->row($supplier->id);
            $seen['second_claim'] = $this->claimNext();
            $seen['raw_claim_from_second_connection'] = $this->second()->table('supplier_catalogs')->where('supplier_id', $supplier->id)
                ->where('status', 'queued')->update(['status' => 'generating', 'lease_owner' => 'intruder', 'lease_token' => DB::raw('lease_token + 1')]);
        });

        $this->assertSame('published', $this->service()->processNext()['status']);

        $this->assertSame(['generating', 1, 1, 3, 3], [$seen['status'], (int) $seen['lease_token'], (int) $seen['attempts'], (int) $seen['claimed_seq'], (int) $seen['request_seq']]);
        $this->assertSame('2026-06-10 12:10:00', $seen['lease_expires_at']);
        $this->assertSame('2026-06-10 12:00:00', $seen['generation_started_at']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $seen['lease_owner']);
        $this->assertNull($seen['second_claim'], 'a generating row cannot be claimed again');
        $this->assertSame(0, $seen['raw_claim_from_second_connection']);

        $row = $this->row($supplier->id);
        $this->assertSame(['idle', 1, 0, null], [$row->status, (int) $row->lease_token, (int) $row->attempts, $row->lease_owner]);
        $this->assertTrue(CatalogPdfStorage::isPublishedPath($row->pdf_path));
    }

    // 3 --------------------------------------------------------- snapshot and row locks

    public function test_a_claim_against_a_repeatable_read_snapshot_or_a_locked_row_cannot_double_claim(): void
    {
        $this->travelTo($this->t);
        $supplier = Supplier::factory()->create();
        $this->service()->request($supplier->id);
        $a = $this->second();
        $snapshotIsolation = (int) $a->selectOne('SELECT @@innodb_snapshot_isolation AS s')->s;
        $outcomes = [];

        // A reads the queued row inside a transaction; B claims and commits; then A attempts
        // the same conditional claim. Run under each isolation level explicitly (Hostinger:
        // READ COMMITTED; the MariaDB default: REPEATABLE READ). Accepted outcomes only:
        // - READ COMMITTED: the UPDATE matches 0 rows (it sees B's committed row);
        // - REPEATABLE READ, innodb_snapshot_isolation=ON (11.6.2+ default): error 1020
        //   (ER_CHECKREAD, the row changed after A's snapshot), which Laravel treats as a
        //   retryable concurrency error;
        // - REPEATABLE READ, innodb_snapshot_isolation=OFF: 0 rows, the snapshot still reads queued.
        // Any other SQL error is rethrown. Either way exactly one claim is persisted.
        foreach (['READ COMMITTED', 'REPEATABLE READ'] as $level) {
            DB::table('supplier_catalogs')->update(['status' => 'queued', 'lease_owner' => null, 'lease_expires_at' => null]);
            $before = $this->row($supplier->id);

            $a->statement("SET SESSION TRANSACTION ISOLATION LEVEL {$level}");
            $a->beginTransaction();
            $this->assertSame('queued', $a->table('supplier_catalogs')->where('supplier_id', $supplier->id)->value('status'));
            $claim = $this->claimNext();
            $this->assertNotNull($claim);

            try {
                $updated = $a->table('supplier_catalogs')->where('supplier_id', $supplier->id)->where('status', 'queued')
                    ->update(['status' => 'generating', 'lease_owner' => 'from-snapshot']);
                $this->assertFalse($level === 'REPEATABLE READ' && $snapshotIsolation === 1, 'a stale-snapshot UPDATE must raise 1020');
                $this->assertSame(0, $updated, "{$level}: the conditional claim matches nothing");
                $this->assertSame(
                    $level === 'READ COMMITTED' ? 'generating' : 'queued',
                    $a->table('supplier_catalogs')->where('supplier_id', $supplier->id)->value('status'),
                    "{$level}: what A's next read sees",
                );
                $outcomes[$level] = 'no_rows';
            } catch (QueryException $e) {
                if ($this->errorCode($e) !== 1020 || $level !== 'REPEATABLE READ' || $snapshotIsolation !== 1) {
                    throw $e;
                }
                $outcomes[$level] = 'er_checkread_1020';
            } finally {
                $a->rollBack();
            }

            $row = $this->row($supplier->id);
            $this->assertSame(
                ['generating', $claim->owner, (int) $before->lease_token + 1, (int) $before->attempts + 1],
                [$row->status, $row->lease_owner, (int) $row->lease_token, (int) $row->attempts],
                "{$level}: exactly B's claim is persisted",
            );
        }
        $this->recordResult('snapshot', ['innodb_snapshot_isolation' => $snapshotIsolation, 'outcomes' => $outcomes]);
        $a->statement('SET SESSION tx_isolation = @@GLOBAL.tx_isolation');

        // A holds the row lock of an uncommitted claim (server default isolation): B waits,
        // times out, then finds nothing claimable.
        DB::table('supplier_catalogs')->update(['status' => 'queued', 'lease_owner' => null, 'lease_expires_at' => null]);
        $a->beginTransaction();
        $this->assertSame(1, $a->table('supplier_catalogs')->where('supplier_id', $supplier->id)->where('status', 'queued')
            ->update(['status' => 'generating', 'lease_owner' => 'holder', 'lease_expires_at' => $this->t->addMinutes(10)]));
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $started = microtime(true);
        try {
            $this->claimNext();
            $this->fail('the claim must wait for the row lock');
        } catch (QueryException $e) {
            $this->assertSame(1205, $this->errorCode($e), 'lock wait timeout');
        }
        $waited = microtime(true) - $started;
        $a->commit();

        $this->assertNull($this->claimNext(), 'after the commit the row is generating');
        $this->assertSame('holder', $this->row($supplier->id)->lease_owner);
        $this->assertGreaterThanOrEqual(2.5, $waited, 'three attempts of the fenced write, ~1 s each');
        $this->recordResult('lock-wait', ['waited_seconds' => round($waited, 2)]);
    }

    // 4 ------------------------------------------------------------------------- fencing

    public function test_a_committed_takeover_from_another_connection_fences_the_old_worker(): void
    {
        $this->travelTo($this->t);
        $first = $this->catalog();
        $this->service()->request($first->id);
        $this->renderer(fn () => $this->second()->table('supplier_catalogs')->where('supplier_id', $first->id)
            ->update(['lease_token' => DB::raw('lease_token + 1'), 'lease_owner' => 'other', 'lease_expires_at' => now()->addMinutes(10)]));

        $this->assertSame('lease_lost', $this->service()->processNext()['status']);
        $row = $this->row($first->id);
        $this->assertSame(['generating', 'other', 2, null], [$row->status, $row->lease_owner, (int) $row->lease_token, $row->pdf_path]);

        // Token only (same owner string): still fenced.
        $second = $this->catalog();
        $this->service()->request($second->id);
        $this->renderer(fn () => $this->second()->table('supplier_catalogs')->where('supplier_id', $second->id)->update(['lease_token' => DB::raw('lease_token + 1')]));
        $this->assertSame('lease_lost', $this->service()->processNext()['status']);
        $this->assertNull($this->row($second->id)->pdf_path);
        $this->assertSame([], Storage::disk('catalogs')->allFiles(), 'candidates deleted');
    }

    // 5 ------------------------------------------------------------------------- DATETIME

    public function test_datetime_boundaries_precision_and_session_time_zone(): void
    {
        $this->travelTo($this->t);
        $a = Supplier::factory()->create();
        $b = Supplier::factory()->create();
        $this->service()->request($a->id);
        $this->service()->request($b->id);
        DB::table('supplier_catalogs')->where('supplier_id', $a->id)->update(['status' => 'generating', 'lease_owner' => 'x', 'attempts' => 1, 'lease_expires_at' => '2026-06-10 12:00:00']);
        DB::table('supplier_catalogs')->where('supplier_id', $b->id)->update(['status' => 'generating', 'lease_owner' => 'y', 'attempts' => 1, 'lease_expires_at' => '2026-06-10 12:00:01']);

        $this->assertSame(1, $this->service()->recoverExpiredLeases(), 'expiring exactly now is expired (<=); one second later is not');
        $this->assertSame(['queued', 'generating'], [$this->row($a->id)->status, $this->row($b->id)->status]);
        $this->assertSame('2026-06-10 12:01:00', $this->row($a->id)->next_attempt_at, 'backoff 60 s');

        // Sub-second times are cut to the second, never rounded up.
        $c = Supplier::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-06-10 12:00:00.999', 'UTC'));
        $this->service()->request($c->id);
        $this->assertSame('2026-06-10 12:00:00', DB::selectOne('SELECT CAST(requested_at AS CHAR) AS v FROM supplier_catalogs WHERE supplier_id = ?', [$c->id])->v);

        // A session time zone does not shift DATETIME values or comparisons.
        DB::statement("SET time_zone = '+03:00'");
        $d = Supplier::factory()->create();
        $this->travelTo($this->t);
        $this->service()->request($d->id);
        $this->assertSame('2026-06-10 12:00:00', DB::selectOne('SELECT CAST(requested_at AS CHAR) AS v FROM supplier_catalogs WHERE supplier_id = ?', [$d->id])->v);
        $this->assertSame(1, DB::table('supplier_catalogs')->where('supplier_id', $d->id)->where('requested_at', '<=', $this->t)->count());
        DB::statement("SET time_zone = '+00:00'");

        // Publication exactly at the lease expiry is refused (lease_expires_at > now).
        DB::table('supplier_catalogs')->delete();
        $e = $this->catalog();
        $this->service()->request($e->id);
        $this->renderer(fn () => $this->travelTo($this->t->addSeconds(600)));
        $summary = $this->service()->processNext();
        $this->assertSame(['retry', 'lease_expired'], [$summary['status'], $summary['code']]);
        $this->assertNull($this->row($e->id)->pdf_path);
    }

    // 6 ------------------------------------------------------------------ request_seq

    public function test_a_committed_request_for_other_content_supersedes_but_one_for_the_same_content_does_not(): void
    {
        $this->travelTo($this->t);
        $supplier = $this->catalog();
        $this->service()->request($supplier->id);
        $this->renderer(fn () => $this->service()->request($supplier->id, str_repeat('b', 64)));

        $summary = $this->service()->processNext();
        $this->assertSame(['requeued', 'superseded_by_request'], [$summary['status'], $summary['code']]);
        $row = $this->row($supplier->id);
        $this->assertSame(['queued', 2, 1, 1], [$row->status, (int) $row->request_seq, (int) $row->claimed_seq, (int) $row->churn]);
        $this->assertNull($row->pdf_path);

        $this->renderer(fn () => $this->service()->request($supplier->id, $this->currentHash($supplier)));
        $this->assertSame('published', $this->service()->processNext()['status']);
        $row = $this->row($supplier->id);
        $this->assertSame(['idle', 3, 2], [$row->status, (int) $row->request_seq, (int) $row->claimed_seq], 'published although request_seq > claimed_seq: same key');
    }

    private function currentHash(Supplier $supplier): string
    {
        $result = app(CatalogReadiness::class)->evaluate($supplier->id, now());

        return app(CatalogContentFingerprint::class)->key($result->snapshot, app(CatalogPlanner::class)->plan($result->snapshot))->hash;
    }

    // 7 ------------------------------------------------------------- budget row lock

    public function test_budget_reservations_wait_for_the_row_lock_and_lose_no_update(): void
    {
        $budget = app(CatalogRenderBudget::class);
        $this->assertNotNull($budget->reserve(1000, $this->t));

        $a = $this->second();
        $a->beginTransaction();
        $a->table('catalog_render_usage')->where('day', '2026-06-10')->lockForUpdate()->first();
        $a->table('catalog_render_usage')->where('day', '2026-06-10')->update(['reserved_ms' => DB::raw('reserved_ms + 500')]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $budget->reserve(2000, $this->t);
            $this->fail('the reservation must wait for the row lock');
        } catch (QueryException $e) {
            $this->assertSame(1205, $this->errorCode($e));
        }
        $a->commit();
        $this->assertNotNull($budget->reserve(2000, $this->t));
        $this->assertSame(3500, (int) DB::table('catalog_render_usage')->where('day', '2026-06-10')->value('reserved_ms'), 'no lost update');

        // A new day row inserted by A (uncommitted) blocks B's insertOrIgnore + FOR UPDATE the same way.
        $a->beginTransaction();
        $a->table('catalog_render_usage')->insertOrIgnore(['day' => '2026-06-11', 'reserved_ms' => 700, 'requests' => 1]);
        try {
            $budget->reserve(300, CarbonImmutable::parse('2026-06-11 08:00:00', 'UTC'));
            $this->fail('must wait for the uncommitted new day row');
        } catch (QueryException $e) {
            $this->assertContains($this->errorCode($e), [1205, 1213]);
        }
        $a->commit();
        $this->assertNotNull($budget->reserve(300, CarbonImmutable::parse('2026-06-11 08:00:00', 'UTC')));
        $this->assertSame(1000, (int) DB::table('catalog_render_usage')->where('day', '2026-06-11')->value('reserved_ms'));

        $budget->settle(['day' => '2026-06-11', 'ms' => 300], 120, $this->t);
        $this->assertSame(820, (int) DB::table('catalog_render_usage')->where('day', '2026-06-11')->value('reserved_ms'));
    }

    // 8-10 ---------------------------------------------------------------- two workers

    /**
     * Starts two worker processes that begin processNext() at the same instant.
     *
     * @return list<array{pid: int, runs: list<array<string, mixed>>, events: list<array<string, mixed>>, peak_bytes: int}>
     */
    private function runTwoWorkers(string $cacheStore, int $maxRuns, int $renderDelayMs): array
    {
        $dir = storage_path('framework/testing/mariadb-workers-'.Str::random(6));
        File::ensureDirectoryExists($dir);
        $startAt = sprintf('%.3f', microtime(true) + 4.0);
        $processes = [];
        foreach ([1, 2] as $n) {
            $process = new Process(
                [PHP_BINARY, '-d', 'memory_limit=192M', base_path('tests/Fixtures/catalog-mariadb-worker.php'), "{$dir}/worker-{$n}.json", $startAt, (string) $maxRuns, (string) $renderDelayMs],
                base_path(),
                ['CACHE_STORE' => $cacheStore, 'LOG_CHANNEL' => 'null', 'WORKER_DISK_ROOT' => storage_path('framework/testing/disks')],
            );
            $process->setTimeout(30);
            $process->start();
            $processes[$n] = $process;
        }

        $results = [];
        foreach ($processes as $n => $process) {
            try {
                $process->wait();
            } catch (ProcessTimedOutException) {
                foreach ($processes as $other) {
                    $other->stop(0);
                }
                $this->fail("worker {$n} exceeded 30 s");
            }
            $this->assertSame(0, $process->getExitCode(), "worker {$n}: ".substr($process->getErrorOutput(), 0, 2000));
            $results[] = json_decode((string) file_get_contents("{$dir}/worker-{$n}.json"), true, flags: JSON_THROW_ON_ERROR);
        }
        File::deleteDirectory($dir);
        $this->recordResult('workers', $results);

        return $results;
    }

    /** @return array<int, int> supplier id => number of events with this message across workers */
    private function eventsPerSupplier(array $results, string $message): array
    {
        $counts = [];
        foreach ($results as $result) {
            foreach ($result['events'] as $event) {
                if ($event['message'] === $message) {
                    $id = (int) $event['context']['supplier_id'];
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                }
            }
        }
        ksort($counts);

        return $counts;
    }

    public function test_two_workers_sharing_the_database_lock_process_one_catalog_at_a_time(): void
    {
        $a = $this->catalog();
        $b = $this->catalog();
        $this->service()->request($a->id);
        $this->service()->request($b->id);

        $results = $this->runTwoWorkers('database', 1, 2500);

        $statuses = array_map(fn ($r) => $r['runs'][0]['status'], $results);
        sort($statuses);
        $this->assertSame(['busy', 'published'], $statuses, 'one worker holds the global lock, the other backs off');
        $claimed = $this->eventsPerSupplier($results, 'catalog.claimed');
        $this->assertSame([1], array_values($claimed), 'exactly one claim in total');
        $publishedId = array_key_first($claimed);
        $this->assertSame([1], array_values($this->eventsPerSupplier($results, 'catalog.published')));
        $winner = array_values(array_filter($results, fn ($r) => $r['runs'][0]['status'] === 'published'))[0];
        $this->assertSame($publishedId, (int) $winner['runs'][0]['supplier_id']);

        $rows = DB::table('supplier_catalogs')->get()->keyBy('supplier_id');
        $this->assertSame('idle', $rows[$publishedId]->status);
        $this->assertNotNull($rows[$publishedId]->pdf_path);
        $other = $publishedId === $a->id ? $b->id : $a->id;
        $this->assertSame(['queued', 0, 0, null], [$rows[$other]->status, (int) $rows[$other]->lease_token, (int) $rows[$other]->attempts, $rows[$other]->pdf_path]);
        $this->assertSame(0, DB::table('cache_locks')->count(), 'lock released');
    }

    public function test_two_workers_without_a_shared_lock_claim_and_publish_each_catalog_exactly_once(): void
    {
        $suppliers = [$this->catalog(), $this->catalog(), $this->catalog()];
        foreach ($suppliers as $supplier) {
            $this->service()->request($supplier->id);
        }
        $ids = array_map(fn ($s) => $s->id, $suppliers);
        sort($ids);

        // Separate array caches: the global lock is NOT shared, only the row conditions protect.
        $results = $this->runTwoWorkers('array', 4, 1500);

        $this->assertSame(array_fill_keys($ids, 1), $this->eventsPerSupplier($results, 'catalog.claimed'), 'each supplier claimed exactly once');
        $this->assertSame(array_fill_keys($ids, 1), $this->eventsPerSupplier($results, 'catalog.published'), 'each supplier published exactly once');
        foreach (['catalog.lease_lost', 'catalog.superseded', 'catalog.retry_scheduled', 'catalog.failed'] as $message) {
            $this->assertSame([], $this->eventsPerSupplier($results, $message), $message);
        }
        foreach ($results as $i => $result) {
            $this->assertNotSame([], array_filter($result['events'], fn ($e) => $e['message'] === 'catalog.claimed'), "worker {$i} claimed at least one catalog (they really ran in parallel)");
        }
        $claimsByWorker = array_map(fn ($r) => array_map(fn ($e) => $e['context']['supplier_id'], array_values(array_filter($r['events'], fn ($e) => $e['message'] === 'catalog.claimed'))), $results);
        $this->assertSame([], array_intersect($claimsByWorker[0], $claimsByWorker[1]), 'no supplier claimed by both workers');

        $rows = DB::table('supplier_catalogs')->orderBy('supplier_id')->get();
        $this->assertSame(array_fill(0, 3, 'idle'), $rows->pluck('status')->all());
        $this->assertSame([1, 1, 1], $rows->pluck('lease_token')->map(fn ($v) => (int) $v)->all(), 'one claim per row');
        $this->assertSame([0, 0, 0], $rows->pluck('attempts')->map(fn ($v) => (int) $v)->all());
        $this->assertCount(3, $rows->pluck('pdf_path')->unique()->filter());
        foreach ($rows as $row) {
            Storage::disk('catalogs')->assertExists($row->pdf_path);
        }
        $usage = DB::table('catalog_render_usage')->first();
        $this->assertSame([300, 3], [(int) $usage->reserved_ms, (int) $usage->requests], 'concurrent reservations: no lost update');
        $this->recordResult('claims', ['by_worker' => $claimsByWorker]);
    }

    public function test_two_workers_racing_to_recover_one_expired_lease_recover_it_once(): void
    {
        $supplier = Supplier::factory()->create();
        $this->service()->request($supplier->id);
        DB::table('supplier_catalogs')->update(['status' => 'generating', 'lease_token' => 5, 'lease_owner' => 'dead', 'attempts' => 1, 'lease_expires_at' => now()->subMinute()]);

        $results = $this->runTwoWorkers('array', 1, 0);

        $this->assertSame([$supplier->id => 1], $this->eventsPerSupplier($results, 'catalog.lease_expired'), 'recovered by exactly one worker');
        $this->assertSame(1, array_sum(array_map(fn ($r) => (int) $r['runs'][0]['recovered'], $results)));
        $this->assertSame(['nothing_to_do', 'nothing_to_do'], array_map(fn ($r) => $r['runs'][0]['status'], $results), 'the recovered row is not due yet');
        $row = $this->row($supplier->id);
        $this->assertSame(['queued', 5, 1, null, 'lease_expired'], [$row->status, (int) $row->lease_token, (int) $row->attempts, $row->lease_owner, $row->last_error_code]);
    }
}
