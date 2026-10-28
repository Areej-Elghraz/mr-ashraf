<?php

namespace Tests\Feature;

use App\Console\Commands\PruneExpiredCache;
use App\Models\Category;
use App\Models\User;
use App\Services\CatalogGenerationService;
use App\Services\OrphanImageCleaner;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Mockery\MockInterface;
use Tests\Support\RunsOrphanCleanup;
use Tests\TestCase;

/**
 * S8.4: expired database-cache pruning, Sanctum token pruning, maintenance-mode guards and the
 * maintenance schedule. Maintenance mode uses the in-memory `array` driver, so the real
 * storage/framework/down file is never written.
 */
class MaintenanceHygieneTest extends TestCase
{
    use RefreshDatabase;
    use RunsOrphanCleanup;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'database', 'app.maintenance.driver' => 'array']);
    }

    private function down(): void
    {
        $this->app->maintenanceMode()->activate([]);
        $this->assertTrue($this->app->isDownForMaintenance());
    }

    /** @param  list<string>  $keys */
    private function rows(string $table, array $keys, int $expiration): void
    {
        foreach (array_chunk($keys, 200) as $chunk) {
            DB::table($table)->insert(array_map(fn (string $key) => $table === 'cache'
                ? ['key' => $key, 'value' => serialize('v'), 'expiration' => $expiration]
                : ['key' => $key, 'owner' => 'o', 'expiration' => $expiration], $chunk));
        }
    }

    /** @return list<string> */
    private function keys(string $prefix, int $count): array
    {
        return array_map(fn (int $i) => "{$prefix}{$i}", range(1, $count));
    }

    // ---------------------------------------------------------------- Cache pruning

    public function test_only_expired_cache_rows_and_locks_are_deleted(): void
    {
        $now = now()->getTimestamp();
        $this->rows('cache', ['expired-a', 'expired-b', 'expired-now'], $now - 60);
        DB::table('cache')->where('key', 'expired-now')->update(['expiration' => $now]);   // <= now is expired
        $this->rows('cache_locks', ['stale-lock'], $now - 1);

        // Live entries written through the real store.
        Cache::put('otp_password_reset_1', ['hash' => 'x'], 300);
        Cache::add('otp_cooldown_password_reset_identifier_abc', $now + 120, 120);
        Cache::forever('catalog-asset-fingerprint', 'f');
        $lock = Cache::lock('catalog-pdf-worker', 900);
        $this->assertTrue($lock->get());

        $this->artisan('maintenance:prune-cache')->assertSuccessful();

        $this->assertSame(0, DB::table('cache')->whereIn('key', ['expired-a', 'expired-b', 'expired-now'])->count());
        $this->assertSame(0, DB::table('cache_locks')->where('key', 'stale-lock')->count());
        $this->assertSame(['hash' => 'x'], Cache::get('otp_password_reset_1'));
        $this->assertFalse(Cache::add('otp_cooldown_password_reset_identifier_abc', 1, 120), 'cooldown still active');
        $this->assertSame('f', Cache::get('catalog-asset-fingerprint'));
        $this->assertFalse(Cache::lock('catalog-pdf-worker', 900)->get(), 'held lock still held');
        $lock->release();
    }

    public function test_entries_expire_by_the_stores_own_rule(): void
    {
        Cache::put('short', 'v', 60);
        Cache::put('long', 'v', 3600);
        $this->travel(2)->minutes();

        $this->artisan('maintenance:prune-cache')->assertSuccessful();

        $this->assertSame(0, DB::table('cache')->where('key', 'like', '%short')->count());
        $this->assertSame('v', Cache::get('long'));
    }

    public function test_an_active_throttle_still_limits_after_a_prune(): void
    {
        $this->travelTo(now()->startOfMinute());
        $this->rows('cache', $this->keys('old-limiter-', 20), now()->getTimestamp() - 3600);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['identifier' => 'nobody@example.com', 'password' => 'wrong-password']);
        }
        $this->artisan('maintenance:prune-cache')->assertSuccessful();

        $this->postJson('/api/v1/auth/login', ['identifier' => 'nobody@example.com', 'password' => 'wrong-password'])->assertStatus(429);
        $this->assertSame(0, DB::table('cache')->where('key', 'like', 'old-limiter-%')->count());
    }

    public function test_pruning_is_bounded_and_continues_on_the_next_run(): void
    {
        config(['mr_ashraf.maintenance.cache_prune' => ['batch' => 10, 'max_batches' => 2, 'deadline_seconds' => 60]]);
        $this->rows('cache', $this->keys('e', 45), now()->getTimestamp() - 10);

        $this->artisan('maintenance:prune-cache')->expectsOutputToContain('"reason":"limit_reached"')->assertSuccessful();
        $this->assertSame(25, DB::table('cache')->count());

        $this->artisan('maintenance:prune-cache')->assertSuccessful();
        $this->artisan('maintenance:prune-cache')->assertSuccessful();
        $this->assertSame(0, DB::table('cache')->count());
    }

    public function test_more_than_one_default_batch_is_pruned(): void
    {
        $this->rows('cache', $this->keys('e', 1234), now()->getTimestamp() - 10);
        $this->rows('cache', $this->keys('live', 3), now()->getTimestamp() + 600);

        $this->artisan('maintenance:prune-cache')->assertSuccessful();

        $this->assertSame(3, DB::table('cache')->count());
    }

    public function test_a_row_refreshed_by_a_concurrent_write_is_kept(): void
    {
        $this->rows('cache', ['refreshed', 'stale'], now()->getTimestamp() - 10);

        $refreshed = false;
        DB::listen(function ($query) use (&$refreshed) {
            // Between the key selection and the delete: another request rewrites the key.
            if (! $refreshed && str_contains(str_replace(['"', '`'], '', $query->sql), 'select key from cache')) { // SQLite "x" / MariaDB `x`
                $refreshed = true;
                DB::table('cache')->where('key', 'refreshed')->update(['expiration' => now()->getTimestamp() + 600]);
            }
        });

        $this->artisan('maintenance:prune-cache')->assertSuccessful();

        $this->assertTrue($refreshed);
        $this->assertSame(['refreshed'], DB::table('cache')->pluck('key')->all());
    }

    public function test_dry_run_counts_and_deletes_nothing_also_in_maintenance_mode(): void
    {
        $this->rows('cache', $this->keys('e', 4), now()->getTimestamp() - 10);
        $this->rows('cache_locks', ['l1'], now()->getTimestamp() - 10);
        $this->down();

        $this->artisan('maintenance:prune-cache --dry-run')
            ->expectsOutputToContain('"cache":{"expired":4},"cache_locks":{"expired":1}')
            ->assertSuccessful();

        $this->assertSame(4, DB::table('cache')->count());
        $this->assertSame(1, DB::table('cache_locks')->count());
    }

    public function test_maintenance_mode_another_run_and_other_stores_skip_without_deleting(): void
    {
        $this->rows('cache', ['e1'], now()->getTimestamp() - 10);

        $lock = Cache::lock(PruneExpiredCache::LOCK, 60);
        $this->assertTrue($lock->get());
        $this->artisan('maintenance:prune-cache')->expectsOutputToContain('lock_unavailable')->assertSuccessful();
        $lock->release();

        config(['cache.default' => 'array']);
        $this->artisan('maintenance:prune-cache')->expectsOutputToContain('not_a_database_store')->assertSuccessful();
        config(['cache.default' => 'database']);

        $this->down();
        $this->artisan('maintenance:prune-cache')->expectsOutputToContain('maintenance_mode')->assertSuccessful();

        $this->assertSame(1, DB::table('cache')->count());
    }

    public function test_a_database_failure_fails_the_command(): void
    {
        Schema::drop('cache_locks');

        $this->artisan('maintenance:prune-cache')->expectsOutputToContain('database_error')->assertFailed();
    }

    // ---------------------------------------------------------------- Sanctum

    public function test_sanctum_prune_keeps_valid_and_recently_expired_tokens(): void
    {
        $user = User::factory()->create();
        $make = function (string $name, array $abilities, $expiresAt) use ($user) {
            $token = $user->createToken($name, $abilities, $expiresAt);

            return [$token->accessToken->id, $token->plainTextToken];
        };

        [$old] = $make('old', ['access'], now()->subHours(25));
        [$recent] = $make('recent', ['access'], now()->subHour());
        [$access, $accessPlain] = $make('admin_access', ['access'], now()->addHours(2));
        [$refresh] = $make('admin_remember', ['refresh'], now()->addDays(14));

        $this->artisan('sanctum:prune-expired --hours=24')->assertSuccessful();

        $this->assertNull(PersonalAccessToken::find($old));
        $this->assertNotNull(PersonalAccessToken::find($recent));
        $this->assertNotNull(PersonalAccessToken::find($access));
        $this->assertNotNull(PersonalAccessToken::find($refresh));
        $this->withToken($accessPlain)->getJson('/api/v1/admin/validation-limits')->assertOk();
    }

    // ---------------------------------------------------------------- Maintenance guards

    public function test_catalog_generation_is_skipped_in_maintenance_mode(): void
    {
        $this->mock(CatalogGenerationService::class, fn (MockInterface $mock) => $mock->shouldNotReceive('processNext'));
        $this->down();

        $this->artisan('catalogs:generate')->expectsOutputToContain('skipped: maintenance mode')->assertSuccessful();
        $this->assertTrue(Cache::lock(CatalogGenerationService::WORKER_LOCK, 10)->get(), 'the worker lock was never taken');
    }

    public function test_catalog_generation_runs_normally_when_up(): void
    {
        $this->mock(CatalogGenerationService::class, fn (MockInterface $mock) => $mock->shouldReceive('processNext')->once()->andReturn(['status' => 'idle']));

        $this->artisan('catalogs:generate')->assertSuccessful();
    }

    public function test_catalog_cleanup_is_skipped_in_maintenance_mode_and_unchanged_when_up(): void
    {
        Storage::fake('catalogs');
        Storage::fake('local');
        $disk = Storage::disk('catalogs');
        $old = 'pdfs/1/'.str_repeat('1', 16).'-'.str_repeat('a', 32).'.pdf';
        $disk->put($old, 'x');
        touch($disk->path($old), time() - 7200);

        $this->down();
        $this->artisan('catalogs:clean')->expectsOutputToContain('skipped: maintenance mode')->assertSuccessful();
        $disk->assertExists($old);

        $this->app->maintenanceMode()->deactivate();
        $this->artisan('catalogs:clean')->assertSuccessful();
        $disk->assertMissing($old);
    }

    public function test_a_manual_orphan_cleanup_is_refused_in_maintenance_mode_but_dry_run_works(): void
    {
        $this->fakeOrphanCleanupDisks();
        config(['mr_ashraf.orphan_cleanup.enabled' => true]);
        Category::factory()->create(['image' => 'categories/r.jpg']);
        $this->materializeReferencedFiles();
        Storage::disk('public')->put('categories/orphan.jpg', 'x');
        $this->travel(25)->hours();
        $this->down();

        $cleaner = app(OrphanImageCleaner::class);
        $this->assertSame('dry_run', $cleaner->run(dryRun: true)['status']);
        $this->assertSame(['stopped', 'maintenance_mode'], array_values(array_intersect_key($cleaner->run(approval: 'x'), array_flip(['status', 'reason']))));
        Storage::disk('public')->assertExists('categories/orphan.jpg');
    }

    // ---------------------------------------------------------------- Schedule

    public function test_maintenance_schedule_and_existing_entries(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy(fn ($event) => trim(preg_replace('/^.*artisan["\']?\s+/', '', (string) $event->command)));

        $expected = [
            'notifications:sync' => ['* * * * *', null, 5],
            'notifications:push' => ['* * * * *', null, 10],
            'files:clean-orphans' => ['30 2 * * *', 'UTC', 15],
            'maintenance:prune-cache' => ['15 3 * * *', 'UTC', 30],
            'sanctum:prune-expired --hours=24' => ['25 3 * * *', 'UTC', 30],
            'auth:prune-sessions' => ['35 3 * * *', 'UTC', 30],
        ];
        $this->assertSame(array_keys($expected), $events->keys()->all());

        foreach ($expected as $command => [$expression, $timezone, $expires]) {
            $event = $events[$command];
            $this->assertSame($expression, $event->expression, $command);
            $this->assertTrue($event->withoutOverlapping, $command);
            $this->assertSame($expires, $event->expiresAt, $command);
            if ($timezone !== null) {
                $this->assertSame($timezone, $event->timezone, $command);
            }
        }
    }

    public function test_tests_never_write_the_real_maintenance_file(): void
    {
        $this->down();

        $this->assertFileDoesNotExist(storage_path('framework/down'));
    }
}
