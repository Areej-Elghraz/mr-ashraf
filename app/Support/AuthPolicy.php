<?php

namespace App\Support;

/**
 * Canonical authentication / OTP settings (config/mr_ashraf.php), with safe bounds.
 *
 * A missing, non-integer or out-of-range value never weakens a control: non-integers fall
 * back to the default and integers are clamped into [min, max] (e.g. a cooldown of 0 still
 * means 1 minute, a failed-attempt limit of 0 still means 1 attempt).
 */
final class AuthPolicy
{
    public static function otpLifetimeSeconds(): int
    {
        return self::bounded('mr_ashraf.otp_expiration_minutes', 5, 1, 60) * 60;
    }

    public static function resendCooldownSeconds(): int
    {
        return self::bounded('mr_ashraf.otp_resend_cooldown_minutes', 2, 1, 60) * 60;
    }

    public static function maxFailedOtpAttempts(): int
    {
        return self::bounded('mr_ashraf.otp_max_failed_attempts', 5, 1, 20);
    }

    public static function resetGrantLifetimeSeconds(): int
    {
        return self::bounded('mr_ashraf.reset_grant_expiration_minutes', 10, 1, 60) * 60;
    }

    public static function accessTokenLifetimeMinutes(): int
    {
        return self::bounded('mr_ashraf.auth_tokens.access_expiration_minutes', 120, 5, 1440);
    }

    public static function refreshTokenLifetimeDays(): int
    {
        return self::bounded('mr_ashraf.auth_tokens.refresh_expiration_days', 14, 1, 90);
    }

    /** Admin SPA session idle timeout (sliding, genuine activity only). */
    public static function sessionIdleSeconds(bool $remember): int
    {
        return $remember
            ? self::bounded('mr_ashraf.admin_session.remember_idle_minutes', 10080, 5, 43200) * 60
            : self::bounded('mr_ashraf.admin_session.idle_minutes', 30, 1, 1440) * 60;
    }

    /** Admin SPA session absolute lifetime (fixed at full authentication, never extended). */
    public static function sessionAbsoluteSeconds(bool $remember): int
    {
        return $remember
            ? self::bounded('mr_ashraf.admin_session.remember_absolute_minutes', 43200, 60, 129600) * 60
            : self::bounded('mr_ashraf.admin_session.absolute_minutes', 720, 5, 2880) * 60;
    }

    /** Lifetime of a password-verified session waiting for its Email OTP. */
    public static function pendingSessionSeconds(): int
    {
        return self::bounded('mr_ashraf.admin_session.pending_minutes', 5, 1, 15) * 60;
    }

    /** How long a password + Email OTP confirmation counts as "recent" (Logout All). */
    public static function recentAuthSeconds(): int
    {
        return self::bounded('mr_ashraf.admin_session.recent_auth_minutes', 10, 1, 60) * 60;
    }

    /** Session cookie SameSite: only "strict" or "lax"; anything else is "strict". */
    public static function sessionSameSite(): string
    {
        $value = strtolower(trim((string) config('mr_ashraf.admin_session.same_site')));

        return $value === 'lax' ? 'lax' : 'strict';
    }

    /** Wrong Email OTP codes per account (all challenges) within the lockout window before a lockout. */
    public static function loginOtpLockoutFailures(): int
    {
        return self::bounded('mr_ashraf.login_otp.lockout_failures', 10, 3, 50);
    }

    public static function loginOtpLockoutSeconds(): int
    {
        return self::bounded('mr_ashraf.login_otp.lockout_minutes', 15, 1, 1440) * 60;
    }

    /** Re-issues (resend) allowed for one login / step-up challenge. */
    public static function loginOtpMaxResends(): int
    {
        return self::bounded('mr_ashraf.login_otp.max_resends', 5, 0, 20);
    }

    /** Login / step-up codes mailed per account and hour. */
    public static function loginOtpSendsPerHour(): int
    {
        return self::bounded('mr_ashraf.login_otp.sends_per_hour', 6, 2, 60);
    }

    public static function loginIdentifierMaxAttempts(): int
    {
        return self::bounded('mr_ashraf.login_identifier_max_attempts', 10, 3, 100);
    }

    public static function loginIdentifierDecaySeconds(): int
    {
        return self::bounded('mr_ashraf.login_identifier_decay_minutes', 15, 1, 1440) * 60;
    }

    private static function bounded(string $key, int $default, int $min, int $max): int
    {
        $value = config($key);

        if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
            $value = (int) trim($value);
        }

        if (! is_int($value)) {
            return $default;
        }

        return max($min, min($max, $value));
    }
}
