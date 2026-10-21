<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\OrphanImageCleaner;
use App\Support\Storage\OrphanQuarantine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\RunsOrphanCleanup;
use Tests\TestCase;

/**
 * Quarantine batches: manifests, reconciliation, purge (never of a referenced file) and restore.
 */
class OrphanQuarantineTest extends TestCase
{
    use RefreshDatabase;
    use RunsOrphanCleanup;

    private const ORPHANS = ['product_images/a.jpg', 'product_images/b.jpg'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeOrphanCleanupDisks();
        config(['mr_ashraf.orphan_cleanup.enabled' => true]);

        // 18 referenced images, initialized, then two orphans quarantined into one batch.
        foreach (range(1, 18) as $i) {
            Category::factory()->create(['image' => "categories/r{$i}.jpg"]);
        }
        $this->materializeReferencedFiles();
        $preview = $this->cleaner()->run(dryRun: true);
        $this->assertSame('ok', $this->cleaner()->run(approval: $preview['fingerprint'])['status']);

        foreach (self::ORPHANS as $path) {
            Storage::disk('public')->put($path, 'orphan '.$path);
        }
        $this->travel(25)->hours();
        $this->assertSame(self::ORPHANS, $this->cleaner()->run()['quarantine']['moved']);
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

    private function quarantine(): OrphanQuarantine
    {
        return app(OrphanQuarantine::class);
    }

    private function batch(): string
    {
        $batches = $this->quarantine()->batches();
        $this->assertCount(1, $batches);

        return $batches[0];
    }

    private function quarantinedPath(string $path): string
    {
        return $this->quarantine()->batchPath($this->batch()).'/'.$path;
    }

    // ---------------------------------------------------------------- Layout

    public function test_moved_files_keep_their_paths_with_a_complete_manifest(): void
    {
        $manifest = $this->quarantine()->readManifest($this->batch());

        $this->assertSame('complete', $manifest['status']);
        $this->assertSame(self::ORPHANS, array_column($manifest['entries'], 'path'));
        foreach (self::ORPHANS as $path) {
            $this->assertFileExists($this->quarantinedPath($path));
            Storage::disk('public')->assertMissing($path);
        }
        $this->assertNotNull(OrphanQuarantine::batchCreatedAt($this->batch()));
    }

    // ---------------------------------------------------------------- Purge

    public function test_batches_are_purged_after_seven_days_not_before(): void
    {
        $this->travel(6)->days();
        $this->assertSame(0, $this->cleaner()->run()['purge']['deleted']);
        $this->assertFileExists($this->quarantinedPath(self::ORPHANS[0]));

        $this->travel(1)->days();
        $report = $this->cleaner()->run();
        $this->assertSame(2, $report['purge']['deleted']);
        $this->assertSame(1, $report['purge']['batches_removed']);
        $this->assertSame([], $this->quarantine()->batches());
    }

    public function test_a_quarantined_file_referenced_again_is_never_purged(): void
    {
        // Referenced again by a soft-deleted Category and by a legacy-style product image row.
        Category::factory()->create(['image' => self::ORPHANS[0]])->delete();
        ProductImage::create(['product_id' => Product::factory()->create()->id, 'path' => self::ORPHANS[1], 'is_primary' => true]);
        $this->materializeReferencedFiles();   // the factory product's own supplier images
        foreach (self::ORPHANS as $path) {
            Storage::disk('public')->delete($path);   // still only in quarantine
        }

        $this->travel(8)->days();
        $report = $this->cleaner()->run();

        $this->assertSame(0, $report['purge']['deleted']);
        $this->assertCount(2, $report['purge']['retained_referenced']);
        foreach (self::ORPHANS as $path) {
            $this->assertFileExists($this->quarantinedPath($path));
        }
        $this->assertSame(self::ORPHANS, array_column($this->quarantine()->readManifest($this->batch())['entries'], 'path'));
    }

    public function test_a_candidate_anomaly_does_not_block_purge(): void
    {
        $this->travel(8)->days();
        foreach (range(1, 10) as $i) {
            Storage::disk('public')->put("about/new{$i}.jpg", 'x');
        }
        $this->travel(25)->hours();

        $report = $this->cleaner()->run();
        $this->assertSame(['blocked', 'candidate_ratio_exceeded'], [$report['status'], $report['reason']]);
        $this->assertSame(2, $report['purge']['deleted']);
        Storage::disk('public')->assertExists('about/new1.jpg');
    }

    public function test_a_missing_reference_anomaly_blocks_purge(): void
    {
        Category::factory()->count(3)->create(['image' => fn () => 'categories/gone'.uniqid().'.jpg']);
        $this->travel(8)->days();

        $report = $this->cleaner()->run();
        $this->assertSame(['stopped', 'missing_ratio_exceeded'], [$report['status'], $report['reason']]);
        $this->assertFileExists($this->quarantinedPath(self::ORPHANS[0]));
    }

    public function test_invalid_or_unexpected_batches_are_kept_and_reported(): void
    {
        $batch = $this->batch();
        $this->travel(8)->days();

        foreach ([
            'corrupt' => fn () => file_put_contents($this->quarantine()->batchPath($batch).'/manifest.json', '{"version":1,'),
            'missing' => fn () => unlink($this->quarantine()->batchPath($batch).'/manifest.json'),
            'unlisted' => fn () => file_put_contents($this->quarantine()->batchPath($batch).'/product_images/extra.jpg', 'x'),
            'foreign path' => fn () => file_put_contents($this->quarantine()->batchPath($batch).'/manifest.json', json_encode([
                'version' => 1, 'run_id' => 'x', 'created_at' => 'x', 'status' => 'complete',
                'entries' => [['path' => '../outside.jpg', 'size' => 1, 'inode' => 1, 'mtime' => 1, 'ctime' => 1]],
            ])),
        ] as $case => $break) {
            $original = file_get_contents($this->quarantine()->batchPath($batch).'/manifest.json');
            $break();

            $report = $this->cleaner()->run();
            $this->assertSame([$batch], $report['purge']['invalid_batches'], $case);
            $this->assertSame(0, $report['purge']['deleted'], $case);
            $this->assertFileExists($this->quarantinedPath(self::ORPHANS[0]), $case);

            // Repair for the next case.
            @unlink($this->quarantine()->batchPath($batch).'/product_images/extra.jpg');
            file_put_contents($this->quarantine()->batchPath($batch).'/manifest.json', $original);
        }
    }

    public function test_an_identity_mismatch_is_never_purged_and_stays_listed(): void
    {
        file_put_contents($this->quarantinedPath(self::ORPHANS[0]), 'replaced with other bytes');
        $this->travel(8)->days();

        $report = $this->cleaner()->run();
        $this->assertSame(1, $report['purge']['deleted']);
        $this->assertSame(1, $report['purge']['skipped']);
        $this->assertFileExists($this->quarantinedPath(self::ORPHANS[0]));
        $this->assertSame([self::ORPHANS[0]], array_column($this->quarantine()->readManifest($this->batch())['entries'], 'path'));
    }

    public function test_a_failing_recheck_stops_the_purge_with_nothing_deleted(): void
    {
        $this->travel(8)->days();
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'union')) {
                throw new RuntimeException('database went away');
            }
        });

        $this->assertSame('database_unavailable', $this->cleaner()->run()['reason']);
        foreach (self::ORPHANS as $path) {
            $this->assertFileExists($this->quarantinedPath($path));
        }
    }

    public function test_the_purge_cap_keeps_the_rest_listed_for_the_next_run(): void
    {
        config(['mr_ashraf.orphan_cleanup.max_purge_per_run' => 1]);
        $this->travel(8)->days();

        $this->assertSame(1, $this->cleaner()->run()['purge']['deleted']);
        $this->assertCount(1, $this->quarantine()->readManifest($this->batch())['entries']);

        $this->assertSame(1, $this->cleaner()->run()['purge']['deleted']);
        $this->assertSame([], $this->quarantine()->batches());
    }

    public function test_a_dry_run_neither_reconciles_nor_purges(): void
    {
        $this->travel(8)->days();
        $before = Storage::disk('local')->allFiles();

        $report = $this->cleaner()->run(dryRun: true);
        $this->assertSame([$this->batch()], $report['expired_batches']);
        $this->assertSame(1, $report['would']['purge_batches']);
        $this->assertSame($before, Storage::disk('local')->allFiles());
    }

    public function test_the_first_approved_run_after_an_owner_reset_never_touches_existing_batches(): void
    {
        $batch = $this->batch();
        $this->travel(8)->days();

        // Owner reset (documented procedure): both ownership files removed deliberately.
        Storage::disk('local')->delete(OrphanQuarantine::DIRECTORY.'/'.OrphanQuarantine::STATE);
        Storage::disk('public')->delete(OrphanQuarantine::OWNER_MARKER);

        $preview = $this->cleaner()->run(dryRun: true);
        $this->assertSame([$batch], $preview['expired_batches']);
        $this->assertSame(0, $preview['would']['purge_batches']);

        // The approved run does exactly what the dry-run said: no reconcile, no purge.
        $approved = $this->cleaner()->run(approval: $preview['fingerprint']);
        $this->assertSame(['ok', 'recorded'], [$approved['status'], $approved['initialization']]);
        $this->assertArrayNotHasKey('purge', $approved);
        $this->assertArrayNotHasKey('reconciled', $approved);
        foreach (self::ORPHANS as $path) {
            $this->assertFileExists($this->quarantinedPath($path));
        }

        // From the next (initialized, fully checked) run on, it is visible and purged.
        $this->assertSame(1, $this->cleaner()->run(dryRun: true)['would']['purge_batches']);
        $this->assertSame(2, $this->cleaner()->run()['purge']['deleted']);
    }

    // ---------------------------------------------------------------- Crash recovery

    public function test_an_interrupted_batch_is_reconciled_with_what_was_really_moved(): void
    {
        $batch = $this->batch();
        $manifest = $this->quarantine()->readManifest($batch);
        // Crash after the first move: pending manifest lists both, only one is in the batch.
        rename($this->quarantinedPath(self::ORPHANS[1]), Storage::disk('public')->path(self::ORPHANS[1]));
        $this->quarantine()->writeManifest($batch, $manifest['run_id'], OrphanQuarantine::batchCreatedAt($batch), 'pending', $manifest['entries']);
        file_put_contents($this->quarantine()->batchPath($batch).'/manifest.json.tmp-0123456789abcdef', '{');

        $report = $this->cleaner()->run();

        $this->assertSame([$batch], $report['reconciled']);
        $reconciled = $this->quarantine()->readManifest($batch);
        $this->assertSame('complete', $reconciled['status']);
        $this->assertSame([self::ORPHANS[0]], array_column($reconciled['entries'], 'path'));
        $this->assertFileDoesNotExist($this->quarantine()->batchPath($batch).'/manifest.json.tmp-0123456789abcdef');
        // The file that never moved is an ordinary candidate again: nothing is lost either way
        // (still public on Linux, where the rename refreshed its ctime; re-quarantined elsewhere).
        $requarantined = collect($this->quarantine()->batches())
            ->contains(fn (string $b) => is_file($this->quarantine()->batchPath($b).'/'.self::ORPHANS[1]));
        $this->assertTrue(Storage::disk('public')->exists(self::ORPHANS[1]) xor $requarantined);
    }

    // ---------------------------------------------------------------- Restore

    public function test_restore_moves_files_back_and_removes_the_emptied_batch(): void
    {
        config(['mr_ashraf.orphan_cleanup.enabled' => false]);   // restore works while disabled
        $batch = $this->batch();

        $preview = $this->cleaner()->restore($batch, [], dryRun: true);
        $this->assertSame(['product_images/a.jpg' => 'would_restore', 'product_images/b.jpg' => 'would_restore'], $preview['results']);
        $this->assertFileExists($this->quarantinedPath(self::ORPHANS[0]));

        $this->artisan('files:restore-quarantine', ['batch' => $batch, '--path' => [self::ORPHANS[0]]])->assertSuccessful();
        Storage::disk('public')->assertExists(self::ORPHANS[0]);
        $this->assertSame([self::ORPHANS[1]], array_column($this->quarantine()->readManifest($batch)['entries'], 'path'));

        $report = $this->cleaner()->restore($batch);
        $this->assertSame('ok', $report['status']);
        $this->assertSame([self::ORPHANS[1]], $report['restored_unreferenced']);
        Storage::disk('public')->assertExists(self::ORPHANS);
        $this->assertSame([], $this->quarantine()->batches());
    }

    public function test_restore_never_overwrites_and_rejects_unknown_paths_and_a_held_lock(): void
    {
        $batch = $this->batch();
        Storage::disk('public')->put(self::ORPHANS[0], 'a new file with the same name');

        $report = $this->cleaner()->restore($batch, [self::ORPHANS[0]]);
        $this->assertSame('exists', $report['results'][self::ORPHANS[0]]);
        $this->assertSame('incomplete', $report['status']);
        $this->assertSame('a new file with the same name', Storage::disk('public')->get(self::ORPHANS[0]));
        $this->assertFileExists($this->quarantinedPath(self::ORPHANS[0]));
        $this->assertSame('orphan '.self::ORPHANS[0], file_get_contents($this->quarantinedPath(self::ORPHANS[0])));

        $this->assertSame('unknown_paths', $this->cleaner()->restore($batch, ['product_images/zzz.jpg'])['reason']);
        $this->assertSame('batch_not_found', $this->cleaner()->restore('20990101-000000-0000000000000000')['reason']);
        $this->artisan('files:restore-quarantine', ['batch' => '../x'])->assertFailed();

        $lock = Cache::lock(OrphanImageCleaner::LOCK, 60);
        $this->assertTrue($lock->get());
        $this->assertSame('lock_unavailable', $this->cleaner()->restore($batch)['reason']);
        $lock->release();
    }

    /**
     * The no-clobber primitive itself: no existence pre-check decides it; the hard link fails
     * atomically when the destination exists (also when it was created a moment before).
     */
    public function test_the_restore_primitive_refuses_an_existing_destination_atomically(): void
    {
        $batch = $this->batch();
        $entry = $this->quarantine()->readManifest($batch)['entries'][0];
        $publicRoot = OrphanQuarantine::normalize(realpath(Storage::disk('public')->path('')));
        file_put_contents($publicRoot.'/'.$entry['path'], 'created concurrently');

        $this->assertSame('exists', $this->quarantine()->restoreEntry($batch, $entry, $publicRoot));
        $this->assertSame('created concurrently', file_get_contents($publicRoot.'/'.$entry['path']));
        $this->assertSame('orphan '.$entry['path'], file_get_contents($this->quarantinedPath($entry['path'])));

        // Without a collision the file is moved (link + unlink), keeping its identity.
        unlink($publicRoot.'/'.$entry['path']);
        $this->assertSame('restored', $this->quarantine()->restoreEntry($batch, $entry, $publicRoot));
        $this->assertSame($entry['size'], filesize($publicRoot.'/'.$entry['path']));
        $this->assertFileDoesNotExist($this->quarantinedPath($entry['path']));
    }

    public function test_restore_refuses_a_linked_destination_directory_and_creates_nothing_outside(): void
    {
        $batch = $this->batch();
        $publicRoot = Storage::disk('public')->path('');
        Storage::disk('local')->makeDirectory('outside');

        // product_images replaced by a link (symlink, or a junction on Windows) to a foreign directory.
        foreach (Storage::disk('public')->files('product_images') as $file) {
            Storage::disk('public')->delete($file);
        }
        rmdir(Storage::disk('public')->path('product_images'));
        if (! $this->makeDirectoryLink(Storage::disk('local')->path('outside'), Storage::disk('public')->path('product_images'))) {
            $this->markTestSkipped('Neither a symlink nor a junction can be created on this system.');
        }

        $report = $this->cleaner()->restore($batch);
        $this->assertSame(['unsafe', 'unsafe'], array_values($report['results']));
        $this->assertSame('incomplete', $report['status']);
        $this->assertSame([], Storage::disk('local')->allFiles('outside'));
        $this->assertSame([], Storage::disk('local')->directories('outside'));
        foreach (self::ORPHANS as $path) {
            $this->assertFileExists($this->quarantinedPath($path));
        }
        $this->assertFileExists($publicRoot);
    }

    public function test_restore_creates_missing_nested_directories_only_inside_the_public_root(): void
    {
        $batch = $this->batch();
        foreach (Storage::disk('public')->files('product_images') as $file) {
            Storage::disk('public')->delete($file);
        }
        rmdir(Storage::disk('public')->path('product_images'));

        $this->assertSame('ok', $this->cleaner()->restore($batch)['status']);
        Storage::disk('public')->assertExists(self::ORPHANS);
    }
}
