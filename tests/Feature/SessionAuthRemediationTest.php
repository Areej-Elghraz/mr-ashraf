<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithAdminSpa;
use Tests\TestCase;

/**
 * G2.5 remediation regressions, kept for Email OTP: F-2 (no unbounded guest sessions), F-3 (per
 * account failed-login budget), F-5 / F-10 (the attempt limit and the single completion hold under
 * racing requests), F-4 (a code is never stored in the session), F-7 / F-6 (production session and
 * mail configuration fail closed).
 */
class SessionAuthRemediationTest extends TestCase
{
    use InteractsWithAdminSpa, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->configureAdminSpa();
        $this->admin = User::factory()->create(['email' => 'admin@test.com']);
    }

    private function passwordStep(array &$device): void
    {
        $this->csrf($device);
        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])
            ->assertOk()->assertJsonPath('data.otp_required', true);
    }

    // ------------------------------------------------------------------ F-1

    public function test_f1_the_password_alone_never_grants_a_session(): void
    {
        $device = $this->device();
        $this->passwordStep($device);

        $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $this->spa($device, 'GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $this->wrongOtp()])
            ->assertUnprocessable()->assertJsonPath('errors.code', 'OTP_INVALID');
        $this->assertSame(0, DB::table('sessions')->whereNotNull('user_id')->count());
    }

    public function test_f1_the_code_goes_only_to_the_account_email(): void
    {
        $device = $this->device();
        $this->passwordStep($device);

        Mail::assertSent(OtpMail::class, 1);
        Mail::assertSent(OtpMail::class, fn ($mail) => $mail->hasTo('admin@test.com') && count($mail->to) === 1 && $mail->cc === [] && $mail->bcc === []);
    }

    // ------------------------------------------------------------------ F-2

    public function test_f2_cookieless_requests_from_the_admin_origin_create_no_session_rows(): void
    {
        foreach (range(1, 10) as $ignored) {
            $device = $this->device();
            $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized();
            $this->spa($device, 'GET', '/api/v1/public/platform/hero')->assertOk();
            $this->spa($device, 'GET', '/api/v1/auth/session')->assertUnauthorized();
            $this->spa($device, 'POST', '/api/v1/auth/session/login')->assertStatus(419);
        }

        $this->assertSame(0, DB::table('sessions')->count());
    }

    public function test_f2_the_spa_endpoints_are_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $device = $this->device();
            $this->spa($device, 'GET', '/api/v1/auth/csrf')->assertOk();
        }

        $device = $this->device();
        $this->spa($device, 'GET', '/api/v1/auth/csrf')->assertStatus(429);
        $this->assertSame(60, DB::table('sessions')->count());
    }

    // ------------------------------------------------------------------ F-3

    public function test_f3_failed_logins_count_per_account_across_identifier_spellings(): void
    {
        config(['mr_ashraf.login_identifier_max_attempts' => 3]);
        $this->admin->forceFill(['phone' => '01000000000'])->save();

        foreach (['admin@test.com', '01000000000', 'admin@test.com'] as $identifier) {
            $device = $this->device();
            $this->csrf($device);
            $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => $identifier, 'password' => 'wrong-password'])->assertUnprocessable();
        }

        // Email and phone are the same account: the budget is shared and now exhausted.
        $device = $this->device();
        $this->csrf($device);
        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => '01000000000', 'password' => 'password'])
            ->assertStatus(429)->assertJsonPath('errors.code', 'LOGIN_LOCKED');
    }

    // ------------------------------------------------------------------ F-5 / F-10

    /** A racing request carries the pending session as it was when it started: replay that row. */
    private function snapshot(array $device): array
    {
        return (array) DB::table('sessions')->where('id', $device['cookie'])->first();
    }

    private function restore(array $row): void
    {
        DB::table('sessions')->where('id', $row['id'])->delete();
        DB::table('sessions')->insert($row);
    }

    public function test_f10_a_pending_login_completes_at_most_once(): void
    {
        $device = $this->device();
        $this->passwordStep($device);
        $code = $this->lastOtp();
        $pendingRow = $this->snapshot($device);
        $racer = $device;

        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $code])->assertOk();

        // The second request of the race: same pending session, the same (now used) code.
        $this->restore($pendingRow);
        $this->spa($racer, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $code])
            ->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
        $this->assertSame(1, DB::table('sessions')->whereNotNull('user_id')->count());
    }

    public function test_f5_the_attempt_limit_holds_for_requests_carrying_a_stale_pending_session(): void
    {
        $device = $this->device();
        $this->passwordStep($device);
        $pendingRow = $this->snapshot($device);
        $wrong = $this->wrongOtp();

        // Five racing requests, each started from the untouched pending session.
        for ($i = 1; $i <= 5; $i++) {
            $this->restore($pendingRow);
            $racer = $device;
            $this->spa($racer, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $wrong])->assertUnprocessable();
        }

        $this->travel(61)->seconds(); // per-IP route limit window
        $this->restore($pendingRow);
        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $this->lastOtp()])
            ->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');
    }
    // ------------------------------------------------------------------ F-4

    public function test_f4_the_code_is_never_stored_in_the_session_even_without_session_encryption(): void
    {
        config(['session.encrypt' => false]);
        $device = $this->device();
        $this->passwordStep($device);
        $code = $this->lastOtp();

        $payload = base64_decode((string) DB::table('sessions')->where('id', $device['cookie'])->value('payload'));
        $this->assertNotSame('', $payload);
        $this->assertStringNotContainsString($code, $payload);
        $this->assertStringNotContainsString('code_hash', $payload);
    }
    // ------------------------------------------------------------------ F-7 / F-6

    public function test_f7_production_refuses_an_unsafe_session_configuration(): void
    {
        $this->app['env'] = 'production';

        foreach ([
            ['session.cookie' => 'mra_admin'],
            ['session.secure' => false],
            ['session.encrypt' => false],
            ['session.driver' => 'file'],
            ['session.domain' => '.mrashraf.test'],
            ['mr_ashraf.admin_session.origins' => ['http://manage8.mrashraf.test']],
        ] as $unsafe) {
            config(['session.driver' => 'database', 'session.cookie' => '__Host-mra_admin', 'session.secure' => true, 'session.encrypt' => true, 'session.domain' => null,
                'mr_ashraf.admin_session.origins' => [$this->spaOrigin]]);
            config($unsafe);
            $device = $this->device(array_key_exists('mr_ashraf.admin_session.origins', $unsafe) ? 'http://manage8.mrashraf.test' : null);

            $this->spa($device, 'GET', '/api/v1/auth/csrf')
                ->assertStatus(503)->assertJsonPath('errors.code', 'SESSION_CONFIG_UNSAFE');
            $this->assertNull($device['cookie'], json_encode($unsafe).' must not start a session');
        }

        $this->artisan('auth:check-session-config')->assertFailed();
    }

    public function test_f7_production_accepts_the_documented_configuration(): void
    {
        $this->app['env'] = 'production';
        config(['session.encrypt' => true, 'session.domain' => null, 'mail.default' => 'smtp']);

        $device = $this->device();
        $this->spa($device, 'GET', '/api/v1/auth/csrf')->assertOk();
        $this->assertNotNull($device['cookie']);
        $this->artisan('auth:check-session-config')->assertSuccessful();
    }

    public function test_f7_the_deploy_check_rejects_a_mailer_that_cannot_deliver_the_otp(): void
    {
        config(['session.encrypt' => true, 'session.domain' => null]);

        foreach (['log', 'array'] as $mailer) {
            config(['mail.default' => $mailer]);
            $this->artisan('auth:check-session-config')->assertFailed();
        }

        config(['mail.default' => 'smtp']);
        $this->artisan('auth:check-session-config')->assertSuccessful();
    }
}
