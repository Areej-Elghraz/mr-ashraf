<?php

namespace App\Services;

use App\Support\Catalog\CatalogImagePath;
use App\Support\ImageStorage;
use App\Support\Storage\OrphanQuarantine;
use FilesystemIterator;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * files:clean-orphans: moves genuinely unreferenced public images into a private quarantine and
 * purges quarantine batches after their retention. Destructive steps run only when every gate
 * below passes; anything unexpected stops the run (nothing more is changed, completed
 * filesystem operations stay as they are and are reported).
 *
 * Hard stops (nothing destructive; no approval overrides them): cleanup disabled (real run),
 * lock unavailable, invalid or symlinked public / quarantine root, roots on different devices,
 * invalid state, environment owner mismatch, database unavailable, a non-canonical stored image
 * path, scan failure or scan limit, no references while files exist, every reference missing.
 *
 * Ratio checks (separate, at every size: allowance = max(1, floor(ratio x n))):
 * - candidates E > allowance(candidate_ratio, S): blocks new quarantine moves only; an exact
 *   `--approve=<fingerprint>` of a manual run bypasses it for that run only;
 * - missing M > allowance(missing_ratio, R): blocks quarantine AND purge; never bypassable.
 *
 * First run: no destructive step until one approved manual run fully succeeded (only then are
 * state.json and the public owner marker written). Reconcile and purge run only in an
 * initialized environment, so the first approved run (also after an owner reset) never touches
 * existing quarantine batches. The deadline is checked during the scan and before every
 * destructive phase. A dry-run takes no lock and writes nothing.
 */
class OrphanImageCleaner
{
    public const LOCK = 'storage:orphan-cleanup';

    private float $startedAt = 0.0;

    /** @var array<string, mixed> */
    private array $config = [];

    public function __construct(private readonly OrphanQuarantine $quarantine) {}

    /**
     * @return array<string, mixed> the run report (status, reason, counts, samples, fingerprint)
     */
    public function run(bool $dryRun = false, ?string $approval = null): array
    {
        $this->startedAt = microtime(true);
        $this->config = self::config();
        $report = ['status' => null, 'reason' => null, 'dry_run' => $dryRun, 'approved' => false, 'errors' => []];

        if (! $dryRun && ! $this->config['enabled']) {
            return $this->finish($report, 'disabled', 'cleanup_disabled');
        }
        // The scheduler already skips it in maintenance mode; a manual real run is refused too.
        if (! $dryRun && app()->isDownForMaintenance()) {
            return $this->finish($report, 'stopped', 'maintenance_mode');
        }

        $lock = null;
        if (! $dryRun) {
            try {
                $lock = Cache::lock(self::LOCK, $this->config['lock_seconds']);
                if (! $lock->get()) {
                    return $this->finish($report, 'stopped', 'lock_unavailable');
                }
            } catch (Throwable) {
                return $this->finish($report, 'stopped', 'lock_unavailable');
            }
        }

        try {
            return $this->execute($report, $dryRun, $approval);
        } finally {
            $this->release($lock);
        }
    }

