<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use App\Services\AuthService;
use App\Support\Auth\AdminSessionConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAdminSpa;
use Tests\TestCase;

/**
 * Admin SPA session: CSRF, origin validation, the password step, the mandatory Email OTP (issue,
 * verify, resend, limits, delivery failure), session-id / CSRF regeneration and the session
 * cookie attributes.
 */
class SessionAuthLoginTest extends TestCase
{
    use InteractsWithAdminSpa, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->configureAdminSpa();
        $this->admin = User::factory()->create(['email' => 'admin@test.com', 'phone' => '01000000000']);
    }

    private function passwordStep(array &$device, string $identifier = 'admin@test.com'): TestResponse
    {
        $this->csrf($device);

        return $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => $identifier, 'password' => 'password']);
    }

    public function test_session_endpoints_accept_only_the_exact_admin_origin(): void
    {
        foreach (['https://mrashraf.test', 'http://manage8.mrashraf.test', 'https://manage8.mrashraf.test.evil.test', 'https://evil.test'] as $origin) {
            $device = $this->device($origin);
            $this->spa($device, 'GET', '/api/v1/auth/csrf')
                ->assertForbidden()
                ->assertJsonPath('errors.code', 'ORIGIN_NOT_ALLOWED');
            $this->assertNull($device['cookie'], "{$origin} must not get a session cookie");
        }

        // No Origin at all (e.g. a server-side client) is not the SPA either.
        $this->getJson('/api/v1/auth/csrf')->assertForbidden()->assertJsonPath('errors.code', 'ORIGIN_NOT_ALLOWED');
    }

    public function test_the_feature_switch_hides_the_session_endpoints(): void
    {
        config(['mr_ashraf.admin_session.enabled' => false, 'sanctum.stateful' => []]);
        $device = $this->device();

        $this->spa($device, 'GET', '/api/v1/auth/csrf')->assertNotFound();
        $this->assertNull($device['cookie']);
    }

    public function test_login_requires_the_csrf_token(): void
    {
        $device = $this->device();

        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])
            ->assertStatus(419)
            ->assertJsonPath('errors.code', 'CSRF_TOKEN_MISMATCH');

        $this->csrf($device);
        $device['csrf'] = 'not-the-token';
        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])
            ->assertStatus(419);
        Mail::assertNothingSent();
    }

    public function test_wrong_credentials_create_no_session_and_send_no_code(): void
    {
        $device = $this->device();
        $this->csrf($device);

        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifier');
        // An unknown identifier answers exactly the same.
        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'nobody@test.com', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifier');

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('admin_login_challenges')->count());
        $this->spa($device, 'GET', '/api/v1/auth/session')->assertUnauthorized()->assertJsonPath('errors.code', 'UNAUTHENTICATED');
        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => '123456'])
            ->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
    }

    public function test_login_mails_a_code_to_the_account_email_and_never_returns_it(): void
    {
        $device = $this->device();

        $response = $this->passwordStep($device, '01000000000')
            ->assertOk()
            ->assertJsonPath('data.otp_required', true)
            ->assertJsonPath('data.masked_email', 'a***@test.com')
            ->assertJsonPath('data.otp_expires_in', 300)
            ->assertJsonPath('data.resend_after_seconds', 120)
            ->assertJsonPath('data.pending_expires_in', 300);

        Mail::assertSent(OtpMail::class, fn (OtpMail $m) => $m->hasTo('admin@test.com') && $m->purpose === 'login' && preg_match('/^\d{6}$/', $m->otp) === 1);
        $this->assertStringNotContainsString($this->lastOtp(), $response->getContent());
        $this->assertStringNotContainsString($this->lastOtp(), json_encode($device['last']->headers->all()));
    }

    public function test_the_code_is_stored_only_as_a_hash_bound_to_the_pending_login(): void
    {
        $device = $this->device();
        $this->passwordStep($device)->assertOk();
        $code = $this->lastOtp();

        $row = DB::table('admin_login_challenges')->first();
        $this->assertSame('login', $row->purpose);
        $this->assertSame(64, strlen($row->code_hash));
        $this->assertNotSame($code, $row->code_hash);
        $this->assertStringNotContainsString($code, json_encode((array) $row));
        $this->assertSame(hash_hmac('sha256', "login-otp|login|{$this->admin->id}|{$row->binding_hash}|{$code}", config('app.key')), $row->code_hash);
    }

    public function test_otp_login_regenerates_the_session_id_and_csrf_token_twice(): void
    {
        $device = $this->device();
        $this->csrf($device);
        [$guestCookie, $guestCsrf] = [$device['cookie'], $device['csrf']];

        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.otp_required', true);
        $this->assertNotSame($guestCookie, $device['cookie']);
        $this->assertNotSame($guestCsrf, $device['csrf']);
        [$pendingCookie, $pendingCsrf] = [$device['cookie'], $device['csrf']];

        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $this->lastOtp()])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'admin@test.com')
            ->assertJsonPath('data.session.remember', false)
            ->assertJsonPath('data.session.idle_timeout_seconds', 1800);
        $this->assertNotSame($pendingCookie, $device['cookie']);
        $this->assertNotSame($pendingCsrf, $device['csrf']);

        // The old session id and the old CSRF token are both dead.
        $old = ['cookie' => $pendingCookie, 'csrf' => $device['csrf'], 'origin' => $this->spaOrigin, 'last' => null];
        $this->spa($old, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $stale = $device;
        $stale['csrf'] = $pendingCsrf;
        $this->spa($stale, 'POST', '/api/v1/auth/session/logout')->assertStatus(419);

        $this->spa($device, 'GET', '/api/v1/admin/products')->assertOk();
        $this->spa($device, 'GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.user.email', 'admin@test.com');
        $this->assertSame($this->admin->id, DB::table('sessions')->where('user_id', $this->admin->id)->value('user_id'));
    }

    public function test_a_pending_otp_session_is_not_authenticated_anywhere(): void
    {
        $device = $this->device();
        $this->passwordStep($device)->assertOk();

        $this->spa($device, 'GET', '/api/v1/auth/session')
            ->assertUnauthorized()
            ->assertJsonPath('errors.code', 'OTP_REQUIRED')
            ->assertJsonPath('errors.masked_email', 'a***@test.com');
        $this->assertEqualsWithDelta(300, $device['last']->json('errors.otp_expires_in'), 2);
        $this->spa($device, 'GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $this->spa($device, 'POST', '/api/v1/admin/categories', ['name' => 'x'])->assertUnauthorized();
        $this->spa($device, 'POST', '/api/v1/auth/session/logout-all')->assertUnauthorized();
        $this->spa($device, 'POST', '/api/v1/auth/session/confirm/otp')->assertUnauthorized();
        $this->spa($device, 'POST', '/api/v1/auth/change-password', ['current_password' => 'password', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])->assertUnauthorized();
        $this->assertSame(0, DB::table('sessions')->whereNotNull('user_id')->count());
    }

    public function test_wrong_codes_are_rejected_and_the_pending_login_dies_after_the_limit(): void
    {
        $device = $this->device();
        $this->passwordStep($device)->assertOk();
        $wrong = $this->wrongOtp();

        for ($i = 1; $i <= 5; $i++) {
            $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $wrong])
                ->assertUnprocessable()->assertJsonPath('errors.code', 'OTP_INVALID');
        }

        // Even the right code no longer works (after the per-IP route limit resets): the
        // password step must be repeated.
        $this->travel(61)->seconds();
        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $this->lastOtp()])
            ->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
        $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized();
    }

    public function test_the_pending_login_expires_after_five_minutes(): void
    {
        $device = $this->device();
        $this->passwordStep($device)->assertOk()->assertJsonPath('data.pending_expires_in', 300);

        $this->travel(301)->seconds();

        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $this->lastOtp()])
            ->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
    }

    public function test_an_expired_code_is_rejected_like_a_wrong_one(): void
    {
        $device = $this->device();
        $this->passwordStep($device)->assertOk();
        $code = $this->lastOtp();

        // Keep the pending login open with a resend; the CODE alone then expires.
        $this->travel(121)->seconds();
        $this->spa($device, 'POST', '/api/v1/auth/session/otp/resend')->assertOk();
        $fresh = $this->lastOtp();
        $this->travel(299)->seconds();
        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $fresh])->assertOk();

        // And a code past its 5 minutes inside a still-open pending login (longer pending window):
        config(['mr_ashraf.admin_session.pending_minutes' => 15]);
        $other = $this->device();
        $this->passwordStep($other)->assertOk();
        $expiring = $this->lastOtp();
        $this->travel(301)->seconds();
        $this->spa($other, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $expiring])
            ->assertUnprocessable()->assertJsonPath('errors.code', 'OTP_INVALID');
        $this->assertNotSame('', $code);
    }

    public function test_a_code_is_single_use_and_bound_to_its_own_pending_login(): void
    {
        $this->relaxOtpSendCap();
        $a = $this->device();
        $b = $this->device();
        $this->passwordStep($a)->assertOk();
        $codeA = $this->lastOtp();
        $this->passwordStep($b)->assertOk();
        $codeB = $this->lastOtp();

        // A code issued for the other pending login never verifies.
        $this->assertNotSame($codeA, $codeB);
        $this->spa($a, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $codeB])->assertUnprocessable();
        $this->spa($a, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $codeA])->assertOk();
        $this->spa($b, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $codeA])->assertUnprocessable();
        $this->spa($b, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $codeB])->assertOk();

        // Used: replaying it on a new pending login of the same account does not work either.
        $c = $this->device();
        $this->passwordStep($c)->assertOk();
        $this->spa($c, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $codeA])->assertUnprocessable();
    }

    public function test_the_code_must_be_six_digits(): void
    {
        $device = $this->device();
        $this->passwordStep($device)->assertOk();

        foreach (['12345', '1234567', 'abcdef', '12 456', ''] as $code) {
            $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $code])->assertUnprocessable()->assertJsonValidationErrors('code');
        }
    }

    public function test_resend_replaces_the_code_after_the_cooldown_and_the_old_code_stops_working(): void
    {
        $device = $this->device();
        $this->passwordStep($device)->assertOk();
        $first = $this->lastOtp();

        $this->spa($device, 'POST', '/api/v1/auth/session/otp/resend')
            ->assertStatus(429)
            ->assertJsonPath('errors.code', 'OTP_RESEND_COOLDOWN')
            ->assertJsonPath('errors.retry_after_seconds', 120);
        $this->assertSame(1, $this->sentOtpCount());
        $this->assertSame($first, $this->lastOtp());

        $this->travel(121)->seconds();
        $this->spa($device, 'POST', '/api/v1/auth/session/otp/resend')
            ->assertOk()
            ->assertJsonPath('data.otp_expires_in', 300)
            ->assertJsonPath('data.resend_after_seconds', 120);
        $second = $this->lastOtp();
        $this->assertSame(2, $this->sentOtpCount());
        $this->assertSame(1, DB::table('admin_login_challenges')->count());

        if ($first !== $second) {
            $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $first])->assertUnprocessable();
        }
        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $second])->assertOk();
    }

    public function test_resend_is_capped_per_challenge(): void
    {
        $this->relaxOtpSendCap();
        $device = $this->device();
        $this->passwordStep($device)->assertOk();

        for ($i = 1; $i <= 5; $i++) {
            $this->travel(121)->seconds();
            $this->spa($device, 'POST', '/api/v1/auth/session/otp/resend')->assertOk();
        }

        $this->travel(121)->seconds();
        $this->spa($device, 'POST', '/api/v1/auth/session/otp/resend')
            ->assertStatus(429)->assertJsonPath('errors.code', 'OTP_RESEND_LIMIT');
        $this->assertSame(6, $this->sentOtpCount());
    }

    public function test_the_hourly_send_cap_limits_repeated_logins(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $device = $this->device();
            $this->passwordStep($device)->assertOk();
            $this->travel(13)->seconds();
        }

        $device = $this->device();
        $this->passwordStep($device)->assertStatus(429)->assertJsonPath('errors.code', 'OTP_SEND_LIMIT');
        $this->assertSame(6, $this->sentOtpCount());
    }

    public function test_wrong_codes_lock_the_account_across_challenges(): void
    {
        $this->relaxOtpSendCap();
        config(['mr_ashraf.login_otp.lockout_failures' => 4]);

        foreach ([1, 2] as $round) {
            $device = $this->device();
            $this->passwordStep($device)->assertOk();
            foreach ([1, 2] as $try) {
                $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $this->wrongOtp()]);
            }
            $this->travel(61)->seconds();
        }

        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $this->lastOtp()])
            ->assertStatus(429)->assertJsonPath('errors.code', 'OTP_LOCKED');
    }

    public function test_a_revoked_account_kills_the_pending_login(): void
    {
        $device = $this->device();
        $this->passwordStep($device)->assertOk();
        $code = $this->lastOtp();

        app(AuthService::class)->revokeAllAccess($this->admin);

        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $code])
            ->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
    }

    public function test_delivery_failure_is_safe_and_grants_nothing(): void
    {
        $device = $this->device();
        $this->csrf($device);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP boom password=secret'));

        $response = $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])
            ->assertStatus(503)
            ->assertJsonPath('errors.code', 'OTP_DELIVERY_FAILED');
        $this->assertStringNotContainsString('SMTP', $response->getContent());
        $this->assertStringNotContainsString('secret', $response->getContent());

        // Nothing grants access; the failed code is dead and does not block an immediate retry.
        $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $row = DB::table('admin_login_challenges')->first();
        $this->assertNull($row->last_sent_at);
        $this->assertLessThanOrEqual(now()->getTimestamp(), strtotime($row->expires_at.' UTC'));
    }

    public function test_a_delivery_failure_logs_only_the_challenge_id_and_the_exception_class(): void
    {
        Log::spy();
        $device = $this->device();
        $this->csrf($device);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP boom password=secret'));

        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])->assertStatus(503);

        Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context = []) {
            return $message === 'auth.otp_delivery_failed'
                && array_keys($context) === ['challenge', 'purpose', 'exception']
                && $context['exception'] === \RuntimeException::class
                && ! str_contains(json_encode($context), 'secret');
        })->once();
    }

    public function test_no_bypass_in_production_when_the_mailer_cannot_deliver(): void
    {
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        $device = $this->device();

        $this->passwordStep($device)->assertStatus(503);
        $this->assertSame(0, DB::table('admin_login_challenges')->count());
        $this->assertNotNull(AdminSessionConfig::mailProblem());
        $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized();
    }

    public function test_session_cookie_attributes_without_remember_me(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        $cookie = $this->sessionCookie($device['last']);
        $this->assertSame('__Host-mra_admin', $cookie->getName());
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/', $cookie->getPath());
        $this->assertNull($cookie->getDomain());
        $this->assertSame(0, $cookie->getExpiresTime(), 'Remember Me OFF: a browser-session cookie');
        // No readable CSRF cookie and no Laravel remember-me cookie.
        foreach ($device['last']->headers->getCookies() as $other) {
            $this->assertNotSame('XSRF-TOKEN', $other->getName());
            $this->assertStringStartsNotWith('remember_', $other->getName());
        }
    }

    public function test_session_cookie_expiry_with_remember_me(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin, remember: true);

        $cookie = $this->sessionCookie($device['last']);
        $this->assertSame(now()->getTimestamp() + 7 * 86400, $cookie->getExpiresTime());
        $this->spa($device, 'GET', '/api/v1/auth/session')->assertOk()
            ->assertJsonPath('data.session.remember', true)
            ->assertJsonPath('data.session.idle_timeout_seconds', 7 * 86400);
    }

    public function test_the_session_cookie_samesite_follows_configuration(): void
    {
        config(['mr_ashraf.admin_session.same_site' => 'lax']);
        $device = $this->device();
        $this->csrf($device);
        $this->assertSame('lax', $this->sessionCookie($device['last'])->getSameSite());

        config(['mr_ashraf.admin_session.same_site' => 'none']);
        $device = $this->device();
        $this->csrf($device);
        $this->assertSame('strict', $this->sessionCookie($device['last'])->getSameSite(), 'Only strict or lax are possible.');
    }
}
