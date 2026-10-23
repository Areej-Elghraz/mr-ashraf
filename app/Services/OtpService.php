<?php

namespace App\Services;

use App\Jobs\SendPasswordResetOtp;
use App\Mail\OtpMail;
use App\Models\User;
use App\Support\AccountLock;
use App\Support\AuthPolicy;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Purpose-scoped OTPs (password_reset, change_email, change_phone) and reset grants.
 *
 * Storage: only an HMAC (keyed with APP_KEY, bound to kind + purpose + account) of an OTP or
 * grant is cached, never the plain value. Cached records:
 *   otp_{purpose}_{userId}          => [hash, expires_at, failed_attempts, context]
 *   grant_{purpose}_{userId}        => [hash, expires_at]
 *   otp_cooldown_{purpose}_{userId} => expires_at (int)
 *
 * Concurrency: every read-check-write of OTP / grant state runs under AccountLock (the
 * account's users row lock), so issue, verify and consume never interleave and an OTP or
 * grant can be consumed at most once. Mail is always sent OUTSIDE the lock.
 */
class OtpService
{
    /** Digits of every OTP (generation here; `size:` in the verify Form Requests; validation-limits). */
    public const OTP_LENGTH = 6;

    /** Minimum remaining seconds for a failed request to release its own cooldown. */
    protected const COOLDOWN_RELEASE_MARGIN = 2;

    /**
     * Configured OTP lifetime in seconds (PASSWORD_RESET_OTP_EXPIRATION, minutes).
     * The single source for both the cache TTL of an issued OTP and the `expires_in` the
     * API returns, so the client countdown always matches server-side expiry.
     */
    public function expiresInSeconds(): int
    {
        return AuthPolicy::otpLifetimeSeconds();
    }

    /**
     * Issue (or re-issue after the cooldown) a purpose-scoped OTP and email it.
     * A re-issue replaces the previous OTP, restarts the full lifetime and resets the
     * failed-attempt counter (the counter belongs to the issued code).
     *
     * The cooldown is claimed atomically BEFORE anything is written: a request blocked by
     * the cooldown changes nothing (current OTP, its expiry and the cooldown stay as they are).
     *
     * $context binds data to this specific code (the change-email / change-phone target), so
     * a verified code always applies the target it was issued for.
     *
     * @return int remaining lifetime of the issued OTP in seconds
     *
     * @throws TooManyRequestsHttpException while the resend cooldown is active
     */
    public function generateAndSendOtp(User $user, string $purpose = 'password_reset', ?string $targetEmail = null, ?string $context = null): int
    {
        $cooldownKey = $this->cooldownKey($purpose, $user->id);
        $cooldownExpiresAt = $this->claimCooldown($cooldownKey);

        $otp = (string) random_int(10 ** (self::OTP_LENGTH - 1), 10 ** self::OTP_LENGTH - 1);
        $lifetime = AuthPolicy::otpLifetimeSeconds();

        try {
            $this->putOtp($user, $purpose, $otp, $context);
            Mail::to($targetEmail ?? $user->email)->send(new OtpMail($otp, intdiv($lifetime, 60), $purpose));
        } catch (Throwable $e) {
            // A code that could not be stored or delivered must not stay valid nor block a
            // retry. Only THIS request's own code and own cooldown are released; a newer code
            // or cooldown is never touched. Cleanup failures never mask the original error.
            try {
                $this->forgetOwnOtp($user, $purpose, $otp);
            } catch (Throwable) {
            }

            $this->releaseCooldown($cooldownKey, $cooldownExpiresAt);

            throw $e;
        }

        return $lifetime;
    }

    /**
     * Remove the account's current OTP only if it is still the given code.
     */
    protected function forgetOwnOtp(User $user, string $purpose, string $otp): void
    {
        $hash = $this->digest('otp', $purpose, $user->id, $otp);

        AccountLock::run($user, function () use ($user, $purpose, $hash) {
            $record = $this->record(Cache::get($this->otpKey($purpose, $user->id)));

            if ($record !== null && hash_equals($record['hash'], $hash)) {
                Cache::forget($this->otpKey($purpose, $user->id));
            }
        });
    }

    /**
     * Release a cooldown claimed by the current request, never a newer one.
     *
     * A newer claim can only exist after this one expired, and it always carries a later
     * expiry, so the stored value identifies the owner. A claim with less than
     * COOLDOWN_RELEASE_MARGIN seconds left is simply left to expire, so the cooldown cannot
     * lapse (and be re-claimed by another request) between the check and the delete.
     */
    protected function releaseCooldown(string $key, int $claimedExpiresAt): void
    {
        try {
            if (Cache::get($key) === $claimedExpiresAt && $this->remaining($claimedExpiresAt) >= self::COOLDOWN_RELEASE_MARGIN) {
                Cache::forget($key);
            }
        } catch (Throwable) {
            // Best effort: an unreleased cooldown only delays a retry until it expires.
        }
    }

    /**
     * Store the HMAC of a freshly issued OTP (full lifetime, zero failed attempts) under the
     * account lock. Used by generateAndSendOtp.
     */
    public function putOtp(User $user, string $purpose, string $otp, ?string $context = null): void
    {
        $lifetime = AuthPolicy::otpLifetimeSeconds();

        AccountLock::run($user, function () use ($user, $purpose, $otp, $context, $lifetime) {
            $expiresAt = now()->addSeconds($lifetime);

            Cache::put($this->otpKey($purpose, $user->id), [
                'hash' => $this->digest('otp', $purpose, $user->id, $otp),
                'expires_at' => $expiresAt->getTimestamp(),
                'failed_attempts' => 0,
                'context' => $context,
            ], $expiresAt);
        });
    }

    /**
     * Forgot Password, enumeration resistant: identical status / body / cooldown whether or
     * not the identifier belongs to an account.
     *
     * - The cooldown is keyed on the submitted identifier (not the account), so an unknown
     *   identifier is throttled exactly like a known one (429 on an immediate repeat), and
     *   its remaining time is the same for both.
     * - Synchronous SMTP without a queue worker, and without a timing side channel: before
     *   the response, the request never looks the account up nor sends mail. The same
     *   SendPasswordResetOtp job is registered for EVERY accepted request and runs in this
     *   PHP process AFTER the response has been sent (Laravel after-response dispatch; the
     *   response is flushed first via litespeed_finish_request / fastcgi_finish_request).
     *   The job resolves the account, applies the account-level cooldown across identifiers
     *   (email/phone), issues the OTP and mails it; unknown identifiers get no OTP, no mail
     *   and no record. SMTP failures are logged after the response and release only that
     *   code's own OTP and cooldown.
     *
     * @return array{expires_in: int, resend_after_seconds: int}
     *
     * @throws TooManyRequestsHttpException while this identifier's cooldown is active
     */
    public function requestPasswordResetOtp(string $identifier): array
    {
        $cooldownKey = 'otp_cooldown_password_reset_identifier_'.hash('sha256', mb_strtolower(trim($identifier)));
        $cooldownExpiresAt = $this->claimCooldown($cooldownKey);

        // Registering the after-response delivery is account-independent, so any failure here
        // produces the same generic 500 for existing and unknown identifiers; only this
        // request's cooldown is released.
        try {
            $this->deliverAfterResponse(new SendPasswordResetOtp($identifier));
        } catch (Throwable $e) {
            $this->releaseCooldown($cooldownKey, $cooldownExpiresAt);

            throw $e;
        }

        return [
            'expires_in' => $this->expiresInSeconds(),
            'resend_after_seconds' => $this->remaining($cooldownExpiresAt),
        ];
    }

    /**
     * Run the delivery job synchronously in this process once the response has been sent
     * (application terminating phase; no queue worker). The callback is one-shot: the
     * application keeps terminating callbacks for its lifetime, so a guard guarantees the job
     * runs exactly once even if the same application terminates several requests.
     */
    protected function deliverAfterResponse(SendPasswordResetOtp $job): void
    {
        $delivered = false;

        app()->terminating(function () use ($job, &$delivered) {
            if ($delivered) {
                return;
            }

            $delivered = true;
            Bus::dispatchSync($job);
        });
    }

    /**
     * Verify and consume an OTP; on success issue a single-use grant.
     *
     * @return string|null the plain grant token, or null when the code is wrong / expired
     */
    public function verifyOtp(User $user, string $otp, string $purpose = 'password_reset'): ?string
    {
        return $this->consumeOtp($user, $otp, $purpose)['token'] ?? null;
    }

    /**
     * Atomically verify and consume an OTP under the account lock.
     *
     * A wrong code counts a failed attempt against the issued code; reaching the configured
     * limit (OTP_MAX_FAILED_ATTEMPTS) invalidates it. Wrong, expired, exhausted and missing
     * codes are indistinguishable to the caller (null).
     *
     * @return array{token: string, grant_expires_in_seconds: int, context: string|null}|null
     */
    public function consumeOtp(User $user, string $otp, string $purpose = 'password_reset'): ?array
    {
        return AccountLock::run($user, function () use ($user, $otp, $purpose) {
            $key = $this->otpKey($purpose, $user->id);
            $record = $this->record(Cache::get($key));

            if ($record === null || $record['expires_at'] <= now()->getTimestamp()) {
                return null;
            }

            // Already exhausted (e.g. the limit was lowered while the code was valid).
            if ($record['failed_attempts'] >= AuthPolicy::maxFailedOtpAttempts()) {
                Cache::forget($key);

                return null;
            }

            if (! hash_equals($record['hash'], $this->digest('otp', $purpose, $user->id, $otp))) {
                $failed = $record['failed_attempts'] + 1;

                if ($failed >= AuthPolicy::maxFailedOtpAttempts()) {
                    Cache::forget($key);
                } else {
                    Cache::put($key, array_merge($record, ['failed_attempts' => $failed]), now()->setTimestamp($record['expires_at']));
                }

                return null;
            }

            Cache::forget($key);

            $token = Str::random(60);
            $grantExpiresAt = now()->addSeconds(AuthPolicy::resetGrantLifetimeSeconds());

            Cache::put($this->grantKey($purpose, $user->id), [
                'hash' => $this->digest('grant', $purpose, $user->id, $token),
                'expires_at' => $grantExpiresAt->getTimestamp(),
            ], $grantExpiresAt);

            return [
                'token' => $token,
                'grant_expires_in_seconds' => $this->remaining($grantExpiresAt->getTimestamp()),
                'context' => $record['context'],
            ];
        });
    }

    /**
     * Atomically check and consume a single-use grant under the account lock.
     */
    public function consumeGrant(User $user, string $token, string $purpose = 'password_reset'): bool
    {
        return AccountLock::run($user, function () use ($user, $token, $purpose) {
            $key = $this->grantKey($purpose, $user->id);
            $record = Cache::get($key);

            if (! is_array($record) || ! is_string($record['hash'] ?? null) || ! is_int($record['expires_at'] ?? null)
                || $record['expires_at'] <= now()->getTimestamp()
                || ! hash_equals($record['hash'], $this->digest('grant', $purpose, $user->id, $token))) {
                return false;
            }

            Cache::forget($key);

            return true;
        });
    }

    /**
     * Store a grant (HMAC) for the account; returns its remaining lifetime in seconds.
     */
    public function putGrant(User $user, string $purpose, string $token): int
    {
        return AccountLock::run($user, function () use ($user, $purpose, $token) {
            $expiresAt = now()->addSeconds(AuthPolicy::resetGrantLifetimeSeconds());

            Cache::put($this->grantKey($purpose, $user->id), [
                'hash' => $this->digest('grant', $purpose, $user->id, $token),
                'expires_at' => $expiresAt->getTimestamp(),
            ], $expiresAt);

            return $this->remaining($expiresAt->getTimestamp());
        });
    }

    /**
     * Actual remaining lifetime of the account's current OTP (0 when none). For the
     * authenticated owner only; never expose it to unauthenticated callers.
     */
    public function otpRemainingSeconds(User $user, string $purpose): int
    {
        $record = $this->record(Cache::get($this->otpKey($purpose, $user->id)));

        return $record === null ? 0 : $this->remaining($record['expires_at']);
    }

    /**
     * Actual remaining resend cooldown for the account (0 when none). Authenticated owner only.
     */
    public function resendAfterSeconds(User $user, string $purpose): int
    {
        $expiresAt = Cache::get($this->cooldownKey($purpose, $user->id));

        return is_int($expiresAt) ? $this->remaining($expiresAt) : 0;
    }

    /**
     * Atomically start a resend cooldown (Cache::add), or fail with the typed 429 carrying the
     * actual remaining seconds.
     *
     * @return int the new cooldown's expiry (unix timestamp)
     */
    protected function claimCooldown(string $key): int
    {
        $expiresAt = now()->addSeconds(AuthPolicy::resendCooldownSeconds());

        if (! Cache::add($key, $expiresAt->getTimestamp(), $expiresAt)) {
            $current = Cache::get($key);

            throw new TooManyRequestsHttpException(
                is_int($current) ? $this->remaining($current) : null,
                'يرجى الانتظار قبل طلب رمز تحقق جديد.'
            );
        }

        return $expiresAt->getTimestamp();
    }

    /**
     * @return array{hash: string, expires_at: int, failed_attempts: int, context: string|null}|null
     */
    protected function record(mixed $value): ?array
    {
        if (! is_array($value) || ! is_string($value['hash'] ?? null) || ! is_int($value['expires_at'] ?? null)) {
            return null;
        }

        return [
            'hash' => $value['hash'],
            'expires_at' => $value['expires_at'],
            'failed_attempts' => (int) ($value['failed_attempts'] ?? 0),
            'context' => isset($value['context']) && is_string($value['context']) ? $value['context'] : null,
        ];
    }

    protected function digest(string $kind, string $purpose, int $userId, string $value): string
    {
        $key = (string) config('app.key');

        if ($key === '') {
            throw new RuntimeException('APP_KEY must be set to issue or verify OTPs.');
        }

        return hash_hmac('sha256', "{$kind}|{$purpose}|{$userId}|{$value}", $key);
    }

    protected function remaining(int $expiresAt): int
    {
        return max(0, $expiresAt - now()->getTimestamp());
    }

    protected function otpKey(string $purpose, int $userId): string
    {
        return "otp_{$purpose}_{$userId}";
    }

    protected function grantKey(string $purpose, int $userId): string
    {
        return "grant_{$purpose}_{$userId}";
    }

    protected function cooldownKey(string $purpose, int $userId): string
    {
        return "otp_cooldown_{$purpose}_{$userId}";
    }
}
