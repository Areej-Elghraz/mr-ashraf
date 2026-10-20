<?php

namespace App\Support\Catalog\Generation;

use App\Support\Catalog\Pdf\PdfRenderResult;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/**
 * Local guard around the Cloudflare Browser Run quota.
 *
 * Daily browser time (table catalog_render_usage, one row per UTC day): before a request the
 * worker RESERVES an estimate (estimate_base_ms + estimate_per_page_ms x pages) under SELECT ...
 * FOR UPDATE; the reservation is refused when it would exceed daily_budget_ms. Afterwards it is
 * SETTLED (usage()): to the reported x-browser-ms-used; without that header to max(estimate,
 * wall time of the HTTP exchange); to 0 only when nothing was sent. The reservation is never
 * released because of an exception: a request that may have reached Cloudflare keeps at least
 * its estimate, and a process killed before settling leaves the estimate reserved.
 *
 * Pacing and pauses (cache; losing them only risks a 429, which is handled): at least
 * min_interval_seconds between two requests; after a 429 no request before Retry-After (or
 * 60 s doubling up to 1 h per consecutive 429); after 401 / 403 a fixed pause. These are global,
 * not per catalog.
 */
class CatalogRenderBudget
{
    private const NEXT_REQUEST = 'catalog:renderer:next_request_at';

    private const PAUSED_UNTIL = 'catalog:renderer:paused_until';

    private const RATE_LIMIT_STRIKES = 'catalog:renderer:rate_limit_strikes';

    public function estimate(int $pages): int
    {
        return $this->policy('estimate_base_ms') + $this->policy('estimate_per_page_ms') * max(0, $pages);
    }

    /** No request may start before this (a 429 / auth pause, or an exhausted day); null = may start. */
    public function pausedUntil(CarbonInterface $now): ?CarbonImmutable
    {
        $paused = Cache::get(self::PAUSED_UNTIL);
        if (is_int($paused) && $paused > $now->getTimestamp()) {
            return CarbonImmutable::createFromTimestampUTC($paused);
        }

        // Not even the smallest catalog fits today any more.
        if ($this->remainingMs($now) < $this->estimate(1)) {
            return $this->nextDay($now);
        }

        return null;
    }

    public function remainingMs(CarbonInterface $now): int
    {
        $reserved = (int) DB::table('catalog_render_usage')->where('day', $this->day($now))->value('reserved_ms');

        return $this->policy('daily_budget_ms') - $reserved;
    }

    /**
     * Reserves $ms of today's budget; returns the reservation (day + ms) or null when it does not
     * fit.
     *
     * @return array{day: string, ms: int}|null
     */
    public function reserve(int $ms, CarbonInterface $now): ?array
    {
        $day = $this->day($now);
        $budget = $this->policy('daily_budget_ms');

        return DB::transaction(function () use ($day, $ms, $budget, $now) {
            DB::table('catalog_render_usage')->insertOrIgnore(['day' => $day, 'reserved_ms' => 0, 'requests' => 0, 'updated_at' => $now]);
            $reserved = (int) DB::table('catalog_render_usage')->where('day', $day)->lockForUpdate()->value('reserved_ms');

            if ($reserved + $ms > $budget) {
                return null;
            }

            DB::table('catalog_render_usage')->where('day', $day)->update([
                'reserved_ms' => $reserved + $ms,
                'requests' => DB::raw('requests + 1'),
                'updated_at' => $now,
            ]);

            return ['day' => $day, 'ms' => $ms];
        }, 3);
    }

    /**
     * Browser time to book for one render:
     * - nothing was sent (refused locally): 0;
     * - x-browser-ms-used reported: that value;
     * - otherwise (error without the header, interrupted transfer): max(estimate, wall time of
     *   the HTTP exchange) — the browser cannot have run longer than the exchange lasted.
     *
     * @param  array{day: string, ms: int}  $reservation
     */
    public function usage(PdfRenderResult $render, array $reservation): int
    {
        return match (true) {
            ! $render->sent => 0,
            $render->browserMs !== null => $render->browserMs,
            default => max($reservation['ms'], $render->durationMs),
        };
    }

    /**
     * Replaces a reservation by the booked usage (see usage()). A process that dies between the
     * request and this call leaves the estimate reserved.
     *
     * @param  array{day: string, ms: int}  $reservation
     */
    public function settle(array $reservation, ?int $usedMs, CarbonInterface $now): void
    {
        if ($usedMs === null || $usedMs === $reservation['ms']) {
            return;
        }

        DB::transaction(function () use ($reservation, $usedMs, $now) {
            $reserved = (int) DB::table('catalog_render_usage')->where('day', $reservation['day'])->lockForUpdate()->value('reserved_ms');
            DB::table('catalog_render_usage')->where('day', $reservation['day'])->update([
                'reserved_ms' => max(0, $reserved - $reservation['ms'] + $usedMs),
                'updated_at' => $now,
            ]);
        }, 3);
    }

    /** Waits (at most min_interval_seconds) until the previous request is far enough in the past. */
    public function waitForPacing(): void
    {
        $next = Cache::get(self::NEXT_REQUEST);
        $wait = is_float($next) || is_int($next) ? (float) $next - microtime(true) : 0.0;
        $wait = min($wait, (float) $this->policy('min_interval_seconds'));

        if ($wait > 0) {
            Sleep::usleep((int) ceil($wait * 1e6));
        }
    }

    public function recordRequest(): void
    {
        Cache::put(self::NEXT_REQUEST, microtime(true) + $this->policy('min_interval_seconds'), 3600);
    }

    /** A request that was not rate limited ends the 429 escalation. */
    public function recordAccepted(): void
    {
        Cache::forget(self::RATE_LIMIT_STRIKES);
    }

    /** After a 429: pause all requests; returns the end of the pause. */
    public function recordRateLimited(?int $retryAfterSeconds, CarbonInterface $now): CarbonImmutable
    {
        $strikes = (int) Cache::get(self::RATE_LIMIT_STRIKES, 0) + 1;
        Cache::put(self::RATE_LIMIT_STRIKES, $strikes, 86400);

        $backoff = $this->policy('rate_limit_backoff_seconds');
        $delay = $retryAfterSeconds ?? (int) min($backoff['max'], $backoff['min'] * 2 ** min($strikes - 1, 20));

        return $this->pause(max(1, $delay), $now);
    }

    public function pause(int $seconds, CarbonInterface $now): CarbonImmutable
    {
        $until = CarbonImmutable::createFromTimestampUTC($now->getTimestamp() + $seconds);
        $current = Cache::get(self::PAUSED_UNTIL);
        if (! is_int($current) || $current < $until->getTimestamp()) {
            Cache::put(self::PAUSED_UNTIL, $until->getTimestamp(), $seconds + 60);
        }

        return $until;
    }

    /** The next UTC day plus budget_reset_delay_seconds (when an exhausted budget is available again). */
    public function nextDay(CarbonInterface $now): CarbonImmutable
    {
        return CarbonImmutable::instance($now)->utc()->startOfDay()->addDay()->addSeconds($this->policy('budget_reset_delay_seconds'));
    }

    private function day(CarbonInterface $now): string
    {
        return CarbonImmutable::instance($now)->utc()->toDateString();
    }

    private function policy(string $key): mixed
    {
        return config('mr_ashraf.catalog.renderer.'.$key);
    }
}
