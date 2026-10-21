<?php

namespace Tests\Feature;

use App\Models\About;
use App\Models\Category;
use App\Models\Hero;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Services\OrphanImageCleaner;
use App\Support\Storage\OrphanQuarantine;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RunsOrphanCleanup;
use Tests\TestCase;

/**
 * files:clean-orphans scan, safety checks, approval and quarantine moves (faked disks only).
 * Quarantine purge / restore / manifest integrity: OrphanQuarantineTest.
 */
class OrphanImageCleanerTest extends TestCase
{
    use RefreshDatabase;
    use RunsOrphanCleanup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeOrphanCleanupDisks();
        config(['mr_ashraf.orphan_cleanup.enabled' => true]);
    }

    protected function tearDown(): void
    {
        $this->removeDirectoryLinks();

        parent::tearDown();
    }

    private function cleaner(): OrphanImageCleaner
    {
        return app(OrphanImageCleaner::class);
    }

    /** @param  list<string>  $paths */
    private function putFiles(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk('public')->put($path, 'x');
        }
    }

    /** $count referenced category images (file + row), optionally plus rows whose file is missing. */
    private function references(int $count, int $missing = 0, string $prefix = 'r'): void
    {
        $rows = [];
        for ($i = 0; $i < $count + $missing; $i++) {
            $path = "categories/{$prefix}{$i}.jpg";
            $rows[] = ['name' => "c{$i}", 'image' => $path, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()];
            if ($i < $count) {
                Storage::disk('public')->put($path, 'x');
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('categories')->insert($chunk);
        }
    }

    /** @return list<string> */
    private function orphans(int $count, string $directory = 'product_images'): array
    {
        $paths = array_map(fn (int $i) => "{$directory}/o{$i}.jpg", $count > 0 ? range(0, $count - 1) : []);
        $this->putFiles($paths);

        return $paths;
    }

    /** The first approved run (no candidates yet), so later runs are ordinary scheduled-style runs. */
    private function initialize(): void
    {
        $preview = $this->cleaner()->run(dryRun: true);
        $this->assertSame('ok', $this->cleaner()->run(approval: $preview['fingerprint'])['status']);
    }

    /** @return list<string> */
    private function quarantined(): array
    {
        $root = Storage::disk('local')->path(OrphanQuarantine::DIRECTORY);
        $files = [];
        foreach (Storage::disk('local')->allFiles(OrphanQuarantine::DIRECTORY) as $file) {
            if (preg_match('#^orphan-quarantine/[^/]+/(.+)$#', str_replace('\\', '/', $file), $m) && $m[1] !== 'manifest.json') {
                $files[] = $m[1];
            }
        }
        sort($files);

        return $files;
    }

    // ---------------------------------------------------------------- Enablement, dry-run, approval

    public function test_disabled_blocks_real_runs_but_allows_a_dry_run_that_writes_nothing(): void
    {
        config(['mr_ashraf.orphan_cleanup.enabled' => false]);
        $this->references(5);
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();

        $this->assertSame('disabled', $this->cleaner()->run()['status']);
        $this->artisan('files:clean-orphans')->assertFailed();

        $before = [Storage::disk('public')->allFiles(), Storage::disk('local')->allFiles()];
        $preview = $this->cleaner()->run(dryRun: true);
        $this->artisan('files:clean-orphans --dry-run')->expectsOutputToContain('Fingerprint: ')->assertSuccessful();

        $this->assertSame('dry_run', $preview['status']);
        $this->assertSame($orphans, $preview['selection']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $preview['fingerprint']);
        $this->assertSame($before, [Storage::disk('public')->allFiles(), Storage::disk('local')->allFiles()]);
        $this->assertFalse(Storage::disk('public')->exists(OrphanQuarantine::OWNER_MARKER));
        $this->assertFalse(Storage::disk('local')->exists(OrphanQuarantine::DIRECTORY));
    }

    public function test_dry_run_takes_no_lock_and_a_real_run_requires_it(): void
    {
        $this->references(5);
        $lock = Cache::lock(OrphanImageCleaner::LOCK, 60);
        $this->assertTrue($lock->get());

        $this->assertSame('dry_run', $this->cleaner()->run(dryRun: true)['status']);
        $this->assertSame('lock_unavailable', $this->cleaner()->run()['reason']);

        $lock->release();
    }

    public function test_first_destructive_run_requires_the_exact_selection_approval(): void
    {
        $this->references(9);
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();

        $waiting = $this->cleaner()->run();
        $this->assertSame('awaiting_first_approval', $waiting['status']);
        Storage::disk('public')->assertExists($orphans);

        $preview = $this->cleaner()->run(dryRun: true);
        $this->assertSame('approval_mismatch', $this->cleaner()->run(approval: str_repeat('0', 64))['reason']);
        Storage::disk('public')->assertExists($orphans);

        $approved = $this->cleaner()->run(approval: $preview['fingerprint']);
        $this->assertSame('ok', $approved['status']);
        $this->assertTrue($approved['approved']);
        $this->assertSame($orphans, $approved['quarantine']['moved']);
        Storage::disk('public')->assertMissing($orphans);
        $this->assertSame($orphans, $this->quarantined());

        $this->assertSame('ok', app(OrphanQuarantine::class)->state()['status']);
        $this->assertSame(['status' => 'ok', 'owner' => $approved['owner']['hash']], app(OrphanQuarantine::class)->ownerMarker(OrphanQuarantine::normalize(realpath(Storage::disk('public')->path('')))));
    }

    public function test_a_stale_fingerprint_is_rejected(): void
    {
        $this->references(10);
        $orphans = $this->orphans(2);
        $this->travel(25)->hours();

        $preview = $this->cleaner()->run(dryRun: true);
        Storage::disk('public')->delete($orphans[0]);

        $this->assertSame('approval_mismatch', $this->cleaner()->run(approval: $preview['fingerprint'])['reason']);
        Storage::disk('public')->assertExists($orphans[1]);
    }

    public function test_an_approval_bypasses_only_the_candidate_check_and_only_once(): void
    {
        $this->references(8);
        $this->initialize();
        $orphans = $this->orphans(4);   // S = 12, allowance 2
        $this->travel(25)->hours();

        $blocked = $this->cleaner()->run();
        $this->assertSame(['blocked', 'candidate_ratio_exceeded'], [$blocked['status'], $blocked['reason']]);
        Storage::disk('public')->assertExists($orphans);

        $preview = $this->cleaner()->run(dryRun: true);
        $this->assertSame('ok', $this->cleaner()->run(approval: $preview['fingerprint'])['status']);
        Storage::disk('public')->assertMissing($orphans);

        // Not a permanent bypass: the next anomaly blocks again.
        $more = $this->orphans(4, 'about');
        $this->travel(25)->hours();
        $this->assertSame('candidate_ratio_exceeded', $this->cleaner()->run()['reason']);
        Storage::disk('public')->assertExists($more);
    }

    public function test_an_approval_never_bypasses_the_missing_check_or_a_hard_stop(): void
    {
        $this->references(5);
        $this->initialize();
        $this->references(0, 2, 'm');   // R = 7, missing 2 > allowance 1
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();

        $preview = $this->cleaner()->run(dryRun: true);
        $this->assertSame('missing_ratio_exceeded', $preview['reason']);
        $this->assertSame('missing_ratio_exceeded', $this->cleaner()->run(approval: $preview['fingerprint'])['reason']);
        Storage::disk('public')->assertExists($orphans);

        DB::table('categories')->where('image', 'like', 'categories/m%')->delete();
        Category::factory()->create(['image' => '/categories/x.jpg']);
        $preview = $this->cleaner()->run(dryRun: true);
        $this->assertSame('non_canonical_references', $this->cleaner()->run(approval: $preview['fingerprint'] ?? 'none')['reason']);
        Storage::disk('public')->assertExists($orphans);
    }

    // ---------------------------------------------------------------- Thresholds

    /**
     * Size x (at the allowance | one over). Allowance = max(1, floor(ratio x n)):
     * candidates (20 %) 5:1 10:2 20:4 49:9 50:10 1000:200; missing (10 %) 5:1 10:1 20:2 49:4 50:5 1000:100.
     *
     * @return array<string, array{int, int}>
     */
    public static function sizes(): array
    {
        $cases = [];
        foreach ([5, 10, 20, 49, 50, 1000] as $size) {
            $cases["{$size} at the allowance"] = [$size, 0];
            $cases["{$size} one over"] = [$size, 1];
        }

        return $cases;
    }

    #[DataProvider('sizes')]
    public function test_candidate_check_at_every_size(int $scanned, int $over): void
    {
        $allowance = max(1, (int) floor(0.20 * $scanned));
        $this->assertSame($allowance, OrphanImageCleaner::allowance(0.20, $scanned));

        $this->references($scanned - $allowance - $over);
        $this->initialize();
        $orphans = $this->orphans($allowance + $over);
        $this->travel(25)->hours();

        $report = $this->cleaner()->run();
        $this->assertSame($scanned, $report['scan']['scanned']);

        if ($over === 0) {
            $this->assertSame('ok', $report['status']);
            $this->assertCount(min($allowance, 200), $report['quarantine']['moved']);
            Storage::disk('public')->assertMissing($orphans);
        } else {
            $this->assertSame(['blocked', 'candidate_ratio_exceeded'], [$report['status'], $report['reason']]);
            Storage::disk('public')->assertExists($orphans);
        }
    }

    #[DataProvider('sizes')]
    public function test_missing_check_at_every_size(int $references, int $over): void
    {
        $allowance = max(1, (int) floor(0.10 * $references));
        $this->assertSame($allowance, OrphanImageCleaner::allowance(0.10, $references));

        $this->references($references - $allowance - $over);
        $this->initialize();
        $this->references(0, $allowance + $over, 'm');

        $report = $this->cleaner()->run();
        $this->assertSame([$references, $allowance + $over], [$report['references']['total'], $report['references']['missing']]);
        $this->assertSame(
            $over === 0 ? ['ok', null] : ['stopped', 'missing_ratio_exceeded'],
            [$report['status'], $report['reason']],
        );
    }

    public function test_size_one_hits_the_hard_stops(): void
    {
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();
        $this->assertSame('no_references', $this->cleaner()->run(dryRun: true)['reason']);
        $this->assertSame('no_references', $this->cleaner()->run()['reason']);

        Category::factory()->create(['image' => 'categories/gone.jpg']);
        $this->assertSame('all_references_missing', $this->cleaner()->run()['reason']);
        Storage::disk('public')->assertExists($orphans);
    }

    public function test_at_most_the_configured_number_of_oldest_files_move_per_run(): void
    {
        config(['mr_ashraf.orphan_cleanup.max_quarantine_per_run' => 2]);
        $this->references(17);
        $this->initialize();
        $this->putFiles(['product_images/a.jpg']);
        $this->travel(1)->hours();
        $this->putFiles(['product_images/b.jpg', 'product_images/c.jpg']);
        $this->travel(25)->hours();

        $report = $this->cleaner()->run();
        $this->assertSame('ok', $report['status']);
        $this->assertCount(2, $report['quarantine']['moved']);
        $this->assertContains('product_images/a.jpg', $report['quarantine']['moved']);

        $this->assertCount(1, $this->cleaner()->run()['quarantine']['moved']);
    }

    // ---------------------------------------------------------------- What is kept

    public function test_age_uses_the_later_file_time_and_a_24_hour_minimum(): void
    {
        config(['mr_ashraf.orphan_cleanup.grace_hours' => 1]);
        $this->references(9);
        $this->initialize();
        $this->putFiles(['product_images/young.jpg', 'product_images/future.jpg']);
        touch(Storage::disk('public')->path('product_images/future.jpg'), now()->addDays(5)->getTimestamp());

        $this->travel(23)->hours();
        $this->assertSame([], $this->cleaner()->run()['quarantine']['moved'] ?? []);

        $this->travel(2)->hours();
        $report = $this->cleaner()->run();
        $this->assertSame(['product_images/young.jpg'], $report['quarantine']['moved']);
        Storage::disk('public')->assertExists('product_images/future.jpg');
    }

    public function test_every_reference_column_protects_its_file_including_soft_deleted_and_legacy_rows(): void
    {
        $category = Category::factory()->create(['image' => 'categories/c.jpg', 'catalog_cover' => 'categories/catalog_covers/c.jpg']);
        $trashedCategory = Category::factory()->create(['image' => 'categories/t.jpg', 'catalog_cover' => 'categories/catalog_covers/t.jpg']);
        $trashedCategory->delete();
        $supplier = Supplier::factory()->create(['logo' => 'suppliers/logos/s.jpg', 'cover' => 'suppliers/covers/s.jpg', 'catalog_cover' => 'suppliers/catalog_covers/s.jpg']);
        Supplier::factory()->create(['logo' => 'suppliers/logos/t.jpg', 'cover' => 'suppliers/covers/t.jpg', 'catalog_cover' => 'suppliers/catalog_covers/t.jpg'])->delete();
        $trashedProduct = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $category->id]);
        ProductImage::create(['product_id' => $trashedProduct->id, 'path' => 'product_images/p.jpg', 'is_primary' => true]);
        ProductImage::create(['product_id' => $trashedProduct->id, 'path' => 'products/7/legacy.jpg', 'is_primary' => false]);
        $trashedProduct->delete();
        About::create(['image' => 'about/a.jpg']);
        Hero::query()->whereKey(1)->update(['image' => 'heroes/h.jpg']);

        $this->materializeReferencedFiles();
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();
        $preview = $this->cleaner()->run(dryRun: true);
        $report = $this->cleaner()->run(approval: $preview['fingerprint']);

        $this->assertSame('ok', $report['status']);
        $this->assertSame($orphans, $report['quarantine']['moved']);
        $this->assertSame(0, $report['references']['missing']);
        Storage::disk('public')->assertExists([
            'categories/c.jpg', 'categories/catalog_covers/c.jpg', 'categories/t.jpg', 'categories/catalog_covers/t.jpg',
            'suppliers/logos/s.jpg', 'suppliers/covers/s.jpg', 'suppliers/catalog_covers/s.jpg',
            'suppliers/logos/t.jpg', 'suppliers/covers/t.jpg', 'suppliers/catalog_covers/t.jpg',
            'product_images/p.jpg', 'products/7/legacy.jpg', 'about/a.jpg', 'heroes/h.jpg',
        ]);
    }

    public function test_duplicate_references_count_once(): void
    {
        $this->references(10);
        Category::factory()->count(2)->create(['image' => 'categories/shared-missing.jpg']);

        $report = $this->cleaner()->run(dryRun: true);
        $this->assertSame(11, $report['references']['total']);
        $this->assertSame(1, $report['references']['missing']);
        $this->assertTrue($report['checks']['missing']['passed']);
    }

    public function test_non_canonical_references_stop_the_run_are_reported_and_never_changed(): void
    {
        $this->references(5);
        $orphans = $this->orphans(1);
        foreach (['/categories/a.jpg', 'storage/categories/b.jpg', 'https://example.com/c.jpg', 'categories/../x.jpg', ''] as $value) {
            Category::factory()->create(['image' => $value]);
        }
        $this->travel(25)->hours();

        $report = $this->cleaner()->run(dryRun: true);
        $this->assertSame('non_canonical_references', $report['reason']);
        $this->assertSame(5, $report['non_canonical_references']['count']);
        $this->assertSame(['column' => 'categories.image', 'value' => '/categories/a.jpg'], $report['non_canonical_references']['samples'][0]);
        $this->assertSame('non_canonical_references', $this->cleaner()->run()['reason']);

        Storage::disk('public')->assertExists($orphans);
        $this->assertSame(1, Category::where('image', '/categories/a.jpg')->count());
    }

    public function test_a_reference_added_after_the_scan_keeps_the_file(): void
    {
        $this->references(9);
        $this->initialize();
        $this->orphans(1);
        $this->travel(25)->hours();

        $inserted = false;
        DB::listen(function ($query) use (&$inserted) {
            // Right after the last reference column was read (before the scan and the recheck).
            $sql = str_replace(['"', '`'], '', $query->sql); // SQLite "x" / MariaDB `x`
            if (! $inserted && str_contains($sql, 'from heroes') && str_contains($sql, 'distinct')) {
                $inserted = true;
                DB::table('product_images')->insert(['product_id' => Product::factory()->create()->id, 'path' => 'product_images/o0.jpg', 'is_primary' => false, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $report = $this->cleaner()->run();
        $this->assertTrue($inserted);
        $this->assertSame(1, $report['quarantine']['kept_referenced']);
        Storage::disk('public')->assertExists('product_images/o0.jpg');
    }

    public function test_a_file_changed_after_the_scan_is_skipped(): void
    {
        $this->references(9);
        $this->initialize();
        $this->orphans(1);
        $this->travel(25)->hours();

        DB::listen(function ($query) {
            if (str_contains($query->sql, 'union')) {
                Storage::disk('public')->put('product_images/o0.jpg', 'changed content');
            }
        });

        $report = $this->cleaner()->run();
        $this->assertSame(1, $report['quarantine']['skipped_changed']);
        Storage::disk('public')->assertExists('product_images/o0.jpg');
        $this->assertSame([], $this->quarantined());
    }

    public function test_dotfiles_unsafe_names_and_symlinks_are_never_touched(): void
    {
        $this->references(20);
        $this->initialize();
        $this->putFiles(['product_images/.hidden.jpg', 'product_images/bad name.jpg', 'product_images/x$.jpg']);
        // A directory link (symlink, or a junction on Windows) to the referenced category images.
        $link = Storage::disk('public')->path('product_images/linked');
        if (! $this->makeDirectoryLink(Storage::disk('public')->path('categories'), $link)) {
            $this->markTestSkipped('Neither a symlink nor a junction can be created on this system.');
        }
        $this->travel(25)->hours();

        $report = $this->cleaner()->run();
        $this->assertSame('ok', $report['status']);
        $this->assertSame([], $report['quarantine']['moved'] ?? []);
        // The link is never followed: only the 20 real category files are scanned.
        $this->assertSame(20, $report['scan']['scanned']);
        $this->assertSame(4, $report['scan']['ignored']);
        Storage::disk('public')->assertExists(['product_images/.hidden.jpg', 'product_images/bad name.jpg', 'product_images/x$.jpg', 'categories/r0.jpg']);
        $this->assertCount(20, Storage::disk('public')->files('categories'));
        // Still a link (PHP reports a Windows junction only through file_exists).
        $this->assertTrue(file_exists($link));
        $this->assertNotSame(OrphanQuarantine::normalize($link), OrphanQuarantine::normalize((string) realpath($link)));
    }

    public function test_a_linked_image_directory_is_a_hard_stop(): void
    {
        $this->references(9);
        $this->initialize();
        Storage::disk('local')->put('elsewhere/o.jpg', 'outside the public root');
        if (! $this->makeDirectoryLink(Storage::disk('local')->path('elsewhere'), Storage::disk('public')->path('about'))) {
            $this->markTestSkipped('Neither a symlink nor a junction can be created on this system.');
        }
        $this->travel(25)->hours();

        $this->assertSame('directory_outside_root', $this->cleaner()->run()['reason']);
        Storage::disk('local')->assertExists('elsewhere/o.jpg');
    }

    public function test_catalog_storage_is_never_touched(): void
    {
        Storage::fake('catalogs');
        Storage::disk('catalogs')->put('pdfs/1/old.pdf', 'pdf');
        Storage::disk('local')->put('catalog-cache/images/ab/key.jpg', 'derivative');
        $this->references(9);
        $this->initialize();
        $this->orphans(1);
        $this->travel(30)->days();

        $this->assertSame('ok', $this->cleaner()->run()['status']);
        Storage::disk('catalogs')->assertExists('pdfs/1/old.pdf');
        Storage::disk('local')->assertExists('catalog-cache/images/ab/key.jpg');
    }

    // ---------------------------------------------------------------- Hard stops and limits

    public function test_database_failure_is_a_hard_stop(): void
    {
        $this->references(9);
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();
        Schema::drop('abouts');

        $this->assertSame('database_unavailable', $this->cleaner()->run()['reason']);
        Storage::disk('public')->assertExists($orphans);
    }

    public function test_invalid_quarantine_root_and_state_are_hard_stops(): void
    {
        $this->references(9);
        Storage::disk('local')->put(OrphanQuarantine::DIRECTORY, 'not a directory');
        $this->assertSame('quarantine_root_invalid', $this->cleaner()->run()['reason']);

        Storage::disk('local')->delete(OrphanQuarantine::DIRECTORY);
        Storage::disk('local')->put(OrphanQuarantine::DIRECTORY.'/'.OrphanQuarantine::STATE, '{broken');
        $this->assertSame('state_invalid', $this->cleaner()->run()['reason']);
    }

    public function test_owner_mismatch_is_a_hard_stop_and_never_overwritten(): void
    {
        $this->references(9);
        $foreign = str_repeat('a', 64);
        Storage::disk('public')->put(OrphanQuarantine::OWNER_MARKER, $foreign);

        // Before the first run: a marker of another environment.
        $preview = $this->cleaner()->run(dryRun: true);
        $this->assertSame('owner_mismatch', $preview['reason']);
        $this->assertSame('owner_mismatch', $this->cleaner()->run(approval: str_repeat('0', 64))['reason']);
        $this->assertSame($foreign, Storage::disk('public')->get(OrphanQuarantine::OWNER_MARKER));

        // After initialization: a changed environment (APP_URL) or a removed marker.
        Storage::disk('public')->delete(OrphanQuarantine::OWNER_MARKER);
        $this->initialize();
        config(['app.url' => 'https://other.example']);
        $this->assertSame('owner_mismatch', $this->cleaner()->run()['reason']);
        config(['app.url' => 'http://localhost']);
        Storage::disk('public')->delete(OrphanQuarantine::OWNER_MARKER);
        $this->assertSame('owner_mismatch', $this->cleaner()->run()['reason']);
    }

    public function test_scan_limit_and_low_disk_space(): void
    {
        $this->references(9);
        $this->initialize();
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();

        config(['mr_ashraf.orphan_cleanup.max_scan_files' => 5]);
        $this->assertSame('scan_limit_exceeded', $this->cleaner()->run()['reason']);

        config(['mr_ashraf.orphan_cleanup.max_scan_files' => 50000, 'mr_ashraf.orphan_cleanup.min_free_bytes' => PHP_INT_MAX]);
        $report = $this->cleaner()->run();
        $this->assertSame(['blocked', 'low_disk_space'], [$report['status'], $report['reason']]);
        Storage::disk('public')->assertExists($orphans);
    }

    public function test_a_disabled_disk_free_space_means_unknown_free_space_not_a_crash(): void
    {
        config(['mr_ashraf.orphan_cleanup.min_free_bytes' => PHP_INT_MAX]);   // would block if it were measured
        $this->references(9);
        $this->initialize();
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();

        $cleaner = new class(app(OrphanQuarantine::class)) extends OrphanImageCleaner
        {
            /** @var list<string> */
            public array $asked = [];

            protected function functionAvailable(string $function): bool
            {
                $this->asked[] = $function;

                return $function !== 'disk_free_space';   // disabled by the host
            }
        };

        $report = $cleaner->run();

        $this->assertContains('disk_free_space', $cleaner->asked);
        $this->assertSame('ok', $report['status']);
        $this->assertSame($orphans, $report['quarantine']['moved']);
        // Every other protection still applied: manifest written, recheck done, file contained.
        $this->assertSame($orphans, $this->quarantined());
    }

    public function test_no_move_starts_after_the_deadline(): void
    {
        config(['mr_ashraf.orphan_cleanup.deadline_seconds' => 1]);
        $this->references(9);
        $this->initialize();
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();

        DB::listen(function ($query) {
            if (str_contains($query->sql, 'union')) {
                usleep(1_100_000);
            }
        });

        $report = $this->cleaner()->run();
        $this->assertContains('deadline_reached', $report['errors']);
        Storage::disk('public')->assertExists($orphans);
        $this->assertSame([], $this->quarantined());
    }

    public function test_the_deadline_is_enforced_during_the_scan(): void
    {
        $this->references(9);
        $this->initialize();
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();

        // Deadline passes after the first scanned file (calls: before the scan, file 1, file 2 ...).
        $cleaner = new class(app(OrphanQuarantine::class)) extends OrphanImageCleaner
        {
            public int $calls = 0;

            protected function deadlineReached(): bool
            {
                return ++$this->calls > 2;
            }
        };

        $report = $cleaner->run();
        $this->assertSame(['stopped', 'deadline_reached'], [$report['status'], $report['reason']]);
        $this->assertSame(1, $report['scan']['scanned']);
        Storage::disk('public')->assertExists($orphans);
        $this->assertSame([], $this->quarantined());
    }

    public function test_the_deadline_before_the_scan_stops_without_changes(): void
    {
        config(['mr_ashraf.orphan_cleanup.deadline_seconds' => 1]);
        $this->references(9);
        $this->initialize();
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();

        $slowed = false;
        DB::listen(function ($query) use (&$slowed) {
            $sql = str_replace(['"', '`'], '', $query->sql); // SQLite "x" / MariaDB `x`
            if (str_contains($sql, 'from heroes') && str_contains($sql, 'distinct')) {
                $slowed = true;
                usleep(1_100_000);
            }
        });

        $this->assertSame('deadline_reached', $this->cleaner()->run()['reason']);
        $this->assertTrue($slowed);
        Storage::disk('public')->assertExists($orphans);
    }

    public function test_a_failed_first_approved_run_does_not_initialize(): void
    {
        $this->references(9);
        $orphans = $this->orphans(1);
        $this->travel(25)->hours();
        $quarantine = app(OrphanQuarantine::class);

        // Blocked (no room for the manifest): approved, but nothing recorded.
        config(['mr_ashraf.orphan_cleanup.min_free_bytes' => PHP_INT_MAX]);
        $preview = $this->cleaner()->run(dryRun: true);
        $report = $this->cleaner()->run(approval: $preview['fingerprint']);
        $this->assertSame(['blocked', 'low_disk_space', 'not_recorded'], [$report['status'], $report['reason'], $report['initialization']]);
        $this->assertSame('missing', $quarantine->state()['status']);
        $this->assertFalse(Storage::disk('public')->exists(OrphanQuarantine::OWNER_MARKER));
        Storage::disk('public')->assertExists($orphans);

        // Incomplete (deadline during the moves): not recorded either.
        config(['mr_ashraf.orphan_cleanup.min_free_bytes' => 0, 'mr_ashraf.orphan_cleanup.deadline_seconds' => 1]);
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'union')) {
                usleep(1_100_000);
            }
        });
        $preview = $this->cleaner()->run(dryRun: true);
        $report = $this->cleaner()->run(approval: $preview['fingerprint']);
        $this->assertSame(['incomplete', 'not_recorded'], [$report['status'], $report['initialization']]);
        $this->assertSame('missing', $quarantine->state()['status']);
        $this->assertSame('awaiting_first_approval', $this->cleaner()->run()['status']);
    }

    // ---------------------------------------------------------------- Owner marker

    public function test_the_owner_marker_is_a_keyed_hash_in_the_public_root(): void
    {
        $this->references(9);
        $this->initialize();

        $publicRoot = OrphanQuarantine::normalize(realpath(Storage::disk('public')->path('')));
        $marker = trim(Storage::disk('public')->get(OrphanQuarantine::OWNER_MARKER));
        $tuple = json_encode(['database' => DB::connection()->getDatabaseName(), 'url' => config('app.url'), 'public_root' => $publicRoot], JSON_UNESCAPED_SLASHES);

        $this->assertFileExists($publicRoot.'/'.OrphanQuarantine::OWNER_MARKER);
        $this->assertSame(hash_hmac('sha256', $tuple, config('app.key')), $marker);
        $this->assertNotSame(hash('sha256', $tuple), $marker, 'not computable without APP_KEY');
        $this->assertSame($marker, app(OrphanQuarantine::class)->state()['owner']);
        $this->assertSame('ok', $this->cleaner()->run()['status']);
    }

    public function test_owner_marker_tampering_and_key_changes_stop_the_run(): void
    {
        $this->references(9);
        $this->initialize();
        $disk = Storage::disk('public');
        $original = $disk->get(OrphanQuarantine::OWNER_MARKER);

        $disk->put(OrphanQuarantine::OWNER_MARKER, 'not a hash');
        $this->assertSame('owner_marker_invalid', $this->cleaner()->run()['reason']);

        $disk->put(OrphanQuarantine::OWNER_MARKER, str_repeat('b', 64));
        $this->assertSame('owner_mismatch', $this->cleaner()->run()['reason']);

        $disk->put(OrphanQuarantine::OWNER_MARKER, $original);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        $this->assertSame('owner_mismatch', $this->cleaner()->run()['reason']);

        config(['app.key' => '']);
        $this->assertSame('app_key_missing', $this->cleaner()->run()['reason']);
    }

    public function test_a_linked_owner_marker_is_invalid(): void
    {
        $this->references(9);
        Storage::disk('local')->makeDirectory('elsewhere');
        if (! $this->makeDirectoryLink(Storage::disk('local')->path('elsewhere'), Storage::disk('public')->path(OrphanQuarantine::OWNER_MARKER))) {
            $this->markTestSkipped('Neither a symlink nor a junction can be created on this system.');
        }

        $this->assertSame('owner_marker_invalid', $this->cleaner()->run(dryRun: true)['reason']);
    }

    // ---------------------------------------------------------------- Schedule and log

    public function test_schedule_runs_daily_at_0230_utc_without_overlap_and_only_when_enabled(): void
    {
        $events = collect(app(Schedule::class)->events())->values();
        $index = $events->search(fn ($event) => str_contains((string) $event->command, 'files:clean-orphans'));
        $event = $events[$index];

        $this->assertSame('30 2 * * *', $event->expression);
        $this->assertSame('UTC', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(15, $event->expiresAt);
        $this->assertGreaterThan($events->search(fn ($e) => str_contains((string) $e->command, 'notifications:push')), $index);

        $this->assertTrue($event->filtersPass($this->app));
        config(['mr_ashraf.orphan_cleanup.enabled' => false]);
        $this->assertFalse($event->filtersPass($this->app));
    }

    public function test_every_run_logs_one_summary(): void
    {
        Log::spy();
        $this->references(5);

        $this->cleaner()->run(dryRun: true);

        Log::shouldHaveReceived('info')->with('storage.orphan_cleanup', Mockery::on(fn (array $context) => $context['status'] === 'dry_run' && isset($context['scan'], $context['checks'])))->once();
    }
}