    /**
     * Moves quarantined entries of one batch back to their public paths (never overwrites, never
     * deletes). Allowed while cleanup is disabled.
     *
     * @param  list<string>  $paths  original paths to restore; empty = every entry
     * @return array<string, mixed>
     */
    public function restore(string $batch, array $paths = [], bool $dryRun = false): array
    {
        $this->startedAt = microtime(true);
        $this->config = self::config();
        $report = ['status' => null, 'reason' => null, 'dry_run' => $dryRun, 'batch' => $batch, 'errors' => []];

        if (! OrphanQuarantine::isBatchName($batch) || ! in_array($batch, $this->quarantine->batches(), true)) {
            return $this->finish($report, 'stopped', 'batch_not_found', 'storage.orphan_restore');
        }
        if (($publicRoot = $this->publicRoot()) === null || ! $this->quarantine->rootIsUsable()) {
            return $this->finish($report, 'stopped', 'root_invalid', 'storage.orphan_restore');
        }
        if (! $this->sameDevice($publicRoot)) {
            return $this->finish($report, 'stopped', 'device_mismatch', 'storage.orphan_restore');
        }

        $lock = null;
        if (! $dryRun) {
            try {
                $lock = Cache::lock(self::LOCK, $this->config['lock_seconds']);
                if (! $lock->get()) {
                    return $this->finish($report, 'stopped', 'lock_unavailable', 'storage.orphan_restore');
                }
            } catch (Throwable) {
                return $this->finish($report, 'stopped', 'lock_unavailable', 'storage.orphan_restore');
            }
        }

        try {
            $manifest = $this->quarantine->readManifest($batch);
            $inventory = $this->quarantine->inventory($batch);
            if ($manifest === null || $inventory['unsafe']) {
                return $this->finish($report, 'stopped', 'invalid_batch', 'storage.orphan_restore');
            }

            $entries = collect($manifest['entries'])->keyBy('path');
            $unknown = array_values(array_diff($paths, $entries->keys()->all()));
            if ($unknown !== []) {
                $report['unknown_paths'] = $unknown;

                return $this->finish($report, 'stopped', 'unknown_paths', 'storage.orphan_restore');
            }

            $targets = $paths === [] ? $entries->values()->all() : $entries->only($paths)->values()->all();
            $report['results'] = [];
            $restored = [];

            foreach ($targets as $entry) {
                if ($dryRun) {
                    $target = $publicRoot.'/'.$entry['path'];
                    $report['results'][$entry['path']] = ! isset($inventory['files'][$entry['path']]) ? 'missing'
                        : (file_exists($target) || is_link($target) ? 'exists' : 'would_restore');

                    continue;
                }

                $result = $this->quarantine->restoreEntry($batch, $entry, $publicRoot);
                $report['results'][$entry['path']] = $result;
                if ($result === 'restored' || $result === 'restored_copy_kept') {
                    $restored[] = $entry['path'];
                }
                if (! in_array($result, ['restored', 'missing'], true)) {
                    $report['errors'][] = "{$result}: {$entry['path']}";
                }
            }

            if (! $dryRun) {
                // Entries still present in the batch stay listed (including a kept second name).
                $remaining = $entries
                    ->filter(fn (array $entry) => file_exists($this->quarantine->batchPath($batch).'/'.$entry['path']))
                    ->values()->all();

                if ($remaining === []) {
                    $this->quarantine->removeTemporaryFiles($batch, $inventory['temporary']);
                    $this->quarantine->removeBatch($batch);
                } elseif (! $this->quarantine->writeManifest($batch, $manifest['run_id'], $this->now(), $manifest['status'], $remaining)) {
                    $report['errors'][] = 'manifest_write_failed';
                }

                // A restored file nobody references is a candidate again after the grace period.
                try {
                    $referenced = $this->referencedAmong($restored);
                    $report['restored_unreferenced'] = array_values(array_filter($restored, fn ($path) => ! isset($referenced[$path])));
                } catch (Throwable) {
                    $report['errors'][] = 'reference_check_unavailable';
                }
            }

            return $this->finish($report, $report['errors'] === [] ? 'ok' : 'incomplete', null, 'storage.orphan_restore');
        } finally {
            $this->release($lock);
        }
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, true> the given paths that some image column references (raw value;
     *                             matched case- and trailing-space-insensitively, which can only keep more)
     */
    public function referencedAmong(array $paths): array
    {
        $found = [];
        $chunkSize = max(1, (int) ($this->config['recheck_chunk'] ?? self::config()['recheck_chunk']));

        foreach (array_chunk(array_values(array_unique($paths)), $chunkSize) as $chunk) {
            $query = null;
            foreach (ImageStorage::referenceColumns() as [$table, $column]) {
                $select = DB::table($table)->select("{$column} as path")->whereIn($column, $chunk);
                $query = $query === null ? $select : $query->union($select);
            }

            $matches = [];
            foreach ($query->pluck('path') as $value) {
                $matches[self::matchKey((string) $value)] = true;
            }
            foreach ($chunk as $path) {
                if (isset($matches[self::matchKey($path)])) {
                    $found[$path] = true;
                }
            }
        }

        return $found;
    }

    /** @return array<string, mixed> */
    public static function config(): array
    {
        $config = (array) config('mr_ashraf.orphan_cleanup', []);

        return [
            'enabled' => filter_var($config['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            // The minimum age is 24 hours whatever the configuration says.
            'grace_hours' => max(24, (int) ($config['grace_hours'] ?? 24)),
            'quarantine_days' => max(1, (int) ($config['quarantine_days'] ?? 7)),
            'max_quarantine_per_run' => max(0, (int) ($config['max_quarantine_per_run'] ?? 200)),
            'max_purge_per_run' => max(0, (int) ($config['max_purge_per_run'] ?? 1000)),
            'max_scan_files' => max(1, (int) ($config['max_scan_files'] ?? 50000)),
            'candidate_ratio' => (float) ($config['candidate_ratio'] ?? 0.20),
            'missing_ratio' => (float) ($config['missing_ratio'] ?? 0.10),
            'deadline_seconds' => max(1, (int) ($config['deadline_seconds'] ?? 120)),
            'lock_seconds' => max(1, (int) ($config['lock_seconds'] ?? 600)),
            'min_free_bytes' => max(0, (int) ($config['min_free_bytes'] ?? 10 * 1024 * 1024)),
            'recheck_chunk' => max(1, (int) ($config['recheck_chunk'] ?? 100)),
        ];
    }

    /** max(1, floor(ratio x n)): at least one, never a share above the ratio (beyond that one). */
    public static function allowance(float $ratio, int $total): int
    {
        return max(1, (int) floor($ratio * $total));
    }

    // ---------------------------------------------------------------- Run

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function execute(array $report, bool $dryRun, ?string $approval): array
    {
        $now = $this->now();

        // Roots: real, not symlinked, both on one device (a move is one atomic rename).
        if (($publicRoot = $this->publicRoot()) === null) {
            return $this->finish($report, 'stopped', 'public_root_invalid');
        }
        if (! $this->quarantine->rootIsUsable()) {
            return $this->finish($report, 'stopped', 'quarantine_root_invalid');
        }
        if (! $this->sameDevice($publicRoot)) {
            return $this->finish($report, 'stopped', 'device_mismatch');
        }

        // Environment owner: the state and the public marker must belong to this environment.
        try {
            $owner = $this->ownerHash($publicRoot);
        } catch (Throwable) {
            return $this->finish($report, 'stopped', 'database_unavailable');
        }
        if ($owner === null) {
            return $this->finish($report, 'stopped', 'app_key_missing');
        }
        $state = $this->quarantine->state();
        $marker = $this->quarantine->ownerMarker($publicRoot);
        $report['owner'] = ['hash' => $owner, 'state' => $state['status'], 'marker' => $marker['status']];

        if ($state['status'] === 'invalid') {
            return $this->finish($report, 'stopped', 'state_invalid');
        }
        if ($marker['status'] === 'invalid') {
            return $this->finish($report, 'stopped', 'owner_marker_invalid');
        }
        $initialized = $state['status'] === 'ok';
        if ($initialized && ($state['owner'] !== $owner || ($marker['owner'] ?? null) !== $owner)) {
            return $this->finish($report, 'stopped', 'owner_mismatch');
        }
        if (! $initialized && $marker['status'] === 'ok' && $marker['owner'] !== $owner) {
            return $this->finish($report, 'stopped', 'owner_mismatch');
        }
        $report['initialized'] = $initialized;

        // References (raw stored values, soft-deleted rows included).
        try {
            [$references, $nonCanonical] = $this->loadReferences();
        } catch (Throwable) {
            return $this->finish($report, 'stopped', 'database_unavailable');
        }
        if ($nonCanonical !== []) {
            $report['non_canonical_references'] = ['count' => count($nonCanonical), 'samples' => array_slice($nonCanonical, 0, 20)];

            return $this->finish($report, 'stopped', 'non_canonical_references');
        }

        if ($this->deadlineReached()) {
            return $this->finish($report, 'stopped', 'deadline_reached');
        }

        $scan = $this->scan($publicRoot, $references, $now);
        if (isset($scan['stop'])) {
            $report['scan'] = array_diff_key($scan, ['stop' => true, 'selection' => true, 'found' => true]);

            return $this->finish($report, 'stopped', $scan['stop']);
        }

        $total = count($references);
        $missing = array_keys(array_diff_key($references, $scan['found']));
        $selection = $scan['selection'];
        $report['scan'] = array_diff_key($scan, ['selection' => true, 'found' => true]);
        $report['references'] = ['total' => $total, 'missing' => count($missing), 'missing_samples' => array_slice($missing, 0, 20)];

        if ($total === 0 && $scan['scanned'] > 0) {
            return $this->finish($report, 'stopped', 'no_references');
        }
        if ($total > 0 && count($missing) === $total) {
            return $this->finish($report, 'stopped', 'all_references_missing');
        }

        $candidateAllowance = self::allowance($this->config['candidate_ratio'], $scan['scanned']);
        $missingAllowance = self::allowance($this->config['missing_ratio'], $total);
        $candidatesOk = $scan['eligible'] <= $candidateAllowance;
        $missingOk = count($missing) <= $missingAllowance;
        $report['checks'] = [
            'candidates' => ['eligible' => $scan['eligible'], 'allowance' => $candidateAllowance, 'passed' => $candidatesOk],
            'missing' => ['missing' => count($missing), 'allowance' => $missingAllowance, 'passed' => $missingOk],
        ];

        $fingerprint = $this->fingerprint($owner, $scan, $total, count($missing), $selection);
        $report['fingerprint'] = $fingerprint;

        if ($dryRun) {
            $report['selection'] = array_map(fn (array $entry) => $entry['path'], $selection);
            $report['missing_references'] = $missing;
            $report['expired_batches'] = $this->expiredBatches($now);
            $report['would'] = [
                'quarantine' => $missingOk && ($candidatesOk || ! $initialized) ? count($selection) : 0,
                'purge_batches' => $missingOk && $initialized ? count($report['expired_batches']) : 0,
                'requires_approval' => ! $initialized || ! $candidatesOk,
            ];

            return $this->finish($report, 'dry_run', $missingOk ? null : 'missing_ratio_exceeded');
        }

        if ($approval !== null) {
            if (! hash_equals($fingerprint, $approval)) {
                return $this->finish($report, 'stopped', 'approval_mismatch');
            }
            $report['approved'] = true;
        }
        if (! $initialized && ! $report['approved']) {
            return $this->finish($report, 'awaiting_first_approval', 'awaiting_first_approval');
        }
        if (! $missingOk) {
            return $this->finish($report, 'stopped', 'missing_ratio_exceeded');
        }

        // Reconcile + purge only in an initialized environment, exactly as the dry-run reports
        // (`would.purge_batches`): the first approved run after an owner reset never touches
        // existing batches; they are handled by the following (fully checked) runs. Purge is
        // independent of the candidate check (a candidate anomaly does not make the existing
        // quarantine wrong).
        if ($initialized) {
            if ($this->deadlineReached()) {
                return $this->finish($report, 'stopped', 'deadline_reached');
            }
            $this->reconcile($report);
            if (! $this->purge($report, $now)) {
                return $this->finish($report, 'stopped', 'database_unavailable');
            }
        }

        // Quarantine new candidates.
        $reason = null;
        if (! $candidatesOk && ! $report['approved']) {
            $reason = 'candidate_ratio_exceeded';
        } elseif ($selection !== []) {
            $free = $this->freeBytes($this->quarantine->deviceAnchor());
            if ($free !== null && $free < $this->config['min_free_bytes']) {
                $reason = 'low_disk_space';
            } elseif ($this->deadlineReached()) {
                return $this->finish($report, 'stopped', 'deadline_reached');
            } elseif (! $this->quarantineSelection($report, $selection, $publicRoot, $now)) {
                return $this->finish($report, 'stopped', 'database_unavailable');
            }
        }

        $status = $reason !== null ? 'blocked' : ($report['errors'] === [] ? 'ok' : 'incomplete');

        // The first approval is recorded only when the approved run fully succeeded.
        if (! $initialized) {
            if ($status !== 'ok') {
                $report['initialization'] = 'not_recorded';
            } elseif (($marker['status'] === 'ok' || $this->quarantine->writeOwnerMarker($publicRoot, $owner))
                && $this->quarantine->writeState($owner, $now)) {
                $report['initialization'] = 'recorded';
            } else {
                $report['errors'][] = 'state_write_failed';
                $report['initialization'] = 'not_recorded';
                $status = 'incomplete';
            }
        }

        return $this->finish($report, $status, $reason);
    }

    /** @return array{0: array<string, true>, 1: list<array{column: string, value: string}>} */
    private function loadReferences(): array
    {
        $references = [];
        $nonCanonical = [];

        foreach (ImageStorage::referenceColumns() as [$table, $column]) {
            foreach (DB::table($table)->whereNotNull($column)->distinct()->pluck($column) as $value) {
                $value = (string) $value;
                if (CatalogImagePath::isAllowed($value)) {
                    $references[$value] = true;
                } else {
                    // Reported for investigation (bounded, JSON-safe); the record is never changed.
                    $nonCanonical[] = ['column' => "{$table}.{$column}", 'value' => mb_substr(mb_scrub($value), 0, 120)];
                }
            }
        }

        return [$references, $nonCanonical];
    }

    /**
     * Streams the allow-listed directories (lstat, no symlink is followed). Keeps only the oldest
     * max_quarantine_per_run eligible files in memory.
     *
     * @param  array<string, true>  $references
     * @return array<string, mixed>
     */
    private function scan(string $publicRoot, array $references, int $now): array
    {
        $grace = $this->config['grace_hours'] * 3600;
        $limit = $this->config['max_quarantine_per_run'];
        $result = ['scanned' => 0, 'bytes' => 0, 'referenced' => 0, 'recent' => 0, 'ignored' => 0, 'eligible' => 0,
            'eligible_bytes' => 0, 'directories' => [], 'found' => [], 'selection' => []];
        $candidates = [];

        foreach (ImageStorage::directories() as $directory) {
            $absolute = $publicRoot.'/'.$directory;
            // A symlink, a junction (PHP on Windows: exists, but neither link nor directory) or a
            // file in place of an image directory stops the run.
            if (is_link($absolute) || (file_exists($absolute) && ! is_dir($absolute))) {
                return $result + ['stop' => 'directory_outside_root'];
            }
            if (! is_dir($absolute)) {
                continue;
            }
            if (! OrphanQuarantine::resolvesTo($absolute, $absolute)) {
                return $result + ['stop' => 'directory_outside_root'];
            }

            $stats = ['files' => 0, 'bytes' => 0];
            try {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS),
                );
                foreach ($iterator as $info) {
                    if ($this->deadlineReached()) {
                        return $result + ['stop' => 'deadline_reached'];
                    }

                    $path = OrphanQuarantine::normalize($info->getPathname());
                    $relative = $directory.'/'.substr($path, strlen($absolute) + 1);
                    $identity = $info->isLink() ? null : OrphanQuarantine::identity($path);

                    if ($identity === null || ! CatalogImagePath::isSafe($relative)) {
                        $result['ignored']++;

                        continue;
                    }
                    if (++$result['scanned'] > $this->config['max_scan_files']) {
                        return $result + ['stop' => 'scan_limit_exceeded'];
                    }

                    $result['bytes'] += $identity['size'];
                    $stats['files']++;
                    $stats['bytes'] += $identity['size'];

                    if (isset($references[$relative])) {
                        $result['referenced']++;
                        $result['found'][$relative] = true;

                        continue;
                    }

                    // The later of mtime and ctime: a copy, restore, chmod or rename only makes a file younger.
                    $time = max($identity['mtime'], $identity['ctime']);
                    if ($now - $time < $grace) {
                        $result['recent']++;

                        continue;
                    }

                    $result['eligible']++;
                    $result['eligible_bytes'] += $identity['size'];
                    $candidates[] = ['path' => $relative, 'time' => $time] + $identity;
                    if (count($candidates) > 2 * max(1, $limit)) {
                        $candidates = self::oldest($candidates, $limit);
                    }
                }
            } catch (Throwable) {
                return $result + ['stop' => 'scan_failed'];
            }

            $result['directories'][$directory] = $stats;
        }

        $result['selection'] = self::oldest($candidates, $limit);

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     * @return list<array<string, mixed>>
     */
    private static function oldest(array $candidates, int $limit): array
    {
        usort($candidates, fn (array $a, array $b) => [$a['time'], $a['path']] <=> [$b['time'], $b['path']]);

        return array_slice($candidates, 0, $limit);
    }

    /**
     * Rechecks references, then moves each still-unreferenced, unchanged, contained file. The
     * manifest is written `pending` before the first move and `complete` after the last.
     *
     * @param  array<string, mixed>  $report
     * @param  list<array<string, mixed>>  $selection
     * @return bool false when the database recheck failed (nothing was moved)
     */
    private function quarantineSelection(array &$report, array $selection, string $publicRoot, int $now): bool
    {
        $report['quarantine'] = ['moved' => [], 'kept_referenced' => 0, 'skipped_changed' => 0, 'skipped_unsafe' => 0, 'failed' => 0, 'batch' => null];

        try {
            $referenced = $this->referencedAmong(array_column($selection, 'path'));
        } catch (Throwable) {
            return false;
        }

        $entries = [];
        foreach ($selection as $entry) {
            if (isset($referenced[$entry['path']])) {
                $report['quarantine']['kept_referenced']++;

                continue;
            }
            $entries[] = ['path' => $entry['path'], 'size' => $entry['size'], 'inode' => $entry['inode'], 'mtime' => $entry['mtime'], 'ctime' => $entry['ctime']];
        }
        if ($entries === []) {
            return true;
        }

        $runId = bin2hex(random_bytes(8));
        $batch = $this->quarantine->createBatch($now);
        if ($batch === null || ! $this->quarantine->writeManifest($batch, $runId, $now, 'pending', $entries)) {
            if ($batch !== null) {
                $this->quarantine->removeBatch($batch);
            }
            $report['errors'][] = 'quarantine_unavailable';

            return true;
        }
        $report['quarantine']['batch'] = $batch;

        $moved = [];
        foreach ($entries as $entry) {
            if ($this->deadlineReached()) {
                $report['errors'][] = 'deadline_reached';

                break;
            }

            $source = $publicRoot.'/'.$entry['path'];
            $identity = OrphanQuarantine::identity($source);
            if ($identity === null || $identity !== array_intersect_key($entry, $identity)) {
                $report['quarantine']['skipped_changed']++;

                continue;
            }
            if (! OrphanQuarantine::resolvesTo($source, $source)) {
                $report['quarantine']['skipped_unsafe']++;

                continue;
            }

            if ($this->quarantine->moveIn($batch, $entry['path'], $source)) {
                $moved[] = $entry;
            } else {
                $report['quarantine']['failed']++;
            }
        }

        $report['quarantine']['moved'] = array_column($moved, 'path');
        if ($moved === []) {
            $this->quarantine->removeBatch($batch);
        } elseif (! $this->quarantine->writeManifest($batch, $runId, $now, 'complete', $moved)) {
            // The pending manifest stays; the next run reconciles it with what was really moved.
            $report['errors'][] = 'manifest_write_failed';
        }

        return true;
    }

    /**
     * Interrupted batches (`pending`): keep the entries really present in the batch, drop the
     * others (never moved, or gone), and mark the batch complete. Batches with an invalid
     * manifest or unexpected content are left untouched and reported.
     *
     * @param  array<string, mixed>  $report
     */
    private function reconcile(array &$report): void
    {
        foreach ($this->quarantine->batches() as $batch) {
            $manifest = $this->quarantine->readManifest($batch);
            if ($manifest === null || $manifest['status'] !== 'pending') {
                continue;
            }

            $inventory = $this->quarantine->inventory($batch);
            if ($inventory['unsafe'] || array_diff_key($inventory['files'], array_flip(array_column($manifest['entries'], 'path'))) !== []) {
                continue;
            }

            $present = array_values(array_filter($manifest['entries'], fn (array $entry) => isset($inventory['files'][$entry['path']])));
            $this->quarantine->removeTemporaryFiles($batch, $inventory['temporary']);
            if ($present === []) {
                $this->quarantine->removeBatch($batch);
            } elseif (! $this->quarantine->writeManifest($batch, $manifest['run_id'], OrphanQuarantine::batchCreatedAt($batch) ?? $this->now(), 'complete', $present)) {
                $report['errors'][] = 'manifest_write_failed';
            }
            $report['reconciled'][] = $batch;
        }
    }

    /**
     * Permanently deletes expired quarantine entries that no record references (rechecked right
     * before deletion), only from valid, complete batches, verifying containment and identity.
     *
     * @param  array<string, mixed>  $report
     * @return bool false when the database recheck failed (the purge stopped there)
     */
    private function purge(array &$report, int $now): bool
    {
        $report['purge'] = ['deleted' => 0, 'retained_referenced' => [], 'invalid_batches' => [], 'skipped' => 0, 'batches_removed' => 0];
        $budget = $this->config['max_purge_per_run'];

        foreach ($this->expiredBatches($now) as $batch) {
            if ($budget <= 0 || $this->deadlineReached()) {
                break;
            }

            $manifest = $this->quarantine->readManifest($batch);
            $inventory = $this->quarantine->inventory($batch);
            $listed = $manifest === null ? [] : array_flip(array_column($manifest['entries'], 'path'));
            if ($manifest === null || $manifest['status'] !== 'complete' || $inventory['unsafe']
                || array_diff_key($inventory['files'], $listed) !== []) {
                $report['purge']['invalid_batches'][] = $batch;

                continue;
            }

            $present = array_values(array_filter($manifest['entries'], fn (array $entry) => isset($inventory['files'][$entry['path']])));

            try {
                $referenced = $this->referencedAmong(array_column($present, 'path'));
            } catch (Throwable) {
                return false;
            }

            $remaining = [];
            foreach ($present as $entry) {
                if (isset($referenced[$entry['path']])) {
                    // Never purged while referenced (also by a soft-deleted or legacy record).
                    $report['purge']['retained_referenced'][] = $batch.'/'.$entry['path'];
                    $remaining[] = $entry;

                    continue;
                }
                if ($budget <= 0 || $this->deadlineReached()) {
                    $remaining[] = $entry;

                    continue;
                }

                $result = $this->quarantine->deleteEntry($batch, $entry);
                if ($result === 'deleted') {
                    $report['purge']['deleted']++;
                    $budget--;
                } elseif ($result !== 'missing') {
                    $report['purge']['skipped']++;
                    $remaining[] = $entry;
                }
            }

            if ($remaining === []) {
                $this->quarantine->removeTemporaryFiles($batch, $inventory['temporary']);
                if ($this->quarantine->removeBatch($batch)) {
                    $report['purge']['batches_removed']++;
                }
            } elseif (count($remaining) !== count($manifest['entries'])
                && ! $this->quarantine->writeManifest($batch, $manifest['run_id'], OrphanQuarantine::batchCreatedAt($batch) ?? $now, 'complete', $remaining)) {
                // Deleted entries are then simply absent next time; nothing else is affected.
                $report['errors'][] = 'manifest_write_failed';
            }
        }

        return true;
    }

    /** @return list<string> */
    private function expiredBatches(int $now): array
    {
        $cutoff = $now - $this->config['quarantine_days'] * 86400;

        return array_values(array_filter(
            $this->quarantine->batches(),
            fn (string $batch) => ($created = OrphanQuarantine::batchCreatedAt($batch)) !== null && $created <= $cutoff,
        ));
    }

    /**
     * @param  array<string, mixed>  $scan
     * @param  list<array<string, mixed>>  $selection
     */
    private function fingerprint(string $owner, array $scan, int $references, int $missing, array $selection): string
    {
        return hash('sha256', json_encode([
            'v' => 1,
            'owner' => $owner,
            'scanned' => $scan['scanned'],
            'eligible' => $scan['eligible'],
            'references' => $references,
            'missing' => $missing,
            'selection' => array_map(fn (array $e) => [$e['path'], $e['size'], $e['inode'], $e['mtime'], $e['ctime']], $selection),
        ], JSON_UNESCAPED_SLASHES));
    }

    /**
     * HMAC-SHA256 (keyed with APP_KEY) of the database name, the application URL and the real
     * public-storage path, or null without an application key. The public marker can be served
     * by the web server; keyed, it reveals nothing and cannot be computed from outside.
     */
    private function ownerHash(string $publicRoot): ?string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            return null;
        }

        return hash_hmac('sha256', json_encode([
            'database' => DB::connection()->getDatabaseName(),
            'url' => (string) config('app.url'),
            'public_root' => $publicRoot,
        ], JSON_UNESCAPED_SLASHES), $key);
    }

