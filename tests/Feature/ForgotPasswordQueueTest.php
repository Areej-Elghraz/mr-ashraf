<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordResetOtp;
use App\Mail\OtpMail;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Forgot Password delivery is queued and resolved by the worker, so the public request does
 * identical work for existing and unknown identifiers (no timing side channel).
 */
class ForgotPasswordQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        Mail::fake();
        $this->user = User::factory()->create(['email' => 'admin@test.com', 'phone' => '01000000000']);
    }

    private function forgot(string $identifier)
    {
        return $this->postJson('/api/v1/auth/forgot-password', ['identifier' => $identifier]);
    }

    public function test_request_dispatches_the_same_job_and_does_no_delivery_work_for_either_identifier(): void
    {
        Queue::fake();

        $existing = $this->forgot('admin@test.com')->assertOk();
        $unknown = $this->forgot('nobody@test.com')->assertOk();

        $this->assertSame($existing->json(), $unknown->json());
        $this->assertSame(['success' => true, 'message' => 'إذا كان حسابك موجودًا، فقد تم إرسال رمز التحقق.', 'data' => ['expires_in' => 300]], $existing->json());

        Queue::assertPushed(SendPasswordResetOtp::class, 2);
        Queue::assertPushed(SendPasswordResetOtp::class, fn ($job) => $job->identifier === 'admin@test.com');
        Queue::assertPushed(SendPasswordResetOtp::class, fn ($job) => $job->identifier === 'nobody@test.com');

        // Nothing account-specific happened inside the request.
        Mail::assertNothingOutgoing();
        $this->assertFalse(Cache::has("otp_password_reset_{$this->user->id}"));
        $this->assertFalse(Cache::has("otp_cooldown_password_reset_{$this->user->id}"));
    }

    public function test_blocked_repeat_dispatches_nothing_for_either_identifier(): void
    {
        Queue::fake();
        $this->forgot('admin@test.com');
        $this->forgot('nobody@test.com');

        $this->forgot('admin@test.com')->assertStatus(429);
        $this->forgot('nobody@test.com')->assertStatus(429);

        Queue::assertPushed(SendPasswordResetOtp::class, 2);
    }

    public function test_job_for_an_existing_account_issues_the_otp_and_sends_the_mail(): void
    {
        (new SendPasswordResetOtp('admin@test.com'))->handle(app(OtpService::class));

        $otp = Cache::get("otp_password_reset_{$this->user->id}");
        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);
        Mail::assertSent(OtpMail::class, fn (OtpMail $mail) => $mail->hasTo('admin@test.com') && $mail->purpose === 'password_reset' && $mail->otp === $otp);

        // Full lifetime from issue; verifiable through the API.
        $this->travel(299)->seconds();
        $this->postJson('/api/v1/auth/verify-otp', ['identifier' => 'admin@test.com', 'otp' => $otp])->assertOk();
    }

    public function test_job_for_an_unknown_identifier_creates_nothing_and_sends_nothing(): void
    {
        $users = User::count();

        (new SendPasswordResetOtp('nobody@test.com'))->handle(app(OtpService::class));

        Mail::assertNothingOutgoing();
        $this->assertSame($users, User::count());
        $this->assertFalse(Cache::has("otp_password_reset_{$this->user->id}"));
        $this->assertFalse(Cache::has("otp_cooldown_password_reset_{$this->user->id}"));
    }

    public function test_job_keeps_the_account_level_cooldown_across_identifiers(): void
    {
        (new SendPasswordResetOtp('admin@test.com'))->handle(app(OtpService::class));
        $otp = Cache::get("otp_password_reset_{$this->user->id}");

        (new SendPasswordResetOtp('01000000000'))->handle(app(OtpService::class));

        Mail::assertSentCount(1);
        $this->assertSame($otp, Cache::get("otp_password_reset_{$this->user->id}"));
    }

    public function test_delivery_failure_stays_in_the_worker_and_is_retried(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection could not be established with host smtp'));

        $job = (new SendPasswordResetOtp('admin@test.com'))->withFakeQueueInteractions();
        $job->handle(app(OtpService::class));

        $job->assertReleased(SendPasswordResetOtp::RETRY_DELAY_SECONDS);
        $this->assertFalse(Cache::has("otp_password_reset_{$this->user->id}"));
        $this->assertFalse(Cache::has("otp_cooldown_password_reset_{$this->user->id}"));
    }

    public function test_job_is_encrypted_and_never_runs_after_the_otp_lifetime(): void
    {
        config(['queue.default' => 'database']);

        $this->forgot('admin@test.com')->assertOk();

        $job = new SendPasswordResetOtp('admin@test.com');
        $this->assertInstanceOf(ShouldBeEncrypted::class, $job);
        $this->assertSame(now()->addSeconds(300)->getTimestamp(), $job->retryUntil()->getTimestamp());

        // The queued payload does not expose the identifier.
        $payload = DB::table('jobs')->value('payload');
        $this->assertNotNull($payload);
        $this->assertStringNotContainsString('admin@test.com', $payload);

        // A worker that only picks the job up after the lifetime fails it without delivery.
        $this->travel(301)->seconds();
        Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);

        Mail::assertNothingOutgoing();
        $this->assertFalse(Cache::has("otp_password_reset_{$this->user->id}"));
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    public function test_worker_delivers_within_the_lifetime(): void
    {
        config(['queue.default' => 'database']);

        $this->forgot('admin@test.com')->assertOk();
        $this->forgot('nobody@test.com')->assertOk();

        $this->travel(60)->seconds();
        Artisan::call('queue:work', ['--stop-when-empty' => true]);

        Mail::assertSentCount(1);
        Mail::assertSent(OtpMail::class, fn (OtpMail $mail) => $mail->hasTo('admin@test.com'));
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }
}
