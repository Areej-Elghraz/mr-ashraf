<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Every OTP send/resend returns the server-authoritative remaining lifetime (`expires_in`,
 * seconds) taken from the configured expiration; verification/cooldown are unchanged.
 */
class OtpCountdownTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->freezeSecond();

        // A non-default lifetime proves the configured value is used (not a hardcoded 300).
        config(['mr_ashraf.otp_expiration_minutes' => 7, 'mr_ashraf.otp_resend_cooldown_minutes' => 2]);

        $this->user = User::factory()->create([
            'email' => 'admin@test.com',
            'phone' => '01000000000',
            'password' => Hash::make('secret123'),
        ]);
        $token = $this->user->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function forgot(string $identifier = 'admin@test.com')
    {
        return $this->postJson('/api/v1/auth/forgot-password', ['identifier' => $identifier]);
    }

    private function changeEmail(string $email = 'new@test.com')
    {
        return $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-email', [
            'current_password' => 'secret123',
            'new_email' => $email,
            'new_email_confirmation' => $email,
        ]);
    }

    private function changePhone(string $phone = '01111111111')
    {
        return $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-phone', [
            'current_password' => 'secret123',
            'new_phone' => $phone,
            'new_phone_confirmation' => $phone,
        ]);
    }

    private function verifyReset(string $otp)
    {
        return $this->postJson('/api/v1/auth/verify-otp', ['identifier' => 'admin@test.com', 'otp' => $otp]);
    }

    public function test_forgot_password_returns_expires_in_and_otp_expires_exactly_then(): void
    {
        $this->forgot()
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'إذا كان حسابك موجودًا، فقد تم إرسال رمز التحقق.',
                'data' => ['expires_in' => 420, 'resend_after_seconds' => 120],
            ]);

        $otp = $this->sentOtp();
        Mail::assertSent(OtpMail::class, fn (OtpMail $mail) => $mail->hasTo('admin@test.com')
            && $mail->purpose === 'password_reset' && $mail->expiration === 7);

        // Still valid one second before expiry...
        $this->travel(419)->seconds();
        $this->assertNotNull($this->otpRecord($this->user));

        // ...expired at expires_in.
        $this->travel(1)->seconds();
        $this->verifyReset($otp)
            ->assertStatus(400)
            ->assertJson(['success' => false, 'message' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.']);
    }

    public function test_forgot_password_for_unknown_account_has_the_same_body(): void
    {
        $known = $this->forgot()->assertOk()->json();
        $unknown = $this->forgot('nobody@test.com')->assertOk()->json();

        $this->assertSame($known, $unknown);
        Mail::assertSentCount(1);
    }

    public function test_forgot_password_is_indistinguishable_for_existing_and_unknown_accounts(): void
    {
        // Isolate the OTP cooldown from the per-IP route throttle (identical for every identifier).
        $this->withoutMiddleware(ThrottleRequests::class);
        $observe = fn ($response) => [$response->status(), $response->json()];

        // A / B: first request.
        $a = $observe($this->forgot('admin@test.com'));
        $b = $observe($this->forgot('nobody@test.com'));
        $this->assertSame([200, ['success' => true, 'message' => 'إذا كان حسابك موجودًا، فقد تم إرسال رمز التحقق.', 'data' => ['expires_in' => 420, 'resend_after_seconds' => 120]]], $a);
        $this->assertSame($a, $b);

        // C / D: immediate repeat.
        $c = $observe($this->forgot('admin@test.com'));
        $d = $observe($this->forgot('nobody@test.com'));
        $this->assertSame([429, ['success' => false, 'message' => 'يرجى الانتظار قبل طلب رمز تحقق جديد.', 'errors' => ['retry_after_seconds' => 120]]], $c);
        $this->assertSame($c, $d);

        // Case/whitespace variants of the same identifier share the cooldown for both.
        $this->assertSame($c, $observe($this->forgot('ADMIN@test.com')));
        $this->assertSame($c, $observe($this->forgot('NOBODY@test.com')));

        // After the cooldown both behave like a first request again.
        $this->travel(120)->seconds();
        $this->assertSame($a, $observe($this->forgot('admin@test.com')));
        $this->assertSame($a, $observe($this->forgot('nobody@test.com')));

        // Mail only ever went to the real account (twice: t0 and after the cooldown).
        Mail::assertSentCount(2);
        Mail::assertSent(OtpMail::class, fn (OtpMail $mail) => $mail->hasTo('admin@test.com'));
        Mail::assertNotSent(OtpMail::class, fn (OtpMail $mail) => $mail->hasTo('nobody@test.com'));
    }

    public function test_forgot_password_keeps_account_level_cooldown_across_identifiers(): void
    {
        $this->forgot('admin@test.com')->assertOk();
        $otp = $this->sentOtp();
        $record = $this->otpRecord($this->user);

        // Same account via phone inside the cooldown: answered like any first request,
        // but no second mail and the current OTP (and its expiry) is kept.
        $this->forgot('01000000000')->assertOk()->assertJsonPath('data.expires_in', 420)->assertJsonPath('data.resend_after_seconds', 120);
        Mail::assertSentCount(1);
        $this->assertSame($record, $this->otpRecord($this->user));

        $this->travel(419)->seconds();
        $this->verifyReset($otp)->assertOk();
    }

    public function test_forgot_password_delivery_failure_is_not_observable(): void
    {
        $unknown = $this->forgot('nobody@test.com')->json();

        Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection could not be established with host smtp'));
        $this->forgot('admin@test.com')->assertOk();
        $this->assertSame($unknown, $this->forgot('admin2@test.com')->json());

        // The undelivered OTP is not left valid; the account can retry after the identifier cooldown.
        $this->assertFalse(Cache::has("otp_password_reset_{$this->user->id}"));
        $this->assertFalse(Cache::has("otp_cooldown_password_reset_{$this->user->id}"));
    }

    public function test_resend_during_cooldown_is_429_in_arabic_and_keeps_the_current_otp(): void
    {
        $this->forgot()->assertOk();
        $record = $this->otpRecord($this->user);

        $this->travel(60)->seconds();

        // retry_after_seconds is the ACTUAL remaining identifier cooldown (120 - 60).
        $this->forgot()
            ->assertStatus(429)
            ->assertExactJson(['success' => false, 'message' => 'يرجى الانتظار قبل طلب رمز تحقق جديد.', 'errors' => ['retry_after_seconds' => 60]]);

        $this->assertSame($record, $this->otpRecord($this->user));
        Mail::assertSentCount(1);
    }

    public function test_resend_after_cooldown_issues_a_new_otp_with_a_fresh_full_lifetime(): void
    {
        $this->forgot()->assertOk();
        $first = $this->sentOtp();

        $this->travel(150)->seconds(); // cooldown (120 s) elapsed
        $this->forgot()->assertOk()->assertJsonPath('data.expires_in', 420);
        $second = $this->sentOtp();

        // Past the FIRST OTP's original expiry (420 s), inside the resent one's lifetime.
        $this->travel(400)->seconds();
        if ($first !== $second) {
            $this->verifyReset($first)->assertStatus(400);
        }
        $this->verifyReset($second)->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_change_email_returns_expires_in_and_sends_to_the_new_email(): void
    {
        $response = $this->changeEmail()
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'تم إرسال رمز التحقق.',
                'data' => ['verification_required' => true, 'expires_in' => 420, 'otp_expires_in_seconds' => 420, 'resend_after_seconds' => 120],
            ]);

        $otp = $this->sentOtp('change_email');
        $this->assertStringNotContainsString($otp, $response->getContent());
        Mail::assertSent(OtpMail::class, fn (OtpMail $mail) => $mail->hasTo('new@test.com') && $mail->purpose === 'change_email');

        $this->travel(420)->seconds();
        $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-email/verify', ['otp' => $otp])
            ->assertStatus(400)
            ->assertJson(['message' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.']);
        $this->assertSame('admin@test.com', $this->user->fresh()->email);
    }

    public function test_change_phone_returns_expires_in_and_sends_to_the_current_email(): void
    {
        $this->changePhone()
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'تم إرسال رمز التحقق.',
                'data' => ['verification_required' => true, 'expires_in' => 420, 'otp_expires_in_seconds' => 420, 'resend_after_seconds' => 120],
            ]);

        Mail::assertSent(OtpMail::class, fn (OtpMail $mail) => $mail->hasTo('admin@test.com') && $mail->purpose === 'change_phone');

        $otp = $this->sentOtp('change_phone');
        $this->travel(419)->seconds();
        $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-phone/verify', ['otp' => $otp])->assertOk();
        $this->assertSame('01111111111', $this->user->fresh()->phone);
    }

    public function test_change_email_cooldown_is_429_in_arabic(): void
    {
        $this->changeEmail()->assertOk();

        $this->changeEmail('other@test.com')
            ->assertStatus(429)
            ->assertJson(['success' => false, 'message' => 'يرجى الانتظار قبل طلب رمز تحقق جديد.']);
    }

    public function test_blocked_second_change_email_keeps_the_first_pending_change_and_otp(): void
    {
        $this->changeEmail('first@test.com')->assertOk();
        $otp = $this->sentOtp('change_email');
        $record = $this->otpRecord($this->user, 'change_email');

        $this->travel(60)->seconds();
        $this->changeEmail('second@test.com')
            ->assertStatus(429)
            ->assertExactJson(['success' => false, 'message' => 'يرجى الانتظار قبل طلب رمز تحقق جديد.', 'errors' => ['retry_after_seconds' => 60]]);

        // Nothing about the first request changed: target, OTP, expiry, cooldown.
        $this->assertSame('first@test.com', Cache::get("pending_email_{$this->user->id}"));
        $this->assertSame($record, $this->otpRecord($this->user, 'change_email'));
        Mail::assertSentCount(1);

        // Cooldown was not restarted: 120 s after the FIRST request a new one is allowed again...
        $this->travel(59)->seconds();
        $this->assertTrue(Cache::has("otp_cooldown_change_email_{$this->user->id}"));
        $this->travel(1)->seconds();
        $this->assertFalse(Cache::has("otp_cooldown_change_email_{$this->user->id}"));

        // ...and the OTP expiry was not restarted: it still dies 420 s after the first request.
        $this->travel(419 - 120)->seconds();
        $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-email/verify', ['otp' => $otp])
            ->assertOk()
            ->assertJsonPath('data.reauthentication_required', true);
        $this->assertSame('first@test.com', $this->user->fresh()->email);
    }

    public function test_change_email_otp_expiry_is_not_restarted_by_a_blocked_request(): void
    {
        $this->changeEmail('first@test.com')->assertOk();
        $otp = $this->sentOtp('change_email');

        $this->travel(60)->seconds();
        $this->changeEmail('second@test.com')->assertStatus(429);

        $this->travel(360)->seconds(); // 420 s after the first request
        $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-email/verify', ['otp' => $otp])->assertStatus(400);
        $this->assertSame('admin@test.com', $this->user->fresh()->email);
    }

    public function test_blocked_second_change_phone_keeps_the_first_pending_change_and_otp(): void
    {
        $this->changePhone('01111111111')->assertOk();
        $otp = $this->sentOtp('change_phone');
        $record = $this->otpRecord($this->user, 'change_phone');

        $this->travel(30)->seconds();
        $this->changePhone('01222222222')
            ->assertStatus(429)
            ->assertJsonPath('message', 'يرجى الانتظار قبل طلب رمز تحقق جديد.')
            ->assertJsonPath('errors.retry_after_seconds', 90);

        $this->assertSame('01111111111', Cache::get("pending_phone_{$this->user->id}"));
        $this->assertSame($record, $this->otpRecord($this->user, 'change_phone'));
        Mail::assertSentCount(1);

        $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-phone/verify', ['otp' => $otp])->assertOk();
        $this->assertSame('01111111111', $this->user->fresh()->phone);
    }

    public function test_otps_are_purpose_isolated(): void
    {
        $this->changePhone()->assertOk();
        $otp = $this->sentOtp('change_phone');

        $this->verifyReset($otp)->assertStatus(400);
        $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-email/verify', ['otp' => $otp])->assertStatus(400);
    }

    public function test_mail_failure_is_not_reported_as_cooldown_and_leaves_no_valid_otp(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection could not be established with host smtp'));

        $this->changeEmail()
            ->assertStatus(500)
            ->assertExactJson(['success' => false, 'message' => 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.', 'errors' => []]);

        $this->assertFalse(Cache::has("otp_change_email_{$this->user->id}"));
        $this->assertFalse(Cache::has("otp_cooldown_change_email_{$this->user->id}"));
        $this->assertFalse(Cache::has("pending_email_{$this->user->id}"));
    }
}
