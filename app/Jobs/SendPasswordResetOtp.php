<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\OtpService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Forgot Password delivery, dispatched for EVERY accepted request (existing account or not)
 * so the public HTTP request does identical work in both cases: no account lookup, no OTP,
 * no SMTP inside the request (no timing side channel).
 *
 * The worker resolves the account; an unknown identifier ends here (no OTP, no mail, no
 * record). The OTP is issued and mailed together at handle time, so a delivered OTP always
 * has its full configured lifetime. The job never runs after the client countdown
 * (`expires_in` from the request) has ended: retryUntil = dispatch + OTP lifetime, and the
 * worker fails an expired job before running it. The payload (identifier) is encrypted.
 */
class SendPasswordResetOtp implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Delay before retrying a failed delivery, within the retryUntil window. */
    public const RETRY_DELAY_SECONDS = 30;

    public DateTimeInterface $deliverBy;

    public function __construct(public string $identifier)
    {
        $this->deliverBy = now()->addSeconds(app(OtpService::class)->expiresInSeconds());
    }

    public function retryUntil(): DateTimeInterface
    {
        return $this->deliverBy;
    }

    public function handle(OtpService $otpService): void
    {
        $field = filter_var($this->identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = User::where($field, $this->identifier)->first();

        if (! $user) {
            return;
        }

        try {
            $otpService->generateAndSendOtp($user, 'password_reset');
        } catch (TooManyRequestsHttpException) {
            // Account-level cooldown (requested via another identifier): keep the current OTP.
        } catch (Throwable $e) {
            // generateAndSendOtp already invalidated the undelivered OTP; retry while useful.
            report($e);
            $this->release(self::RETRY_DELAY_SECONDS);
        }
    }
}
