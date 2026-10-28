<?php

namespace Tests\Concerns;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\Testing\TestResponse;

/**
 * Email OTP for feature tests: the mailer is faked and the code is read from the mail that was
 * "sent" (the application never returns it). Every Admin login needs a code.
 */
trait InteractsWithAdminOtp
{
    protected function fakeMail(): void
    {
        if (! Mail::getFacadeRoot() instanceof MailFake) {
            Mail::fake();
        }
    }

    /** The code of the most recent OtpMail with this purpose (`login`, `step_up`, ...). */
    protected function lastOtp(string $purpose = 'login'): string
    {
        $this->fakeMail();

        $mail = Mail::sent(OtpMail::class, fn (OtpMail $m) => $m->purpose === $purpose)->last();
        $this->assertNotNull($mail, "No {$purpose} OtpMail was sent.");

        return (string) $mail->otp;
    }

    protected function sentOtpCount(string $purpose = 'login'): int
    {
        $this->fakeMail();

        return Mail::sent(OtpMail::class, fn (OtpMail $m) => $m->purpose === $purpose)->count();
    }

    /** A code that is not the issued one. */
    protected function wrongOtp(string $purpose = 'login'): string
    {
        return $this->lastOtp($purpose) === '000000' ? '111111' : '000000';
    }

    /**
     * Legacy Bearer login: password step (code mailed), then the Email OTP step.
     */
    protected function bearerLogin(User $user, string $identifier, string $password): TestResponse
    {
        $this->fakeMail();

        $token = $this->postJson('/api/v1/auth/login', ['identifier' => $identifier, 'password' => $password])
            ->assertOk()
            ->assertJsonPath('data.otp_required', true)
            ->json('data.otp_token');

        return $this->postJson('/api/v1/auth/login/verify', ['otp_token' => $token, 'code' => $this->lastOtp()]);
    }

    /** Let a test log the same Admin in many times (the hourly send cap has its own test). */
    protected function relaxOtpSendCap(): void
    {
        config(['mr_ashraf.login_otp.sends_per_hour' => 60]);
        RateLimiter::clear('login-otp-send|1');
    }
}
