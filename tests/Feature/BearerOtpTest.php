<?php

namespace Tests\Feature;

use App\Exceptions\AuthFlowException;
use App\Models\User;
use App\Services\AuthService;
use App\Services\LoginOtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithAdminOtp;
use Tests\TestCase;

/**
 * Legacy Bearer login (temporary compatibility) cannot bypass the Email OTP: the password step
 * yields a challenge only (the code is mailed), tokens are issued after a valid code, and tokens
 * issued before MFA became mandatory are revoked by migration.
 */
class BearerOtpTest extends TestCase
{
    use InteractsWithAdminOtp, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->relaxOtpSendCap();
        $this->admin = User::factory()->create(['email' => 'admin@test.com', 'password' => Hash::make('secret123')]);
    }

    private function passwordStep(): string
    {
        return $this->postJson('/api/v1/auth/login', ['identifier' => 'admin@test.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('data.otp_required', true)
            ->assertJsonPath('data.otp_token_expires_in', 300)
            ->assertJsonPath('data.otp_expires_in', 300)
            ->assertJsonPath('data.resend_after_seconds', 120)
            ->assertJsonPath('data.masked_email', 'a***@test.com')
            ->assertJsonMissingPath('data.access_token')
            ->json('data.otp_token');
    }

    private function verify(string $token, string $code)
    {
        return $this->postJson('/api/v1/auth/login/verify', ['otp_token' => $token, 'code' => $code]);
    }

    public function test_the_password_alone_never_issues_tokens_and_the_code_is_not_returned(): void
    {
        $response = $this->postJson('/api/v1/auth/login', ['identifier' => 'admin@test.com', 'password' => 'secret123'])->assertOk();

        $this->assertSame(0, $this->admin->tokens()->count());
        $this->assertStringNotContainsString($this->lastOtp(), $response->getContent());
        $this->assertSame(64, strlen(DB::table('admin_login_challenges')->value('code_hash')));
    }

    public function test_wrong_or_unknown_credentials_send_nothing(): void
    {
        $this->postJson('/api/v1/auth/login', ['identifier' => 'admin@test.com', 'password' => 'wrong-pass'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['identifier' => 'nobody@test.com', 'password' => 'wrong-pass'])->assertUnprocessable();

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('admin_login_challenges')->count());
    }

    public function test_a_valid_code_completes_the_login_with_the_former_token_response(): void
    {
        $old = $this->admin->createToken('old', ['access'])->plainTextToken;
        $challenge = $this->passwordStep();

        $data = $this->verify($challenge, $this->lastOtp())
            ->assertOk()
            ->assertJsonStructure(['data' => ['access_token', 'remember_token', 'user' => ['id', 'email']]])
            ->json('data');

        $this->assertSame(2, $this->admin->tokens()->count(), 'Single Bearer session: the old token is revoked.');
        $this->withToken($data['access_token'])->getJson('/api/v1/admin/products')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($old)->getJson('/api/v1/admin/products')->assertUnauthorized();
    }

    public function test_a_challenge_is_single_use(): void
    {
        $challenge = $this->passwordStep();
        $code = $this->lastOtp();

        $this->verify($challenge, $code)->assertOk();
        $this->verify($challenge, $code)->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
    }

    public function test_a_code_is_bound_to_its_challenge_token(): void
    {
        $first = $this->passwordStep();
        $firstCode = $this->lastOtp();
        $second = $this->passwordStep();
        $secondCode = $this->lastOtp();

        $this->verify($second, $firstCode)->assertUnprocessable()->assertJsonPath('errors.code', 'OTP_INVALID');
        $this->verify($first, $firstCode)->assertOk();
        $this->verify($second, $secondCode)->assertOk();
        $this->verify('unknown-token', $secondCode)->assertUnauthorized();
    }

    public function test_wrong_codes_kill_the_challenge(): void
    {
        $challenge = $this->passwordStep();
        $wrong = $this->wrongOtp();

        for ($i = 0; $i < 5; $i++) {
            $this->verify($challenge, $wrong)->assertUnprocessable()->assertJsonPath('errors.code', 'OTP_INVALID');
        }

        $this->verify($challenge, $this->lastOtp())->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
        $this->assertSame(0, $this->admin->tokens()->count());
    }

    public function test_the_challenge_expires_and_dies_with_an_account_revocation(): void
    {
        $challenge = $this->passwordStep();
        $code = $this->lastOtp();
        $this->travel(301)->seconds();
        $this->verify($challenge, $code)->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');

        $challenge = $this->passwordStep();
        $code = $this->lastOtp();
        app(AuthService::class)->revokeAllAccess($this->admin);
        $this->verify($challenge, $code)->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
    }

    public function test_the_code_must_be_six_digits_and_the_token_is_required(): void
    {
        $challenge = $this->passwordStep();

        $this->verify($challenge, '12345')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->verify($challenge, 'abcdef')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/auth/login/verify', ['code' => '123456'])->assertUnprocessable()->assertJsonValidationErrors('otp_token');
    }

    public function test_resend_replaces_the_code_after_the_cooldown(): void
    {
        $challenge = $this->passwordStep();
        $first = $this->lastOtp();

        $this->postJson('/api/v1/auth/login/resend', ['otp_token' => $challenge])
            ->assertStatus(429)->assertJsonPath('errors.code', 'OTP_RESEND_COOLDOWN');

        $this->travel(121)->seconds();
        $this->postJson('/api/v1/auth/login/resend', ['otp_token' => $challenge])
            ->assertOk()->assertJsonPath('data.otp_expires_in', 300)->assertJsonPath('data.resend_after_seconds', 120);
        $second = $this->lastOtp();

        if ($first !== $second) {
            $this->verify($challenge, $first)->assertUnprocessable();
        }
        $this->verify($challenge, $second)->assertOk();
        $this->postJson('/api/v1/auth/login/resend', ['otp_token' => 'unknown'])->assertUnauthorized();
    }

    public function test_an_expired_challenge_cannot_be_resent_or_issue_tokens(): void
    {
        $this->freezeSecond();
        $challenge = $this->passwordStep();
        $before = (array) DB::table('admin_login_challenges')->sole();
        $this->travel(300)->seconds();

        $this->postJson('/api/v1/auth/login/resend', ['otp_token' => $challenge])
            ->assertUnauthorized()->assertJsonPath('success', false)
            ->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
        $this->verify($challenge, $this->lastOtp())
            ->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');

        $this->assertSame($before, (array) DB::table('admin_login_challenges')->sole());
        $this->assertSame(1, $this->sentOtpCount());
        $this->assertSame(0, $this->admin->tokens()->count());
        $fresh = $this->passwordStep();
        $this->verify($fresh, $this->lastOtp())->assertOk();
    }

    public function test_expiry_is_rechecked_under_the_resend_lock(): void
    {
        $challenge = $this->passwordStep();
        $service = app(LoginOtpService::class);
        $user = $service->userForBinding($service::BEARER, $challenge);
        $this->assertNotNull($user);
        $this->travel(301)->seconds();

        try {
            $service->issue($user, $service::BEARER, $challenge);
            $this->fail('An expired challenge was reissued.');
        } catch (AuthFlowException $exception) {
            $this->assertSame(401, $exception->getStatusCode());
            $this->assertSame('LOGIN_CHALLENGE_INVALID', $exception->errorCode);
        }

        $this->assertSame(1, $this->sentOtpCount());
    }

    public function test_valid_challenge_resends_keep_the_cooldown_and_resend_cap(): void
    {
        $this->freezeSecond();
        config(['mr_ashraf.login_otp.max_resends' => 1]);
        $challenge = $this->passwordStep();

        $this->postJson('/api/v1/auth/login/resend', ['otp_token' => $challenge])
            ->assertStatus(429)->assertHeader('Retry-After', '120')
            ->assertJsonPath('errors.code', 'OTP_RESEND_COOLDOWN')
            ->assertJsonPath('errors.retry_after_seconds', 120);
        $this->travel(120)->seconds();
        $this->postJson('/api/v1/auth/login/resend', ['otp_token' => $challenge])
            ->assertOk()->assertJsonPath('data.otp_expires_in', 300);
        $this->travel(120)->seconds();
        $limited = $this->postJson('/api/v1/auth/login/resend', ['otp_token' => $challenge])
            ->assertStatus(429)->assertJsonPath('errors.code', 'OTP_RESEND_LIMIT');
        $limited->assertHeader('Retry-After', (string) $limited->json('errors.retry_after_seconds'));
        $this->assertSame(2, $this->sentOtpCount());
        $this->verify($challenge, $this->lastOtp())->assertOk();
    }

    public function test_delivery_failure_is_safe_and_issues_nothing(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP boom password=secret'));

        $response = $this->postJson('/api/v1/auth/login', ['identifier' => 'admin@test.com', 'password' => 'secret123'])
            ->assertStatus(503)->assertJsonPath('errors.code', 'OTP_DELIVERY_FAILED');

        $this->assertStringNotContainsString('SMTP', $response->getContent());
        $this->assertSame(0, $this->admin->tokens()->count());
    }

    public function test_the_migration_revokes_tokens_issued_before_mfa(): void
    {
        $this->admin->createToken('admin_access', ['access']);
        $this->admin->createToken('admin_remember', ['refresh']);

        $migration = require database_path('migrations/2026_10_26_000001_revoke_pre_mfa_admin_tokens.php');
        $migration->up();

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_tokens_from_the_otp_login_still_refresh(): void
    {
        $tokens = $this->verify($this->passwordStep(), $this->lastOtp())->json('data');

        $this->withToken($tokens['remember_token'])->postJson('/api/v1/auth/refresh')->assertOk()->assertJsonStructure(['data' => ['access_token', 'remember_token']]);
    }
}
