<?php

namespace Tests;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\MariaDbGate;

abstract class TestCase extends BaseTestCase
{
    /** Verify disposable resources before framework database-refresh traits can write. */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        if (getenv('AUTHV2_INTEGRATION_GUARD') === '1') {
            if (getenv('AUTHV2_SQLITE_MEMORY_VERIFY') === '1') {
                if (! $app->environment('testing') || config('database.default') !== 'sqlite'
                    || config('database.connections.sqlite.database') !== ':memory:'
                    || (string) config('database.connections.sqlite.url') !== ''
                    || config('mail.default') !== 'array' || config('services.fcm.enabled')
                    || (string) config('services.cloudflare_browser_run.token') !== '') {
                    throw new \RuntimeException('SQLite integration gate refused non-isolated resources.');
                }
            } else {
                MariaDbGate::assert();
            }
            Http::preventStrayRequests();
        }

        return $app;
    }

    /**
     * Skip a test that exercises a route intentionally commented out in routes/api.php.
     * The implementation stays built for a future step; remove the call when the route is enabled.
     */
    protected function skipDisabledEndpoint(): void
    {
        $this->markTestSkipped('Endpoint intentionally disabled for future use.');
    }

    /**
     * The plain OTP of the most recent OtpMail for a purpose (requires Mail::fake()).
     * Only the email carries the plain code; the cache stores an HMAC.
     */
    protected function sentOtp(string $purpose = 'password_reset'): string
    {
        $mail = Mail::sent(OtpMail::class, fn (OtpMail $mail) => $mail->purpose === $purpose)->last();

        $this->assertNotNull($mail, "No {$purpose} OTP mail was sent.");

        return $mail->otp;
    }

    /**
     * The cached (hashed) OTP record of an account, or null.
     *
     * @return array<string, mixed>|null
     */
    protected function otpRecord(User|int $user, string $purpose = 'password_reset'): ?array
    {
        $id = $user instanceof User ? $user->id : $user;

        return Cache::get("otp_{$purpose}_{$id}");
    }
}
