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
 * no SMTP before the response (no timing side channel).
 *
 * V1 runs it synchronously AFTER the response, in the same PHP process (Bus::dispatchAfterResponse
 * from OtpService::requestPasswordResetOtp): no queue worker is needed. It resolves the account;
 * an unknown identifier ends here (no OTP, no mail, no record). The OTP is issued and mailed
 * together, so a delivered OTP has its full configured lifetime. A delivery failure is
 * reported (logged) and its own OTP and cooldown were already released; release() is a no-op
 * when run synchronously.
 *
 * The queue contracts (encrypted payload, retryUntil = dispatch + OTP lifetime, retry delay)
 * stay so the job remains safe if it is ever pushed to a real queue again.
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
