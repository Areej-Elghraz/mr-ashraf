<?php

namespace App\Services;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OtpService
{
    public function generateAndSendOtp(User $user, string $purpose = 'password_reset', ?string $targetEmail = null): void
    {
        $cooldown = config('mr_ashraf.otp_resend_cooldown_minutes', 2);
        if (Cache::has("otp_cooldown_{$purpose}_{$user->id}")) {
            throw new \Exception('Please wait before requesting another OTP.');
        }

        $otp = (string) random_int(100000, 999999);
        $expiration = config('mr_ashraf.otp_expiration_minutes', 5);

        Cache::put("otp_{$purpose}_{$user->id}", $otp, now()->addMinutes($expiration));
        Cache::put("otp_cooldown_{$purpose}_{$user->id}", true, now()->addMinutes($cooldown));

        $email = $targetEmail ?? $user->email;
        Mail::to($email)->send(new OtpMail($otp, $expiration));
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
