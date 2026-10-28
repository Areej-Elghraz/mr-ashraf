<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuthService;
use App\Services\OtpService;
use App\Support\AuthPolicy;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithAdminOtp;
use Tests\TestCase;

/**
 * A1 logout revocation, A2 enumeration-safe verify-otp, per-code failed-attempt limit, HMAC
 * storage, single-use OTP / grant consumption, single-session login / refresh, remaining-
 * seconds timers and bounded auth configuration.
 */
class AuthHardeningTest extends TestCase
{
    use InteractsWithAdminOtp, RefreshDatabase;

    private const INVALID_OTP = 'رمز التحقق غير صحيح أو منتهي الصلاحية.';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->freezeSecond();
        // Per-IP route throttles are covered elsewhere; these tests target account-level controls.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->user = User::factory()->create([
            'email' => 'admin@test.com',
            'phone' => '01000000000',
            'password' => Hash::make('secret123'),
        ]);
    }

    private function login(): array
    {
        return $this->bearerLogin($this->user, 'admin@test.com', 'secret123')
            ->assertOk()->json('data');
    }

    private function forgot(string $identifier = 'admin@test.com')
    {
        return $this->postJson('/api/v1/auth/forgot-password', ['identifier' => $identifier]);
    }

    private function verify(string $otp, string $identifier = 'admin@test.com')
    {
        return $this->postJson('/api/v1/auth/verify-otp', ['identifier' => $identifier, 'otp' => $otp]);
    }

    private function reset(string $token, string $password = 'new-password-1')
    {
        return $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => 'admin@test.com', 'token' => $token,
            'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    private function wrongOtp(string $otp): string
    {
        return $otp === '000000' ? '111111' : '000000';
    }

    // ------------------------------------------------------------------ A1 logout

    public function test_logout_revokes_both_the_access_and_the_refresh_token(): void
    {
        $tokens = $this->login();

        $this->withToken($tokens['access_token'])->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'تم تسجيل الخروج بنجاح.', 'data' => []]);

        $this->assertSame(0, $this->user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($tokens['remember_token'])->postJson('/api/v1/auth/refresh')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($tokens['access_token'])->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    // ------------------------------------------------------------------ A2 enumeration

    public function test_verify_otp_errors_are_identical_for_unknown_and_known_accounts(): void
    {
        $this->forgot()->assertOk();
        $wrong = $this->wrongOtp($this->sentOtp());

        $unknown = $this->verify('123456', 'nobody@test.com');
        $known = $this->verify($wrong);

        $this->assertSame(400, $unknown->status());
        $this->assertSame([$unknown->status(), $unknown->json()], [$known->status(), $known->json()]);
        $this->assertSame(['success' => false, 'message' => self::INVALID_OTP, 'errors' => []], $unknown->json());
    }

    // ------------------------------------------------------------------ failed-attempt limit

    public function test_five_failed_attempts_invalidate_the_issued_code_with_the_same_response(): void
    {
        $this->forgot()->assertOk();
        $otp = $this->sentOtp();
        $wrong = $this->wrongOtp($otp);

        for ($i = 0; $i < 5; $i++) {
            $this->verify($wrong)->assertStatus(400)->assertJsonPath('message', self::INVALID_OTP);
        }

        // The correct code no longer works, and the response is indistinguishable.
        $this->verify($otp)->assertStatus(400)->assertExactJson(['success' => false, 'message' => self::INVALID_OTP, 'errors' => []]);
        $this->assertNull($this->otpRecord($this->user));
    }

    public function test_four_failed_attempts_still_allow_the_correct_code(): void
    {
        $this->forgot()->assertOk();
        $otp = $this->sentOtp();

        for ($i = 0; $i < 4; $i++) {
            $this->verify($this->wrongOtp($otp))->assertStatus(400);
        }

        $this->assertSame(4, $this->otpRecord($this->user)['failed_attempts']);
        $this->verify($otp)->assertOk();
    }

    public function test_a_resent_code_starts_with_a_fresh_attempt_counter(): void
    {
        $this->forgot()->assertOk();
        $first = $this->sentOtp();

        for ($i = 0; $i < 5; $i++) {
            $this->verify($this->wrongOtp($first))->assertStatus(400);
        }

        // Resend only after the (unchanged) cooldown.
        $this->forgot()->assertStatus(429);
        $this->travel(120)->seconds();
        $this->forgot()->assertOk();
        $second = $this->sentOtp();

        $this->assertSame(0, $this->otpRecord($this->user)['failed_attempts']);
        $this->verify($second)->assertOk();
    }

    public function test_failed_attempt_limit_also_protects_change_email_verification(): void
    {
        $token = $this->login()['access_token'];
        $this->withToken($token)->postJson('/api/v1/auth/change-email', [
            'current_password' => 'secret123', 'new_email' => 'new@test.com', 'new_email_confirmation' => 'new@test.com',
        ])->assertOk();
        $otp = $this->sentOtp('change_email');

        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)->postJson('/api/v1/auth/change-email/verify', ['otp' => $this->wrongOtp($otp)])->assertStatus(400);
        }

        $this->withToken($token)->postJson('/api/v1/auth/change-email/verify', ['otp' => $otp])
            ->assertStatus(400)->assertJsonPath('message', self::INVALID_OTP);
        $this->assertSame('admin@test.com', $this->user->fresh()->email);
    }

    // ------------------------------------------------------------------ HMAC storage

    public function test_only_hmacs_are_stored_for_otps_and_grants(): void
    {
        $this->forgot()->assertOk();
        $otp = $this->sentOtp();

        $record = $this->otpRecord($this->user);
        $this->assertSame(['hash', 'expires_at', 'failed_attempts', 'context'], array_keys($record));
        $this->assertSame(64, strlen($record['hash']));
        $this->assertStringNotContainsString($otp, serialize($record));

        $grant = $this->verify($otp)->assertOk()->json('data.token');
        $grantRecord = Cache::get("grant_password_reset_{$this->user->id}");
        $this->assertStringNotContainsString($grant, serialize($grantRecord));
        $this->assertNotSame(hash('sha256', $grant), $grantRecord['hash']);
    }

    public function test_plain_text_codes_issued_before_the_deploy_are_rejected(): void
    {
        Cache::put("otp_password_reset_{$this->user->id}", '123456', now()->addMinutes(5));
        $this->verify('123456')->assertStatus(400)->assertJsonPath('message', self::INVALID_OTP);

        Cache::put("grant_password_reset_{$this->user->id}", $legacy = Str::random(60), now()->addMinutes(10));
        $this->reset($legacy)->assertStatus(400);
        $this->assertTrue(Hash::check('secret123', $this->user->fresh()->password));
    }

    public function test_hmac_is_keyed_with_app_key(): void
    {
        app(OtpService::class)->putOtp($this->user, 'password_reset', '123456');

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->verify('123456')->assertStatus(400);
    }

    // ------------------------------------------------------------------ single use / replay

    public function test_an_otp_and_a_grant_can_each_be_consumed_only_once(): void
    {
        $this->forgot()->assertOk();
        $otp = $this->sentOtp();

        $grant = $this->verify($otp)->assertOk()->json('data.token');
        $this->verify($otp)->assertStatus(400)->assertJsonPath('message', self::INVALID_OTP);

        $this->reset($grant, 'first-password-1')->assertOk();
        $this->reset($grant, 'second-password-2')
            ->assertStatus(400)
            ->assertJsonPath('message', 'رمز استعادة كلمة المرور غير صحيح أو منتهي الصلاحية.');

        $this->assertTrue(Hash::check('first-password-1', $this->user->fresh()->password));
    }

    public function test_password_reset_revokes_the_session_so_a_later_refresh_is_rejected(): void
    {
        $tokens = $this->login();

        $this->forgot()->assertOk();
        $grant = $this->verify($this->sentOtp())->json('data.token');
        $this->reset($grant)->assertOk();

        $this->assertSame(0, $this->user->tokens()->count());
        $this->withToken($tokens['remember_token'])->postJson('/api/v1/auth/refresh')->assertUnauthorized();
        $this->assertSame(0, $this->user->tokens()->count());
    }

    // ------------------------------------------------------------------ login / refresh single session

    public function test_refresh_rotates_once_and_a_replayed_refresh_token_is_rejected(): void
    {
        $tokens = $this->login();

        $this->withToken($tokens['remember_token'])->postJson('/api/v1/auth/refresh')
            ->assertOk()
            ->assertJsonStructure(['data' => ['access_token', 'remember_token', 'user']]);
        $this->assertSame(2, $this->user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($tokens['remember_token'])->postJson('/api/v1/auth/refresh')->assertUnauthorized();
        $this->assertSame(2, $this->user->tokens()->count());
    }

    public function test_refresh_with_a_token_revoked_after_authentication_mints_nothing(): void
    {
        $refresh = $this->user->createToken('admin_remember', ['refresh']);
        $refresh->accessToken->delete(); // revoked between authentication and the service call

        $this->expectException(AuthenticationException::class);

        try {
            app(AuthService::class)->refresh($this->user, $refresh->accessToken->id);
        } finally {
            $this->assertSame(0, $this->user->tokens()->count());
        }
    }

    public function test_consecutive_logins_leave_exactly_one_session(): void
    {
        $first = $this->login();
        $second = $this->login();

        $this->assertSame(2, $this->user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($first['access_token'])->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($second['access_token'])->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_token_lifetimes_keep_their_defaults_and_follow_configuration(): void
    {
        $this->login();
        $this->assertSame(now()->addHours(2)->getTimestamp(), $this->user->tokens()->where('name', 'admin_access')->first()->expires_at->getTimestamp());
        $this->assertSame(now()->addDays(14)->getTimestamp(), $this->user->tokens()->where('name', 'admin_remember')->first()->expires_at->getTimestamp());

        config(['mr_ashraf.auth_tokens.access_expiration_minutes' => 30, 'mr_ashraf.auth_tokens.refresh_expiration_days' => 7]);
        $this->login();
        $this->assertSame(now()->addMinutes(30)->getTimestamp(), $this->user->tokens()->where('name', 'admin_access')->first()->expires_at->getTimestamp());
        $this->assertSame(now()->addDays(7)->getTimestamp(), $this->user->tokens()->where('name', 'admin_remember')->first()->expires_at->getTimestamp());
    }

    // ------------------------------------------------------------------ timers

    public function test_verify_otp_returns_the_actual_reset_grant_lifetime_and_the_grant_expires_then(): void
    {
        $this->forgot()->assertOk();
        $grant = $this->verify($this->sentOtp())
            ->assertOk()
            ->assertJsonPath('data.reset_grant_expires_in_seconds', 600)
            ->json('data.token');

        $this->travel(600)->seconds();
        $this->reset($grant)->assertStatus(400);
    }

    public function test_grant_is_still_valid_one_second_before_expiry(): void
    {
        config(['mr_ashraf.reset_grant_expiration_minutes' => 3]);
        $this->forgot()->assertOk();
        $grant = $this->verify($this->sentOtp())->assertJsonPath('data.reset_grant_expires_in_seconds', 180)->json('data.token');

        $this->travel(179)->seconds();
        $this->reset($grant)->assertOk();
    }

    public function test_retry_after_seconds_counts_down_and_never_goes_negative(): void
    {
        $this->forgot()->assertOk()->assertJsonPath('data.resend_after_seconds', 120);

        $this->forgot()->assertStatus(429)->assertJsonPath('errors.retry_after_seconds', 120);
        $this->travel(45)->seconds();
        $this->forgot()->assertStatus(429)->assertJsonPath('errors.retry_after_seconds', 75);
        $this->travel(74)->seconds();
        $this->forgot()->assertStatus(429)->assertJsonPath('errors.retry_after_seconds', 1);
        $this->travel(1)->seconds();
        $this->forgot()->assertOk()->assertJsonPath('data.resend_after_seconds', 120);
    }

    public function test_change_email_timers_are_the_actual_remaining_values(): void
    {
        $token = $this->login()['access_token'];
        $initiate = fn (string $email) => $this->withToken($token)->postJson('/api/v1/auth/change-email', [
            'current_password' => 'secret123', 'new_email' => $email, 'new_email_confirmation' => $email,
        ]);

        $initiate('first@test.com')->assertOk()
            ->assertJsonPath('data.expires_in', 300)
            ->assertJsonPath('data.otp_expires_in_seconds', 300)
            ->assertJsonPath('data.resend_after_seconds', 120);

        $this->travel(50)->seconds();
        $initiate('second@test.com')->assertStatus(429)->assertJsonPath('errors.retry_after_seconds', 70);

        $service = app(OtpService::class);
        $this->assertSame(250, $service->otpRemainingSeconds($this->user, 'change_email'));
        $this->assertSame(70, $service->resendAfterSeconds($this->user, 'change_email'));

        $this->travel(400)->seconds();
        $this->assertSame(0, $service->otpRemainingSeconds($this->user, 'change_email'));
        $this->assertSame(0, $service->resendAfterSeconds($this->user, 'change_email'));
    }

    public function test_forgot_password_timers_reveal_nothing_about_the_account(): void
    {
        $known = $this->forgot('admin@test.com');
        $unknown = $this->forgot('nobody@test.com');

        $this->assertSame($known->json(), $unknown->json());
        $this->assertSame(['expires_in', 'resend_after_seconds'], array_keys($known->json('data')));

        $this->travel(30)->seconds();
        $this->assertSame($this->forgot('admin@test.com')->json(), $this->forgot('nobody@test.com')->json());
    }

    // ------------------------------------------------------------------ issuance / verification coordination

    public function test_a_verified_change_code_applies_the_target_it_was_issued_for(): void
    {
        $token = $this->login()['access_token'];
        $this->withToken($token)->postJson('/api/v1/auth/change-email', [
            'current_password' => 'secret123', 'new_email' => 'first@test.com', 'new_email_confirmation' => 'first@test.com',
        ])->assertOk();
        $otp = $this->sentOtp('change_email');

        // A concurrent request left a different pending target behind.
        Cache::put("pending_email_{$this->user->id}", 'other@test.com', now()->addMinutes(10));

        $this->withToken($token)->postJson('/api/v1/auth/change-email/verify', ['otp' => $otp])->assertOk();
        $this->assertSame('first@test.com', $this->user->fresh()->email);
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_a_resend_invalidates_the_previous_code(): void
    {
        $this->forgot()->assertOk();
        $first = $this->sentOtp();

        $this->travel(120)->seconds();
        $this->forgot()->assertOk();
        $second = $this->sentOtp();

        if ($first !== $second) {
            $this->verify($first)->assertStatus(400);
        }
        $this->verify($second)->assertOk();
    }

    // ------------------------------------------------------------------ configuration

    public function test_auth_configuration_defaults(): void
    {
        $this->assertSame(300, AuthPolicy::otpLifetimeSeconds());
        $this->assertSame(120, AuthPolicy::resendCooldownSeconds());
        $this->assertSame(5, AuthPolicy::maxFailedOtpAttempts());
        $this->assertSame(600, AuthPolicy::resetGrantLifetimeSeconds());
        $this->assertSame(120, AuthPolicy::accessTokenLifetimeMinutes());
        $this->assertSame(14, AuthPolicy::refreshTokenLifetimeDays());
    }

    public function test_invalid_configuration_cannot_disable_a_control(): void
    {
        config([
            'mr_ashraf.otp_resend_cooldown_minutes' => 0,
            'mr_ashraf.otp_max_failed_attempts' => -3,
            'mr_ashraf.otp_expiration_minutes' => 'abc',
            'mr_ashraf.reset_grant_expiration_minutes' => 100000,
            'mr_ashraf.auth_tokens.access_expiration_minutes' => null,
            'mr_ashraf.auth_tokens.refresh_expiration_days' => '30',
        ]);

        $this->assertSame(60, AuthPolicy::resendCooldownSeconds());     // clamped to 1 minute
        $this->assertSame(1, AuthPolicy::maxFailedOtpAttempts());        // clamped to 1
        $this->assertSame(300, AuthPolicy::otpLifetimeSeconds());        // non-integer => default
        $this->assertSame(3600, AuthPolicy::resetGrantLifetimeSeconds()); // clamped to 60 minutes
        $this->assertSame(120, AuthPolicy::accessTokenLifetimeMinutes()); // missing => default
        $this->assertSame(30, AuthPolicy::refreshTokenLifetimeDays());   // numeric string accepted
    }

    public function test_configured_failed_attempt_limit_is_applied(): void
    {
        config(['mr_ashraf.otp_max_failed_attempts' => 2]);
        $this->forgot()->assertOk();
        $otp = $this->sentOtp();

        $this->verify($this->wrongOtp($otp))->assertStatus(400);
        $this->verify($this->wrongOtp($otp))->assertStatus(400);
        $this->verify($otp)->assertStatus(400);
    }
}
