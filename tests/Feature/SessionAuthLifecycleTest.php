<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAdminSpa;
use Tests\TestCase;

/**
 * Admin SPA session lifecycle: idle (sliding, genuine activity only) and absolute timeouts for
 * both Remember Me modes, multiple devices, Logout / Logout All (recent confirmation), the
 * account epoch, and revocation by every credential change.
 */
class SessionAuthLifecycleTest extends TestCase
{
    use InteractsWithAdminSpa, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAdminSpa();
        $this->freezeSecond();
        $this->admin = User::factory()->create(['email' => 'admin@test.com', 'phone' => '01000000000']);
        $this->relaxOtpSendCap();
    }

    private function active(array &$device): void
    {
        $this->spa($device, 'GET', '/api/v1/admin/products')->assertOk();
    }

    private function expired(array &$device, string $code = 'SESSION_EXPIRED'): void
    {
        $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized()->assertJsonPath('errors.code', $code);
        // The session is destroyed server-side: it never comes back.
        $this->spa($device, 'GET', '/api/v1/auth/session')->assertUnauthorized()->assertJsonPath('errors.code', 'UNAUTHENTICATED');
    }

    public function test_remember_off_idle_timeout_is_thirty_minutes(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        $this->travel(29 * 60 + 59)->seconds();
        $this->active($device);

        $this->travel(30 * 60)->seconds();
        $this->expired($device);
    }

    public function test_remember_off_absolute_lifetime_is_twelve_hours_despite_activity(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        for ($minutes = 20; $minutes < 12 * 60; $minutes += 20) {
            $this->travel(20)->minutes();
            $this->active($device);
        }

        $this->travel(20)->minutes();
        $this->expired($device);
    }

    public function test_remember_on_idle_timeout_is_seven_days(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin, remember: true);

        $this->travel(7 * 86400 - 1)->seconds();
        $this->active($device);

        // Each genuine request moves the cookie expiry with the idle window.
        $this->assertSame(now()->getTimestamp() + 7 * 86400, $this->sessionCookie($device['last'])->getExpiresTime());

        $this->travel(7 * 86400)->seconds();
        $this->expired($device);
    }

    public function test_remember_on_absolute_lifetime_is_thirty_days_despite_activity(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin, remember: true);
        $absoluteEnd = now()->getTimestamp() + 30 * 86400;

        for ($day = 6; $day < 30; $day += 6) {
            $this->travel(6)->days();
            $this->active($device);
        }

        // Never past the absolute end, even right after activity.
        $this->assertSame(min(now()->getTimestamp() + 7 * 86400, $absoluteEnd), $this->sessionCookie($device['last'])->getExpiresTime());

        $this->travel(6)->days();
        $this->expired($device);
    }

    public function test_passive_and_failed_requests_never_extend_the_idle_timeout(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        $this->travel(20)->minutes();
        $this->spa($device, 'GET', '/api/v1/auth/session')->assertOk();
        $this->spa($device, 'GET', '/api/v1/admin/products', [], ['X-Passive-Request' => '1'])->assertOk();
        $this->spa($device, 'GET', '/api/v1/admin/products/999999')->assertNotFound();
        $this->spa($device, 'POST', '/api/v1/admin/categories', [])->assertUnprocessable();

        $this->travel(10)->minutes();
        $this->expired($device);
    }

    public function test_genuine_activity_slides_the_idle_window(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        foreach (range(1, 5) as $ignored) {
            $this->travel(25)->minutes();
            $this->active($device);
        }

        $this->spa($device, 'GET', '/api/v1/auth/session')->assertOk()
            ->assertJsonPath('data.session.idle_expires_at', now()->addMinutes(30)->toIso8601ZuluString());
    }

    public function test_multiple_devices_and_logout_of_the_current_device_only(): void
    {
        [$laptop, $phone, $tablet] = [$this->device(), $this->device(), $this->device()];
        $this->spaLogin($laptop, $this->admin);
        $this->spaLogin($phone, $this->admin, remember: true);
        $this->spaLogin($tablet, $this->admin);
        $this->assertSame(3, DB::table('sessions')->where('user_id', $this->admin->id)->count());

        $this->spa($phone, 'POST', '/api/v1/auth/session/logout')->assertOk();

        $this->spa($phone, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $this->active($laptop);
        $this->active($tablet);
        $this->assertSame(2, DB::table('sessions')->where('user_id', $this->admin->id)->count());
        // users.remember_token (shared by every device in Laravel's remember-me) is untouched.
        $this->assertSame($this->admin->getRememberToken(), $this->admin->fresh()->getRememberToken());
    }

    public function test_logout_is_idempotent_and_gives_a_fresh_csrf_token(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);
        $before = $device['csrf'];

        $this->spa($device, 'POST', '/api/v1/auth/session/logout')->assertOk();
        $this->assertNotSame($before, $device['csrf']);
        $this->spa($device, 'POST', '/api/v1/auth/session/logout')->assertOk();
    }

    public function test_logout_all_needs_a_recent_password_and_email_otp_confirmation(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        $this->travel(11)->minutes();
        $this->spa($device, 'POST', '/api/v1/auth/session/logout-all')
            ->assertForbidden()->assertJsonPath('errors.code', 'RECENT_AUTH_REQUIRED');

        // No step-up code was requested yet.
        $this->spa($device, 'POST', '/api/v1/auth/session/confirm', ['password' => 'password', 'code' => '000000'])
            ->assertUnprocessable()->assertJsonPath('errors.code', 'OTP_INVALID');

        $this->spa($device, 'POST', '/api/v1/auth/session/confirm/otp')
            ->assertOk()
            ->assertJsonPath('data.masked_email', 'a***@test.com')
            ->assertJsonPath('data.otp_expires_in', 300)
            ->assertJsonPath('data.resend_after_seconds', 120);
        $code = $this->lastOtp('step_up');

        // A wrong password is checked first and never burns the code's attempts.
        $this->spa($device, 'POST', '/api/v1/auth/session/confirm', ['password' => 'wrong-password', 'code' => $code])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->spa($device, 'POST', '/api/v1/auth/session/confirm', ['password' => 'password', 'code' => $this->wrongOtp('step_up')])
            ->assertUnprocessable()->assertJsonPath('errors.code', 'OTP_INVALID');
        $this->spa($device, 'POST', '/api/v1/auth/session/confirm', ['password' => 'password', 'code' => $code])
            ->assertOk()->assertJsonPath('data.confirmed_for_seconds', 600);

        $this->spa($device, 'POST', '/api/v1/auth/session/logout-all')->assertOk();
    }

    public function test_a_still_recent_confirmation_is_reused_and_a_used_step_up_code_is_dead(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        // Login itself counts as a recent password + Email OTP confirmation (10 minutes).
        $this->travel(9)->minutes();
        $this->active($device);
        $this->spa($device, 'POST', '/api/v1/auth/session/logout-all')->assertOk();

        $other = $this->device();
        $this->spaLogin($other, $this->admin);
        $this->spa($other, 'POST', '/api/v1/auth/session/confirm/otp')->assertOk();
        $code = $this->lastOtp('step_up');
        $this->spa($other, 'POST', '/api/v1/auth/session/confirm', ['password' => 'password', 'code' => $code])->assertOk();
        $this->spa($other, 'POST', '/api/v1/auth/session/confirm', ['password' => 'password', 'code' => $code])
            ->assertUnprocessable()->assertJsonPath('errors.code', 'OTP_INVALID');
    }

    public function test_the_step_up_code_is_bound_to_its_own_session_and_cooldown(): void
    {
        [$laptop, $phone] = [$this->device(), $this->device()];
        $this->spaLogin($laptop, $this->admin);
        $this->spaLogin($phone, $this->admin);

        $this->spa($laptop, 'POST', '/api/v1/auth/session/confirm/otp')->assertOk();
        $laptopCode = $this->lastOtp('step_up');
        $this->spa($laptop, 'POST', '/api/v1/auth/session/confirm/otp')
            ->assertStatus(429)->assertJsonPath('errors.code', 'OTP_RESEND_COOLDOWN');

        // The phone's session has no challenge of its own: the laptop's code is useless there.
        $this->spa($phone, 'POST', '/api/v1/auth/session/confirm', ['password' => 'password', 'code' => $laptopCode])
            ->assertUnprocessable()->assertJsonPath('errors.code', 'OTP_INVALID');
        $this->spa($laptop, 'POST', '/api/v1/auth/session/confirm', ['password' => 'password', 'code' => $laptopCode])->assertOk();
    }

    public function test_logout_all_revokes_every_session_and_token_including_the_current_one(): void
    {
        [$laptop, $phone] = [$this->device(), $this->device()];
        $this->spaLogin($laptop, $this->admin);
        $this->spaLogin($phone, $this->admin, remember: true);
        $token = $this->admin->createToken('admin_access', ['access'])->plainTextToken;
        $oldLaptopCookie = $laptop['cookie'];

        $this->spa($laptop, 'POST', '/api/v1/auth/session/logout-all')->assertOk();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->admin->id)->count());
        $this->assertSame(0, $this->admin->tokens()->count());
        $this->spa($laptop, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $this->spa($phone, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $replay = ['cookie' => $oldLaptopCookie, 'csrf' => null, 'origin' => $this->spaOrigin, 'last' => null];
        $this->spa($replay, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/admin/products')->assertUnauthorized();
    }

    public function test_a_session_row_written_back_after_revocation_is_still_rejected(): void
    {
        [$laptop, $phone] = [$this->device(), $this->device()];
        $this->spaLogin($laptop, $this->admin);
        $this->spaLogin($phone, $this->admin);
        $phoneRow = (array) DB::table('sessions')->where('user_id', $this->admin->id)->orderByDesc('last_activity')->orderByDesc('id')->get()
            ->first(fn ($row) => $row->id === $phone['cookie']);
        $this->assertNotEmpty($phoneRow);

        $this->spa($laptop, 'POST', '/api/v1/auth/session/logout-all')->assertOk();

        // A request that was already in flight saves its (old) session again.
        DB::table('sessions')->insert($phoneRow);

        $this->spa($phone, 'GET', '/api/v1/admin/products')->assertUnauthorized()->assertJsonPath('errors.code', 'SESSION_REVOKED');
    }

    public function test_password_change_through_the_session_revokes_everything(): void
    {
        [$laptop, $phone] = [$this->device(), $this->device()];
        $this->spaLogin($laptop, $this->admin);
        $this->spaLogin($phone, $this->admin);

        $this->spa($laptop, 'POST', '/api/v1/auth/change-password', [
            'current_password' => 'password', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
        ])->assertOk();

        $this->spa($laptop, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $this->spa($phone, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->admin->id)->count());
    }

    public function test_password_reset_revokes_every_session(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'admin@test.com'])->assertOk();
        $otp = $this->lastOtp('password_reset');
        $grant = $this->postJson('/api/v1/auth/verify-otp', ['identifier' => 'admin@test.com', 'otp' => $otp])->assertOk()->json('data.token');
        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => 'admin@test.com', 'token' => $grant, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
        ])->assertOk();

        $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized();

        // The reset never signs anyone in: the new password still needs the Email OTP.
        $fresh = $this->device();
        $this->csrf($fresh);
        $this->spa($fresh, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'new-password-1'])
            ->assertOk()->assertJsonPath('data.otp_required', true);
        $this->spa($fresh, 'GET', '/api/v1/admin/products')->assertUnauthorized();
    }

    public function test_confirmed_email_and_phone_changes_revoke_every_session(): void
    {
        foreach ([['change-email', ['new_email' => 'new@test.com', 'new_email_confirmation' => 'new@test.com'], 'change_email'],
            ['change-phone', ['new_phone' => '01011111111', 'new_phone_confirmation' => '01011111111'], 'change_phone']] as [$path, $data, $purpose]) {
            [$laptop, $phone] = [$this->device(), $this->device()];
            $this->spaLogin($laptop, $this->admin->fresh());
            $this->spaLogin($phone, $this->admin->fresh());

            $this->spa($laptop, 'POST', "/api/v1/auth/{$path}", ['current_password' => 'password'] + $data)->assertOk();
            $otp = $this->lastOtp($purpose);
            $this->spa($laptop, 'POST', "/api/v1/auth/{$path}/verify", ['otp' => $otp])->assertOk()
                ->assertJsonPath('data.reauthentication_required', true);

            $this->spa($laptop, 'GET', '/api/v1/admin/products')->assertUnauthorized();
            $this->spa($phone, 'GET', '/api/v1/admin/products')->assertUnauthorized();
            $this->travel(3)->minutes();
        }
    }

    public function test_identifier_lockout_across_ips(): void
    {
        config(['mr_ashraf.login_identifier_max_attempts' => 3]);

        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            $device = $this->device();
            $this->withServerVariables(['REMOTE_ADDR' => $ip]);
            $this->csrf($device);
            $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'wrong-password'])->assertUnprocessable();
        }

        $device = $this->device();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.4']);
        $this->csrf($device);
        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])
            ->assertStatus(429)->assertJsonPath('errors.code', 'LOGIN_LOCKED');
    }

    public function test_the_prune_command_removes_only_unusable_rows(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin, remember: true);
        $now = now()->getTimestamp();
        DB::table('sessions')->insert([
            ['id' => 'old-admin', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => $now - 7 * 86400 - 1],
            ['id' => 'old-guest', 'user_id' => null, 'payload' => '', 'last_activity' => $now - 3601],
            ['id' => 'new-guest', 'user_id' => null, 'payload' => '', 'last_activity' => $now - 60],
        ]);

        $this->artisan('auth:prune-sessions')->assertSuccessful();

        $this->assertEqualsCanonicalizing([$device['cookie'], 'new-guest'], DB::table('sessions')->pluck('id')->all());
        $this->active($device);
    }

    public function test_the_prune_command_removes_only_long_expired_challenges(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);
        $row = DB::table('admin_login_challenges')->first();
        $old = (array) $row;
        unset($old['id']);
        DB::table('admin_login_challenges')->insert([
            [...$old, 'purpose' => 'step_up', 'binding_hash' => str_repeat('a', 64), 'expires_at' => now()->subDays(2)],
            [...$old, 'purpose' => 'step_up', 'binding_hash' => str_repeat('b', 64), 'expires_at' => now()->subHours(2)],
        ]);

        $this->artisan('auth:prune-sessions')->assertSuccessful();

        $this->assertEqualsCanonicalizing([$row->binding_hash, str_repeat('b', 64)], DB::table('admin_login_challenges')->pluck('binding_hash')->all());
    }

    public function test_the_revoke_command_signs_out_every_device_and_kills_pending_logins(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);
        $pending = $this->device();
        $this->csrf($pending);
        $this->spa($pending, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])->assertOk();
        $code = $this->lastOtp();

        $this->artisan('auth:revoke-all-access', ['identifier' => 'nobody@test.com', '--force' => true])->assertFailed();
        $this->artisan('auth:revoke-all-access', ['identifier' => 'admin@test.com', '--force' => true])->assertSuccessful();

        $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized();
        $this->spa($pending, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $code])
            ->assertUnauthorized()->assertJsonPath('errors.code', 'LOGIN_CHALLENGE_INVALID');

        // The password and the email are untouched: a new login with a new code still works.
        $fresh = $this->device();
        $this->spaLogin($fresh, $this->admin);
        $this->active($fresh);
    }
}
