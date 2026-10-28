<?php

namespace App\Services;

use App\Exceptions\AuthFlowException;
use App\Mail\OtpMail;
use App\Models\AdminLoginChallenge;
use App\Models\User;
use App\Support\AccountLock;
use App\Support\Auth\AdminSessionConfig;
use App\Support\AuthPolicy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Mandatory Email OTP of the Admin login (SPA and Bearer) and of the step-up confirmation.
 *
 * - The code is 6 random digits (`random_int`); only an APP_KEY-keyed HMAC bound to purpose,
 *   account, binding and code is stored (`admin_login_challenges`), never the code.
 * - A challenge is bound to ONE pending login (SPA `pending_id`), ONE Bearer challenge token or
 *   ONE full session (step-up): a code issued for another binding never verifies.
 * - Issuing again for the same binding replaces the previous code (the old one stops working),
 *   restarts the lifetime and the attempt counter, and is limited by the resend cooldown, a
 *   resend cap per challenge and a per-account hourly send cap.
 * - A code is accepted once (`consumed_at`); wrong codes count per challenge (the challenge dies
 *   at the limit) and per account (temporary lockout). Every check-and-write runs under
 *   AccountLock, so concurrent verify / resend requests are serialized. Mail is sent OUTSIDE the
 *   lock. Outcomes are RETURNED from the locked unit (not thrown) so attempt bookkeeping commits.
 */
class LoginOtpService
{
    public const LOGIN = 'login';

    public const BEARER = 'bearer';

    public const STEP_UP = 'step_up';

    public static function bindingHash(string $binding): string
    {
        return hash('sha256', $binding);
    }

    /**
     * Issue (or re-issue) the code for a binding and email it to the ACCOUNT email.
     *
     * @return array{expires_in: int, resend_after_seconds: int}
     *
     * @throws AuthFlowException OTP_RESEND_COOLDOWN / OTP_RESEND_LIMIT / OTP_SEND_LIMIT (429),
     *                           LOGIN_CHALLENGE_INVALID (401), OTP_DELIVERY_FAILED (503)
     */
    public function issue(User $user, string $purpose, string $binding): array
    {
        if ($problem = AdminSessionConfig::mailProblem()) {
            Log::critical('auth.otp_mail_config_unsafe', ['problem' => $problem]);

            throw new AuthFlowException('OTP_DELIVERY_FAILED', 503);
        }

        $otp = sprintf('%0'.OtpService::OTP_LENGTH.'d', random_int(0, 10 ** OtpService::OTP_LENGTH - 1));
        $lifetime = AuthPolicy::otpLifetimeSeconds();
        $bindingHash = self::bindingHash($binding);

        [$id, $previousResends] = AccountLock::run($user, function () use ($user, $purpose, $bindingHash, $otp, $lifetime) {
            $now = now();
            $epoch = (int) User::query()->whereKey($user->id)->value('auth_epoch');
            $row = AdminLoginChallenge::query()->where('purpose', $purpose)->where('binding_hash', $bindingHash)->lockForUpdate()->first();

            if ($row && ($row->user_id !== $user->id || ($purpose !== self::STEP_UP && ($row->consumed_at !== null || $row->epoch !== $epoch)))) {
                throw AuthFlowException::unauthorized('LOGIN_CHALLENGE_INVALID');
            }

            if ($purpose === self::BEARER && $row && $row->expires_at->lte($now)) {
                throw AuthFlowException::unauthorized('LOGIN_CHALLENGE_INVALID');
            }

            if ($row?->last_sent_at && $row->last_sent_at->copy()->addSeconds(AuthPolicy::resendCooldownSeconds())->gt($now)) {
                throw AuthFlowException::tooManyAttempts('OTP_RESEND_COOLDOWN', (int) ceil($now->diffInSeconds($row->last_sent_at->copy()->addSeconds(AuthPolicy::resendCooldownSeconds()))));
            }

            // A step-up challenge that was already consumed starts a fresh cycle.
            $fresh = $row === null || $row->consumed_at !== null;

            if (! $fresh && $row->resend_count >= AuthPolicy::loginOtpMaxResends()) {
                throw AuthFlowException::tooManyAttempts('OTP_RESEND_LIMIT', (int) max(1, ceil($now->diffInSeconds($row->expires_at, false))));
            }

            $sendKey = 'login-otp-send|'.$user->id;

            if (RateLimiter::tooManyAttempts($sendKey, AuthPolicy::loginOtpSendsPerHour())) {
                throw AuthFlowException::tooManyAttempts('OTP_SEND_LIMIT', RateLimiter::availableIn($sendKey));
            }

            RateLimiter::hit($sendKey, 3600);

            $row ??= new AdminLoginChallenge;
            $previous = $fresh ? 0 : $row->resend_count;

            $row->forceFill([
                'user_id' => $user->id,
                'purpose' => $purpose,
                'binding_hash' => $bindingHash,
                'code_hash' => $this->digest($purpose, $user->id, $bindingHash, $otp),
                'epoch' => $epoch,
                'attempts' => 0,
                'resend_count' => $row->exists && ! $fresh ? $previous + 1 : 0,
                'expires_at' => $now->copy()->addSeconds($lifetime),
                'last_sent_at' => $now,
                'consumed_at' => null,
            ])->save();

            return [$row->id, $previous];
        });

        try {
            Mail::to($user->email)->send(new OtpMail($otp, intdiv($lifetime, 60), $purpose === self::STEP_UP ? 'step_up' : 'login'));
        } catch (Throwable $e) {
            $this->abandon($user, (int) $id, $this->digest($purpose, $user->id, $bindingHash, $otp), $previousResends);

            // Never the exception message / body: only the class and the challenge id.
            Log::error('auth.otp_delivery_failed', ['challenge' => $id, 'purpose' => $purpose, 'exception' => $e::class]);

            throw new AuthFlowException('OTP_DELIVERY_FAILED', 503);
        }

        return ['expires_in' => $lifetime, 'resend_after_seconds' => AuthPolicy::resendCooldownSeconds()];
    }

