<?php

namespace App\Console\Commands;

use App\Services\LoginOtpService;
use App\Support\AuthPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deterministic cleanup of the `sessions` table (the framework's garbage-collection lottery is
 * probabilistic). Expiry itself is always enforced per request by AdminAccess — this only
 * removes rows that can never be used again:
 *
 * - authenticated rows idle longer than the longest idle timeout (Remember Me ON);
 * - guest / pending-login rows (no user) idle longer than one hour (a pending login lives
 *   minutes; a guest row only holds a CSRF token the SPA re-fetches after a 419).
 *
 * It also removes Email OTP challenge rows expired more than a day ago.
 *
 * Bounded batches by the indexed `last_activity` column, autocommitted, no table lock.
 * Database session driver only; skipped in maintenance mode.
 */
class PruneAdminSessions extends Command
{
    protected $signature = 'auth:prune-sessions {--dry-run : Count the expired rows; delete nothing}';

    protected $description = 'Delete session rows that are past every Admin session timeout.';

    public const GUEST_IDLE_SECONDS = 3600;

    private const BATCH = 500;

    private const MAX_BATCHES = 200;

    public function handle(): int
    {
        if (config('session.driver') !== 'database') {
            $this->info('Skipped: the session driver is not "database".');

            return self::SUCCESS;
        }

        if (! $this->option('dry-run') && app()->isDownForMaintenance()) {
            $this->info('Skipped: maintenance mode.');

            return self::SUCCESS;
        }

        $now = now()->getTimestamp();
        $table = DB::connection(config('session.connection'))->table(config('session.table', 'sessions'));
        $expired = fn () => (clone $table)->where(function ($query) use ($now) {
            $query->where(fn ($q) => $q->whereNotNull('user_id')->where('last_activity', '<', $now - AuthPolicy::sessionIdleSeconds(true)))
                ->orWhere(fn ($q) => $q->whereNull('user_id')->where('last_activity', '<', $now - self::GUEST_IDLE_SECONDS));
        });

        if ($this->option('dry-run')) {
            $this->info('Expired session rows: '.$expired()->count());

            return self::SUCCESS;
        }

        $deleted = 0;

        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $ids = $expired()->orderBy('last_activity')->limit(self::BATCH)->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += $expired()->whereIn('id', $ids)->delete();
        }

        $challenges = LoginOtpService::prune();

        Log::info('auth.prune_sessions', ['deleted' => $deleted, 'challenges' => $challenges]);
        $this->info("Deleted {$deleted} expired session rows and {$challenges} expired OTP challenges.");

        return self::SUCCESS;
    }
}
