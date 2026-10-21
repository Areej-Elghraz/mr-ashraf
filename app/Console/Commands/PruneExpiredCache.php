<?php

namespace App\Console\Commands;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Deletes EXPIRED rows of the database cache store (`cache` and `cache_locks`). Laravel's
 * DatabaseStore removes an expired row only when that same key is read again, so one-off keys
 * (rate limiters per IP / IP + Supplier, cooldowns per identifier) accumulate forever.
 *
 * Expired means exactly what the store itself uses: `expiration` (UNIX seconds) <= now — a read
 * treats such a row as absent, an expired lock may be taken over by anyone, and Laravel's own
 * lock lottery deletes them the same way. Unexpired rows (OTP, cooldowns, active throttles,
 * budgets, held locks, scheduler mutexes, `forever` values stored for 10 years) are never
 * touched. Not cache:clear.
 *
 * Bounded: batches of `batch` keys selected by the indexed expiration column, each deleted by key
 * in its own autocommitted statement that re-checks `expiration <= now` (a row refreshed by a
 * concurrent write in between is kept), a short pause between batches, and at most
 * `max_batches` / `deadline_seconds` per run (config mr_ashraf.maintenance.cache_prune). No
 * transaction, no table lock; one run at a time (cache lock + scheduler withoutOverlapping).
 * Skipped (exit 0) in maintenance mode, except --dry-run.
 */
class PruneExpiredCache extends Command
{
    protected $signature = 'maintenance:prune-cache {--dry-run : Count the expired rows; delete nothing}';

    protected $description = 'Delete expired rows of the database cache store (cache and cache_locks). Never clears valid entries.';

    public const LOCK = 'maintenance:prune-cache';

    private const PAUSE_MICROSECONDS = 20_000;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $report = ['dry_run' => $dryRun, 'status' => null, 'reason' => null];

        $name = (string) config('cache.default');
        $store = Cache::store($name)->getStore();
        if (! $store instanceof DatabaseStore) {
            return $this->finish($report, 'skipped', 'not_a_database_store', self::SUCCESS);
        }
        if (! $dryRun && app()->isDownForMaintenance()) {
            return $this->finish($report, 'skipped', 'maintenance_mode', self::SUCCESS);
        }

        $config = (array) config("cache.stores.{$name}");
        $targets = [
            'cache' => [$store->getConnection(), (string) ($config['table'] ?? 'cache')],
            'cache_locks' => [$store->getLockConnection(), (string) ($config['lock_table'] ?? 'cache_locks')],
        ];
        // One fixed instant for the whole run: a row expiring during the run is left for the next.
        $now = Carbon::now()->getTimestamp();

        $lock = null;
        try {
            if ($dryRun) {
                foreach ($targets as $label => [$connection, $table]) {
                    $report[$label] = ['expired' => $connection->table($table)->where('expiration', '<=', $now)->count()];
                }

                return $this->finish($report, 'dry_run', null, self::SUCCESS);
            }

            $lock = Cache::lock(self::LOCK, $this->limit('deadline_seconds') * 5);
            if (! $lock->get()) {
                return $this->finish($report, 'skipped', 'lock_unavailable', self::SUCCESS);
            }

            $started = microtime(true);
            $batches = 0;
            foreach ($targets as $label => [$connection, $table]) {
                $report[$label] = ['deleted' => 0, 'complete' => false];
                while (true) {
                    if ($batches >= $this->limit('max_batches') || microtime(true) - $started >= $this->limit('deadline_seconds')) {
                        $report['reason'] = 'limit_reached';

                        break 2;
                    }

                    [$selected, $deleted] = $this->deleteBatch($connection, $table, $now);
                    $batches++;
                    $report[$label]['deleted'] += $deleted;
                    if ($selected < $this->limit('batch')) {
                        $report[$label]['complete'] = true;

                        break;
                    }
                    usleep(self::PAUSE_MICROSECONDS);
                }
            }
            $report['batches'] = $batches;

            return $this->finish($report, 'ok', $report['reason'], self::SUCCESS);
        } catch (Throwable $e) {
            $report['error'] = $e::class;

            return $this->finish($report, 'failed', 'database_error', self::FAILURE);
        } finally {
            try {
                $lock?->release();
            } catch (Throwable) {
            }
        }
    }

    /**
     * Up to `batch` expired keys (indexed range on `expiration`), deleted by primary key with the
     * expiry re-checked in the same statement, so a key refreshed by a concurrent write in
     * between is kept (it is not expired any more and is never selected again).
     *
     * @return array{0: int, 1: int} [keys selected, rows deleted]; fewer than `batch` selected = done
     */
    private function deleteBatch(ConnectionInterface $connection, string $table, int $now): array
    {
        $keys = $connection->table($table)
            ->where('expiration', '<=', $now)
            ->orderBy('expiration')
            ->limit($this->limit('batch'))
            ->pluck('key')
            ->all();

        if ($keys === []) {
            return [0, 0];
        }

        $deleted = $connection->table($table)
            ->whereIn('key', $keys)
            ->where('expiration', '<=', $now)
            ->delete();

        return [count($keys), $deleted];
    }

    /** Limits from config('mr_ashraf.maintenance.cache_prune') (batch 500, 200 batches, 60 s per run). */
    private function limit(string $key): int
    {
        $defaults = ['batch' => 500, 'max_batches' => 200, 'deadline_seconds' => 60];

        return max(1, (int) config("mr_ashraf.maintenance.cache_prune.{$key}", $defaults[$key]));
    }

    /** @param  array<string, mixed>  $report */
    private function finish(array $report, string $status, ?string $reason, int $exit): int
    {
        $report['status'] = $status;
        $report['reason'] = $reason;

        $status === 'failed' ? Log::error('maintenance.cache_pruned', $report) : Log::info('maintenance.cache_pruned', $report);
        $this->line(json_encode($report, JSON_UNESCAPED_SLASHES));

        return $exit;
    }
}