    /**
     * Verify and consume the code of a binding.
     *
     * @return array{0: 'ok'|'invalid'|'dead'|'gone'|'locked', 1: int} status and, when locked, the seconds to wait.
     *                                                                 invalid = wrong or expired code (the challenge lives), dead = wrong code that
     *                                                                 used the last attempt (the challenge is destroyed), gone = no live challenge.
     */
    public function verify(User $user, string $purpose, string $binding, string $code): array
    {
        $bindingHash = self::bindingHash($binding);

        return AccountLock::run($user, function () use ($user, $purpose, $bindingHash, $code) {
            $until = Cache::get($this->lockKey($user));

            if (is_int($until) && $until > now()->getTimestamp()) {
                return ['locked', $until - now()->getTimestamp()];
            }

            $row = AdminLoginChallenge::query()->where('purpose', $purpose)->where('binding_hash', $bindingHash)->lockForUpdate()->first();

            if (! $row || $row->user_id !== $user->id || $row->consumed_at !== null) {
                return ['gone', 0];
            }

            if ($row->epoch !== (int) User::query()->whereKey($user->id)->value('auth_epoch')) {
                $row->delete();

                return ['gone', 0];
            }

            if ($row->expires_at->lte(now())) {
                return [$purpose === self::BEARER ? 'gone' : 'invalid', 0];
            }

            if (! hash_equals($row->code_hash, $this->digest($purpose, $user->id, $bindingHash, $code))) {
                $this->recordFailure($user);
                $attempts = $row->attempts + 1;

                if ($attempts >= AuthPolicy::maxFailedOtpAttempts()) {
                    $row->delete();

                    return ['dead', 0];
                }

                $row->forceFill(['attempts' => $attempts])->save();

                return ['invalid', 0];
            }

            $row->forceFill(['consumed_at' => now()])->save();
            Cache::forget($this->failuresKey($user));

            return ['ok', 0];
        });
    }