    private function publicRoot(): ?string
    {
        $configured = rtrim(Storage::disk(ImageStorage::DISK)->path(''), '/\\');
        if ($configured === '' || is_link($configured) || ! is_dir($configured)) {
            return null;
        }

        $real = realpath($configured);

        return $real === false ? null : OrphanQuarantine::normalize($real);
    }

    private function sameDevice(string $publicRoot): bool
    {
        $public = @stat($publicRoot);
        $quarantine = @stat($this->quarantine->deviceAnchor());

        return $public !== false && $quarantine !== false && $public['dev'] === $quarantine['dev'];
    }

    /**
     * Free bytes on the quarantine device, or null when unknown: disk_free_space() disabled
     * (disable_functions — in PHP 8 a disabled function does not exist and calling it throws) or
     * failing. Unknown free space only skips this pre-check; the manifest is still written
     * atomically before any move, and a failed write stops the moves (quarantine_unavailable).
     */
    protected function freeBytes(string $directory): ?float
    {
        if (! $this->functionAvailable('disk_free_space')) {
            return null;
        }

        $free = @disk_free_space($directory);

        return is_float($free) ? $free : null;
    }

    /** Protected so a test can simulate a function disabled by the host. */
    protected function functionAvailable(string $function): bool
    {
        return function_exists($function);
    }

    /** Protected so a test can expire the deadline at a precise point of the run. */
    protected function deadlineReached(): bool
    {
        return microtime(true) - $this->startedAt >= $this->config['deadline_seconds'];
    }

    private function now(): int
    {
        return now()->getTimestamp();
    }

    private static function matchKey(string $path): string
    {
        return mb_strtolower(rtrim($path, ' '));
    }

    private function release(?Lock $lock): void
    {
        try {
            $lock?->release();
        } catch (Throwable) {
        }
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function finish(array $report, string $status, ?string $reason, string $event = 'storage.orphan_cleanup'): array
    {
        $report['status'] = $status;
        $report['reason'] = $reason;
        $report['duration_ms'] = (int) round((microtime(true) - $this->startedAt) * 1000);

        $context = array_diff_key($report, ['selection' => true, 'missing_references' => true]);
        in_array($status, ['ok', 'dry_run'], true) ? Log::info($event, $context) : Log::warning($event, $context);

        return $report;
    }
}
