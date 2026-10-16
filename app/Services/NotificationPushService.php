<?php

namespace App\Services;

use App\Models\PlatformNotification;
use App\Support\Fcm\FcmAccessTokenProvider;
use App\Support\Fcm\FcmAuthenticationException;
use App\Support\Fcm\FcmClient;
use App\Support\Fcm\FcmCredentials;
use App\Support\Fcm\FcmSendResult;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * notifications:push — sends each PUBLISHED, currently publicly visible notification to the
 * configured FCM topic AT MOST ONCE. It never runs inside a web request or a write
 * transaction, never locks Product / Supplier / Category rows and never changes the feed,
 * publication or activation data (only the push_* columns).
 *
 * One run:
 * 1. Guards (enabled; topic allowed for the environment — never the production topic
 *    outside production; project id; credentials file readable and outside the
 *    application / public directories); otherwise NOTHING is touched (no recovery, no
 *    expiry, no token, no claim, no request).
 * 2. Recovery: `sending` claims older than stale_sending_minutes become `unknown` (the
 *    process stopped somewhere around the request; it may have been accepted).
 * 3. Expiry: open (`pending`/`retry`) rows published more than max_age_minutes ago become
 *    `expired` (code: subject_deleted / not_visible / expired).
 * 4. Candidates: open, published, publicly visible right now (PlatformNotification::
 *    publiclyVisible — the feed's own rule), due, within max age; oldest publication first,
 *    at most batch_size. A temporarily invisible row is simply not a candidate: it keeps its
 *    state and attempts and is sent if it becomes visible again within max age.
 * 5. One access token, BEFORE any claim (a token failure consumes nothing).
 * 6. Per candidate, until the run deadline or the circuit breaker:
 *    a. revalidation right before the claim: a non-locking read of the same publiclyVisible
 *       rule for this one row; no longer visible / no longer the current activation =>
 *       skipped untouched (no attempt consumed; it may still be sent later in its window);
 *    b. atomic claim (one UPDATE on this table only: open state, not pushed, due, within
 *       age, attempts left; affected rows = 1 means this process owns it);
 *    c. send, then record the result guarded by state = sending AND push_attempts = the
 *       claimed attempt (fencing).
 *    The remaining unavoidable race is the few milliseconds between (a) and the request
 *    itself: a hide / cancellation committed in between can still be pushed once.
 *
 * Time bound: a request is started only when the remaining run budget
 * (run_deadline_seconds, at most 50) can absorb its full timeout (FcmClient::
 * requestTimeout), and a 401 retry only when two more can (token refresh + resend). So a
 * run ends within run_deadline_seconds plus database time.
 *
 * At-most-once: only a DEFINITE "not sent" outcome (FcmSendResult::RETRY) is retried, with
 * backoff; an ambiguous outcome is final (`unknown`). A push can therefore occasionally be
 * missed, never duplicated by this service. FCM delivery to devices is best effort.
 */
class NotificationPushService
{
    /** Hard upper bound for run_deadline_seconds (the scheduler runs every 60 s). */
    public const MAX_RUN_DEADLINE_SECONDS = 50;

    /** Attempts for a push-state write that hits a deadlock / lock wait timeout. */
    private const WRITE_ATTEMPTS = 3;

    private Closure $clock;

    /**
     * @param  Closure|null  $clock  monotonic seconds (tests); null = hrtime
     */
    public function __construct(
        private FcmAccessTokenProvider $tokens,
        private FcmClient $client,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): float => hrtime(true) / 1e9;
    }

    /**
     * @return array<string, mixed> run summary (counts and codes only)
     */
    public function run(): array
    {
        $startedAt = ($this->clock)();
        $now = now();

        $blocked = $this->blockedReason();

        if ($blocked !== null) {
            if ($blocked !== 'disabled') {
                Log::warning('FCM push blocked: '.$blocked, ['environment' => app()->environment()]);
            }

            return ['status' => $blocked];
        }

        $summary = [
            'status' => 'ok',
            'recovered_unknown' => $this->recoverStaleSending($now),
            'expired' => $this->expireOverdue($now),
            'sent' => 0, 'retry' => 0, 'failed' => 0, 'unknown' => 0, 'skipped_claims' => 0, 'deferred' => 0,
            'stopped' => null,
        ];

        $candidates = $this->candidates($now);

        if ($candidates->isEmpty()) {
            return $summary;
        }

        if ($this->remaining($startedAt) < FcmClient::requestTimeout()) {
            return array_merge($summary, ['stopped' => 'deadline']);
        }

        try {
            $token = $this->tokens->accessToken();
        } catch (FcmAuthenticationException $e) {
            Log::warning('FCM push: no access token', ['reason' => $e->getMessage()]);

            return array_merge($summary, ['status' => 'auth_failed', 'stopped' => $e->getMessage()]);
        }

        $consecutiveFailures = 0;

        foreach ($candidates as $notification) {
            // Never start a request the remaining budget cannot absorb.
            if ($this->remaining($startedAt) < FcmClient::requestTimeout()) {
                $summary['stopped'] = 'deadline';
                break;
            }

            if (! $this->stillPublishable($notification)) {
                $summary['deferred']++;

                continue;
            }

            $attempt = $this->claim($notification, now());

            if ($attempt === null) {
                $summary['skipped_claims']++;

                continue;
            }

            [$result, $token] = $this->deliver($notification, $token, $startedAt);
            $this->record($notification, $attempt, $result, now());
            $summary[$result->outcome]++;

            if (in_array($result->outcome, [FcmSendResult::RETRY, FcmSendResult::UNKNOWN], true)) {
                if (++$consecutiveFailures >= $this->policy('breaker_failures')) {
                    $summary['stopped'] = 'circuit_breaker';
                    Log::warning('FCM push: circuit breaker opened', ['last_code' => $result->code]);
                    break;
                }
            } else {
                $consecutiveFailures = 0;
            }
        }

        return $summary;
    }

    /**
     * Strictly read-only preview: no token, no HTTP request, no database write.
     *
     * @return array<string, mixed>
     */
    public function dryRun(): array
    {
        $now = now();
        $staleBefore = $now->copy()->subMinutes($this->policy('stale_sending_minutes'));

        return [
            'status' => $this->blockedReason() ?? 'ok',
            'topic' => (string) config('services.fcm.topic'),
            'would_recover_unknown' => PlatformNotification::query()
                ->where('push_state', PlatformNotification::PUSH_SENDING)
                ->where('push_last_attempted_at', '<', $staleBefore)
                ->count(),
            'would_expire' => $this->overdueQuery($now)->count(),
            'candidates' => $this->candidates($now)->map(fn (PlatformNotification $n) => [
                'id' => $n->id,
                'published_seq' => $n->published_seq,
                'attempt' => $n->push_attempts + 1,
                'message' => $this->message($n),
            ])->all(),
        ];
    }

    /**
     * Null when pushing may run; otherwise a reason code (never a secret or a path).
     */
    public function blockedReason(): ?string
    {
        if (! config('services.fcm.enabled')) {
            return 'disabled';
        }

        $topic = (string) config('services.fcm.topic');
        $productionTopic = (string) $this->policy('production_topic', false);
        $testingTopic = (string) $this->policy('testing_topic', false);
        $isProduction = app()->environment('production');
        $allowed = $isProduction ? $productionTopic : $testingTopic;

        // Fail closed: outside production the production topic is refused whatever the
        // configuration says (also if the testing topic was changed to it).
        if ($topic === '' || $allowed === '' || $topic !== $allowed || $productionTopic === $testingTopic
            || (! $isProduction && ($topic === $productionTopic || $topic === 'mr_ashraf_production'))) {
            return 'topic_not_allowed_for_environment';
        }

        if ((string) config('services.fcm.project_id') === '') {
            return 'missing_project_id';
        }

        return FcmCredentials::problem((string) config('services.fcm.credentials'));
    }

    /**
     * Read-only recheck of one row with the feed's own rule (published, publicly visible,
     * current activation). No lock on any Product / Supplier / Category row.
     */
    private function stillPublishable(PlatformNotification $notification): bool
    {
        return PlatformNotification::query()->publiclyVisible()->whereKey($notification->id)->exists();
    }

    private function remaining(float $startedAt): float
    {
        $deadline = min(max($this->policy('run_deadline_seconds'), 0), self::MAX_RUN_DEADLINE_SECONDS);

        return $deadline - (($this->clock)() - $startedAt);
    }

    /**
     * Plain SELECT, then one UPDATE per row by primary key: a range UPDATE over the push_state
     * index would take gap locks that deadlock with concurrent claims / results.
     */
    private function recoverStaleSending(CarbonInterface $now): int
    {
        $staleBefore = $now->copy()->subMinutes($this->policy('stale_sending_minutes'));
        $recovered = 0;

        $ids = PlatformNotification::query()
            ->where('push_state', PlatformNotification::PUSH_SENDING)
            ->where('push_last_attempted_at', '<', $staleBefore)
            ->pluck('id');

        foreach ($ids as $id) {
            $recovered += $this->write(fn () => PlatformNotification::query()
                ->whereKey($id)
                ->where('push_state', PlatformNotification::PUSH_SENDING)
                ->where('push_last_attempted_at', '<', $staleBefore)
                ->update(['push_state' => PlatformNotification::PUSH_UNKNOWN, 'push_last_error' => 'stale_sending']));
        }

        return $recovered;
    }

    /**
     * One push-state write (a single conditional, fenced UPDATE by primary key), retried when
     * it is the victim of a deadlock / lock wait timeout. Re-running it is harmless: its own
     * conditions decide again whether it applies.
     */
    private function write(Closure $update): int
    {
        return (int) DB::transaction($update, self::WRITE_ATTEMPTS);
    }

    private function overdueQuery(CarbonInterface $now)
    {
        return PlatformNotification::query()
            ->whereIn('push_state', PlatformNotification::PUSH_OPEN_STATES)
            ->whereNull('pushed_at')
            ->whereNotNull('published_seq')
            ->where('published_at', '<', $this->oldestAllowedPublication($now));
    }

    /**
     * Reads with plain SELECTs, then updates THIS table by id: no lock is ever taken on a
     * Product / Supplier / Category row (no deadlock with admin lifecycle writes).
     */
    private function expireOverdue(CarbonInterface $now): int
    {
        $expired = 0;

        $this->overdueQuery($now)->chunkById(500, function (Collection $rows) use (&$expired) {
            $ids = $rows->pluck('id')->all();
            $visible = PlatformNotification::query()->whereKey($ids)->withCurrentVisibleSubject()->pluck('id')->map(fn ($id) => (int) $id)->all();

            foreach ($rows as $row) {
                $code = match (true) {
                    $row->product_id === null && $row->supplier_id === null => 'subject_deleted',
                    in_array((int) $row->id, $visible, true) => 'expired',
                    default => 'not_visible',
                };

                $expired += $this->write(fn () => PlatformNotification::query()
                    ->whereKey($row->id)
                    ->whereIn('push_state', PlatformNotification::PUSH_OPEN_STATES)
                    ->whereNull('pushed_at')
                    ->update(['push_state' => PlatformNotification::PUSH_EXPIRED, 'push_last_error' => $code]));
            }
        });

        return $expired;
    }

    /**
     * @return Collection<int, PlatformNotification>
     */
    private function candidates(CarbonInterface $now): Collection
    {
        return PlatformNotification::query()
            ->publiclyVisible()
            ->whereIn('platform_notifications.push_state', PlatformNotification::PUSH_OPEN_STATES)
            ->whereNull('platform_notifications.pushed_at')
            ->where('platform_notifications.push_attempts', '<', $this->policy('max_attempts'))
            ->where('platform_notifications.published_at', '>=', $this->oldestAllowedPublication($now))
            ->where(fn ($q) => $q->whereNull('platform_notifications.push_next_attempt_at')
                ->orWhere('platform_notifications.push_next_attempt_at', '<=', $now))
            ->withSubjectImage()
            ->orderBy('platform_notifications.published_seq')
            ->limit($this->policy('batch_size'))
            ->get();
    }

    /**
     * Atomic claim: returns the claimed attempt number, or null when another process claimed
     * it first or it stopped being claimable. Visibility was checked by candidates() a moment
     * earlier with a non-locking read (a hide in between can still be pushed: documented).
     */
    private function claim(PlatformNotification $notification, CarbonInterface $now): ?int
    {
        $claimed = $this->write(fn () => PlatformNotification::query()
            ->whereKey($notification->id)
            ->whereIn('push_state', PlatformNotification::PUSH_OPEN_STATES)
            ->whereNull('pushed_at')
            ->where('push_attempts', $notification->push_attempts)
            ->where('push_attempts', '<', $this->policy('max_attempts'))
            ->where('published_at', '>=', $this->oldestAllowedPublication($now))
            ->where(fn ($q) => $q->whereNull('push_next_attempt_at')->orWhere('push_next_attempt_at', '<=', $now))
            ->update([
                'push_state' => PlatformNotification::PUSH_SENDING,
                'push_attempts' => $notification->push_attempts + 1,
                'push_last_attempted_at' => $now,
                'push_next_attempt_at' => null,
                'push_last_error' => null,
            ]));

        return $claimed === 1 ? $notification->push_attempts + 1 : null;
    }

    /**
     * @return array{0: FcmSendResult, 1: string} the result and the token to keep using
     */
    private function deliver(PlatformNotification $notification, #[\SensitiveParameter] string $token, float $startedAt): array
    {
        $message = $this->message($notification);
        $result = $this->client->send($message, $token);

        if ($result->outcome !== FcmSendResult::REAUTH) {
            return [$result, $token];
        }

        // 401: rejected before processing, so retrying is safe. One refreshed token and one
        // resend (same claim) — only if the budget can absorb both requests.
        if ($this->remaining($startedAt) < 2 * FcmClient::requestTimeout()) {
            return [FcmSendResult::retry('unauthenticated'), $token];
        }

        try {
            $token = $this->tokens->refresh();
        } catch (FcmAuthenticationException $e) {
            return [FcmSendResult::retry('token_refresh_failed'), $token];
        }

        $result = $this->client->send($message, $token);

        return [$result->outcome === FcmSendResult::REAUTH ? FcmSendResult::retry('unauthenticated') : $result, $token];
    }

    private function record(PlatformNotification $notification, int $attempt, FcmSendResult $result, CarbonInterface $now): void
    {
        $values = match ($result->outcome) {
            FcmSendResult::SENT => ['push_state' => PlatformNotification::PUSH_SENT, 'pushed_at' => $now, 'push_last_error' => null],
            FcmSendResult::FAILED => ['push_state' => PlatformNotification::PUSH_FAILED, 'push_last_error' => $result->code],
            FcmSendResult::RETRY => $attempt >= $this->policy('max_attempts')
                ? ['push_state' => PlatformNotification::PUSH_FAILED, 'push_last_error' => mb_substr('max_attempts:'.$result->code, 0, 64)]
                : ['push_state' => PlatformNotification::PUSH_RETRY, 'push_last_error' => $result->code, 'push_next_attempt_at' => $this->nextAttemptAt($attempt, $result, $now)],
            default => ['push_state' => PlatformNotification::PUSH_UNKNOWN, 'push_last_error' => $result->code],
        };

        // Fencing: only the process holding this exact claim may record its outcome.
        $updated = $this->write(fn () => PlatformNotification::query()
            ->whereKey($notification->id)
            ->where('push_state', PlatformNotification::PUSH_SENDING)
            ->where('push_attempts', $attempt)
            ->update($values));

        if ($updated !== 1) {
            Log::warning('FCM push: outcome not recorded, the claim was taken over', ['notification_id' => $notification->id, 'outcome' => $result->outcome]);
        }

        if ($result->outcome !== FcmSendResult::SENT) {
            Log::warning('FCM push not sent', ['notification_id' => $notification->id, 'outcome' => $result->outcome, 'code' => $result->code, 'attempt' => $attempt]);
        }
    }

    private function nextAttemptAt(int $attempt, FcmSendResult $result, CarbonInterface $now): CarbonInterface
    {
        $backoff = (array) $this->policy('backoff_minutes', false);
        $minutes = (int) ($backoff[$attempt - 1] ?? end($backoff) ?: 1);
        $seconds = max($minutes * 60, (int) $result->retryAfterSeconds);

        return $now->copy()->addSeconds($seconds);
    }

    /**
     * The FCM `message` (HTTP v1): the stored snapshot title/body; `data` values are strings.
     *
     * Image: the subject's CURRENT image at push time (Product primary image / Supplier
     * logo), only when its URL is HTTPS (FCM / Android / iOS fetch it from the device; an
     * http or local URL would be a broken image). Android shows notification.image; iOS needs
     * mutable-content + fcm_options.image and a Notification Service Extension in the app;
     * data.image_url lets the app build a local notification in the foreground.
     *
     * @return array<string, mixed>
     */
    public function message(PlatformNotification $notification): array
    {
        $isProduct = $notification->type === PlatformNotification::TYPE_PRODUCT_FEATURED;
        $ttl = $this->policy('max_age_minutes') * 60;
        $image = $this->pushableImageUrl($notification->subjectImageUrl());

        $message = [
            'topic' => (string) config('services.fcm.topic'),
            'notification' => ['title' => $notification->title, 'body' => $notification->body],
            'data' => [
                'notification_id' => (string) $notification->id,
                'type' => $notification->type,
                'subject_type' => $isProduct ? 'product' : 'supplier',
                'subject_id' => (string) ($isProduct ? $notification->product_id : $notification->supplier_id),
                'published_seq' => (string) $notification->published_seq,
                'image_url' => (string) $image,
            ],
            'android' => [
                'priority' => 'high',
                'ttl' => $ttl.'s',
                'notification' => ['channel_id' => (string) $this->policy('android_channel_id', false)],
            ],
            'apns' => [
                'headers' => ['apns-priority' => '10', 'apns-expiration' => (string) now()->addSeconds($ttl)->getTimestamp()],
                'payload' => ['aps' => ['sound' => (string) $this->policy('ios_sound', false)]],
            ],
        ];

        if ($image !== null) {
            $message['notification']['image'] = $image;
            $message['apns']['payload']['aps']['mutable-content'] = 1;
            $message['apns']['fcm_options'] = ['image' => $image];
        }

        return $message;
    }

    /**
     * Only absolute HTTPS URLs are sent to devices.
     */
    private function pushableImageUrl(?string $url): ?string
    {
        return $url !== null && str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
    }

    private function oldestAllowedPublication(CarbonInterface $now): CarbonInterface
    {
        return $now->copy()->subMinutes($this->policy('max_age_minutes'));
    }

    private function policy(string $key, bool $integer = true): mixed
    {
        $value = config('mr_ashraf.push.'.$key);

        return $integer ? (int) $value : $value;
    }
}
