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
