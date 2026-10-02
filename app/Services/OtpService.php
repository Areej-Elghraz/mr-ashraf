<?php

namespace App\Services;

use App\Jobs\SendPasswordResetOtp;
use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

class OtpService
{
    /**
     * Configured OTP lifetime in seconds (config/mr_ashraf.php `otp_expiration_minutes`).
     * The single source for both the cache TTL of an issued OTP and the `expires_in` the
     * API returns, so the client countdown always matches server-side expiry.
     */
    public function expiresInSeconds(): int
    {
        return (int) config('mr_ashraf.otp_expiration_minutes', 5) * 60;
    }

    /**
     * Issue (or re-issue after the cooldown) a purpose-scoped OTP and email it.
     * A re-issue replaces the previous OTP and restarts the full lifetime.
     *
     * The cooldown is claimed atomically BEFORE anything is written: a request blocked by
     * the cooldown changes nothing (current OTP, its expiry and the cooldown stay as they are).
     *
     * @return int remaining lifetime of the issued OTP in seconds
     *
     * @throws TooManyRequestsHttpException while the resend cooldown is active
     */
    public function generateAndSendOtp(User $user, string $purpose = 'password_reset', ?string $targetEmail = null): int
    {
        $this->claimCooldown("otp_cooldown_{$purpose}_{$user->id}");

        $otp = (string) random_int(100000, 999999);
        $expiresIn = $this->expiresInSeconds();

        Cache::put("otp_{$purpose}_{$user->id}", $otp, now()->addSeconds($expiresIn));

        try {
            Mail::to($targetEmail ?? $user->email)->send(new OtpMail($otp, intdiv($expiresIn, 60), $purpose));
        } catch (Throwable $e) {
            // An OTP that was never delivered must not stay valid nor block a retry.
            Cache::forget("otp_{$purpose}_{$user->id}");
            Cache::forget("otp_cooldown_{$purpose}_{$user->id}");

            throw $e;
        }

        return $expiresIn;
    }

    /**
     * Forgot Password, enumeration resistant: identical status / body / cooldown whether or
     * not the identifier belongs to an account.
     *
     * - The cooldown is keyed on the submitted identifier (not the account), so an unknown
     *   identifier is throttled exactly like a known one (429 on an immediate repeat).
     * - The request itself never looks the account up nor sends mail: one encrypted queued
     *   job is dispatched for every accepted request (no timing side channel). The job
     *   (SendPasswordResetOtp) resolves the account, applies the account-level cooldown
     *   across identifiers (email/phone), issues the OTP and mails it; unknown identifiers
     *   get no OTP, no mail and no record. Delivery failures stay inside the worker.
     * - Nothing is stored for unknown identifiers beyond the short-lived, hashed
     *   identifier cooldown key.
     *
     * @return int expires_in (configured lifetime)
     *
     * @throws TooManyRequestsHttpException while this identifier's cooldown is active
     */
    public function requestPasswordResetOtp(string $identifier): int
    {
        $this->claimCooldown('otp_cooldown_password_reset_identifier_'.hash('sha256', mb_strtolower(trim($identifier))));

        SendPasswordResetOtp::dispatch($identifier);

        return $this->expiresInSeconds();
    }

    /**
     * Atomically start a resend cooldown, or fail with the typed 429 if one is active.
     */
    protected function claimCooldown(string $key): void
    {
        $minutes = config('mr_ashraf.otp_resend_cooldown_minutes', 2);

        if (! Cache::add($key, true, now()->addMinutes($minutes))) {
            throw new TooManyRequestsHttpException(null, 'يرجى الانتظار قبل طلب رمز تحقق جديد.');
        }
    }

    public function verifyOtp(User $user, string $otp, string $purpose = 'password_reset'): ?string
    {
        $cachedOtp = Cache::get("otp_{$purpose}_{$user->id}");

        if (! $cachedOtp || $cachedOtp !== $otp) {
            return null;
        }

        Cache::forget("otp_{$purpose}_{$user->id}");

        $grantToken = Str::random(60);
        Cache::put("grant_{$purpose}_{$user->id}", $grantToken, now()->addMinutes(10));

        return $grantToken;
    }

    public function consumeGrant(User $user, string $token, string $purpose = 'password_reset'): bool
    {
        $cachedToken = Cache::get("grant_{$purpose}_{$user->id}");

        if ($cachedToken && hash_equals($cachedToken, $token)) {
            Cache::forget("grant_{$purpose}_{$user->id}");

            return true;
        }

        return false;
    }
}