    /** Remove the challenge of a binding (pending login abandoned / completed elsewhere). */
    public function discard(string $purpose, string $binding): void
    {
        AdminLoginChallenge::query()->where('purpose', $purpose)->where('binding_hash', self::bindingHash($binding))->delete();
    }

    /**
     * Owner of a Bearer challenge token (the binding alone identifies it), if a live challenge exists.
     */
    public function userForBinding(string $purpose, string $binding): ?User
    {
        $row = AdminLoginChallenge::query()->where('purpose', $purpose)->where('binding_hash', self::bindingHash($binding))->first();

        return $row && $row->consumed_at === null && ($purpose !== self::BEARER || $row->expires_at->isFuture())
            ? User::find($row->user_id)
            : null;
    }

    /**
     * Remaining code lifetime and resend cooldown of a binding (0 when none): lets a client that
     * reloaded its page resume the countdown. Authenticated-pending owner only.
     *
     * @return array{otp_expires_in: int, resend_after_seconds: int}
     */
    public function timers(string $purpose, string $binding): array
    {
        $row = AdminLoginChallenge::query()->where('purpose', $purpose)->where('binding_hash', self::bindingHash($binding))->first();

        if (! $row || $row->consumed_at !== null) {
            return ['otp_expires_in' => 0, 'resend_after_seconds' => 0];
        }

        $cooldownEnd = $row->last_sent_at?->copy()->addSeconds(AuthPolicy::resendCooldownSeconds());

        return [
            'otp_expires_in' => max(0, (int) now()->diffInSeconds($row->expires_at, false)),
            'resend_after_seconds' => $cooldownEnd ? max(0, (int) now()->diffInSeconds($cooldownEnd, false)) : 0,
        ];
    }

    /** `a***@example.com`: enough for the Admin to recognise the mailbox, not to reveal it. */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    /**
     * Delete rows that can never be used again (expired more than a day ago).
     */
    public static function prune(): int
    {
        return AdminLoginChallenge::query()->where('expires_at', '<', Carbon::now()->subDay())->delete();
    }

    /**
     * The mail was not delivered: THIS request's own code stops working and does not block an
     * immediate retry (a newer code is never touched).
     */
    private function abandon(User $user, int $id, string $hash, int $previousResends): void
    {
        try {
            AccountLock::run($user, function () use ($id, $hash, $previousResends) {
                $row = AdminLoginChallenge::query()->whereKey($id)->lockForUpdate()->first();

                if ($row && hash_equals($row->code_hash, $hash)) {
                    $row->forceFill([
                        'code_hash' => hash('sha256', random_bytes(16)),
                        'expires_at' => now(),
                        'last_sent_at' => null,
                        'resend_count' => $previousResends,
                    ])->save();
                }
            });
        } catch (Throwable) {
            // Best effort: an unreleased cooldown only delays a retry until it expires.
        }
    }

    private function digest(string $purpose, int $userId, string $bindingHash, string $code): string
    {
        $key = (string) config('app.key');

        if ($key === '') {
            throw new \RuntimeException('APP_KEY must be set to issue or verify login OTPs.');
        }

        return hash_hmac('sha256', "login-otp|{$purpose}|{$userId}|{$bindingHash}|{$code}", $key);
    }

    private function recordFailure(User $user): void
    {
        $window = AuthPolicy::loginOtpLockoutSeconds();
        $key = $this->failuresKey($user);
        $record = Cache::get($key);
        $record = is_array($record) && ($record['until'] ?? 0) > now()->getTimestamp()
            ? $record
            : ['count' => 0, 'until' => now()->getTimestamp() + $window];
        $record['count']++;

        if ($record['count'] >= AuthPolicy::loginOtpLockoutFailures()) {
            Cache::put($this->lockKey($user), now()->getTimestamp() + $window, $window);
            Cache::forget($key);

            return;
        }

        Cache::put($key, $record, now()->setTimestamp($record['until']));
    }

    private function failuresKey(User $user): string
    {
        return "login_otp_failures_{$user->id}";
    }

    private function lockKey(User $user): string
    {
        return "login_otp_lock_{$user->id}";
    }
}
