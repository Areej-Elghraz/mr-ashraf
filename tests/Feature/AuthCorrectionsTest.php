<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordResetOtp;
use App\Models\User;
use App\Services\OtpService;
use App\Support\AuthPolicy;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Final corrections: own-cooldown release on OTP storage / queue dispatch failure, the
 * exhausted-code check, and malformed auth env values falling back to their defaults.
 */
class AuthCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC_500 = ['success' => false, 'message' => 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.', 'errors' => []];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->freezeSecond();
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->user = User::factory()->create([
            'email' => 'admin@test.com',
            'phone' => '01000000000',
            'password' => Hash::make('secret123'),
        ]);
    }

    private function changeEmail(string $token)
    {
        return $this->withToken($token)->postJson('/api/v1/auth/change-email', [
            'current_password' => 'secret123', 'new_email' => 'new@test.com', 'new_email_confirmation' => 'new@test.com',
        ]);
    }

    /**
     * OtpService whose OTP storage step fails once.
     */
    private function failingOtpStorage(): void
    {
        $this->app->instance(OtpService::class, new class extends OtpService
        {
            public bool $fail = true;

            public function putOtp(User $user, string $purpose, string $otp, ?string $context = null): void
            {
                if ($this->fail) {
                    $this->fail = false;
                    throw new RuntimeException('Simulated OTP storage failure.');
                }

                parent::putOtp($user, $purpose, $otp, $context);
            }
        });
    }

    // ------------------------------------------------------------------ 1. storage failure

    public function test_otp_storage_failure_releases_the_requests_cooldown_and_sends_nothing(): void
    {
        $token = $this->user->createToken('admin', ['access'])->plainTextToken;
        $this->failingOtpStorage();

        $this->changeEmail($token)->assertStatus(500)->assertExactJson(self::GENERIC_500);

        Mail::assertNothingOutgoing();
        $this->assertNull($this->otpRecord($this->user, 'change_email'));
        $this->assertFalse(Cache::has("otp_cooldown_change_email_{$this->user->id}"));
        $this->assertFalse(Cache::has("pending_email_{$this->user->id}"));

        // Not blocked by its own cooldown: an immediate retry works.
        $this->changeEmail($token)->assertOk();
        Mail::assertSentCount(1);
    }

    public function test_cooldown_release_never_removes_a_newer_cooldown(): void
    {
        $service = new class extends OtpService
        {
            public function claim(string $key): int
            {
                return $this->claimCooldown($key);
            }

            public function release(string $key, int $claimedExpiresAt): void
            {
                $this->releaseCooldown($key, $claimedExpiresAt);
            }
        };

        $old = $service->claim('otp_cooldown_probe');

        // The old claim expired and another request claimed a newer cooldown.
        $this->travel(120)->seconds();
        $newer = $service->claim('otp_cooldown_probe');
        $this->assertNotSame($old, $newer);

        $service->release('otp_cooldown_probe', $old);
        $this->assertSame($newer, Cache::get('otp_cooldown_probe'));

        // A claim about to lapse is left to expire instead of racing a new claim.
        $this->travel(119)->seconds();
        $service->release('otp_cooldown_probe', $newer);
        $this->assertSame($newer, Cache::get('otp_cooldown_probe'));
    }

    public function test_mail_failure_still_releases_the_cooldown_and_the_code(): void
    {
        $token = $this->user->createToken('admin', ['access'])->plainTextToken;
        Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

        $this->changeEmail($token)->assertStatus(500)->assertExactJson(self::GENERIC_500);

        $this->assertNull($this->otpRecord($this->user, 'change_email'));
        $this->assertFalse(Cache::has("otp_cooldown_change_email_{$this->user->id}"));
    }

    // ------------------------------------------------------------------ 2. dispatch failure

    public function test_forgot_password_delivery_registration_failure_is_generic_and_releases_only_its_cooldown(): void
    {
        $this->app->instance(OtpService::class, $service = new class extends OtpService
        {
            public bool $fail = true;

            protected function deliverAfterResponse(SendPasswordResetOtp $job): void
            {
                if ($this->fail) {
                    throw new RuntimeException('delivery could not be scheduled');
                }

                parent::deliverAfterResponse($job);
            }
        });

        $known = $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'admin@test.com']);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'nobody@test.com']);

        $known->assertStatus(500)->assertExactJson(self::GENERIC_500);
        $this->assertSame([$known->status(), $known->json()], [$unknown->status(), $unknown->json()]);
        $this->assertStringNotContainsString('delivery', $known->getContent());

        // Their cooldowns were released: a retry with working delivery is accepted (not 429).
        $service->fail = false;
        Queue::fake();

        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'admin@test.com'])
            ->assertOk()
            ->assertJsonPath('data.resend_after_seconds', 120);
        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'nobody@test.com'])->assertOk();
    }

    // ------------------------------------------------------------------ 3. exhausted code

    public function test_a_code_is_rejected_once_its_failures_reach_a_lowered_limit(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'admin@test.com'])->assertOk();
        $otp = $this->sentOtp();
        $wrong = $otp === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/verify-otp', ['identifier' => 'admin@test.com', 'otp' => $wrong])->assertStatus(400);
        }
        $this->assertSame(3, $this->otpRecord($this->user)['failed_attempts']);

        // The limit is lowered while the code is still valid.
        config(['mr_ashraf.otp_max_failed_attempts' => 2]);

        $this->postJson('/api/v1/auth/verify-otp', ['identifier' => 'admin@test.com', 'otp' => $otp])
            ->assertStatus(400)
            ->assertExactJson(['success' => false, 'message' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.', 'errors' => []]);
        $this->assertNull($this->otpRecord($this->user));
        $this->assertFalse(Cache::has("grant_password_reset_{$this->user->id}"));
    }

    // ------------------------------------------------------------------ 4. configuration

    private const AUTH_ENV = [
        'PASSWORD_RESET_OTP_EXPIRATION',
        'PASSWORD_RESET_OTP_COOLDOWN',
        'OTP_MAX_FAILED_ATTEMPTS',
        'PASSWORD_RESET_GRANT_EXPIRATION',
        'ACCESS_TOKEN_EXPIRATION_MINUTES',
        'REFRESH_TOKEN_EXPIRATION_DAYS',
    ];

    /**
     * Load config/mr_ashraf.php with the given environment values (null = unset), run the
     * assertions, then restore the environment and the config.
     *
     * @param  array<string, string|null>  $values
     */
    private function withAuthEnv(array $values, Closure $assertions): void
    {
        $backup = [];

        foreach ($values as $name => $value) {
            $backup[$name] = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            $this->setEnv($name, $value);
        }

        $original = config('mr_ashraf');

        try {
            config(['mr_ashraf' => require config_path('mr_ashraf.php')]);
            $assertions();
        } finally {
            foreach ($backup as $name => [$getenv, $env, $server]) {
                $getenv === false ? putenv($name) : putenv("{$name}={$getenv}");
                $env === null ? $this->unsetSuperglobal('_ENV', $name) : $_ENV[$name] = $env;
                $server === null ? $this->unsetSuperglobal('_SERVER', $name) : $_SERVER[$name] = $server;
            }

            config(['mr_ashraf' => $original]);
        }
    }

    private function setEnv(string $name, ?string $value): void
    {
        if ($value === null) {
            putenv($name);
            $this->unsetSuperglobal('_ENV', $name);
            $this->unsetSuperglobal('_SERVER', $name);

            return;
        }

        putenv("{$name}={$value}");
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }

    private function unsetSuperglobal(string $global, string $name): void
    {
        if ($global === '_ENV') {
            unset($_ENV[$name]);
        } else {
            unset($_SERVER[$name]);
        }
    }

    private function assertDefaults(): void
    {
        $this->assertSame(300, AuthPolicy::otpLifetimeSeconds());
        $this->assertSame(120, AuthPolicy::resendCooldownSeconds());
        $this->assertSame(5, AuthPolicy::maxFailedOtpAttempts());
        $this->assertSame(600, AuthPolicy::resetGrantLifetimeSeconds());
        $this->assertSame(120, AuthPolicy::accessTokenLifetimeMinutes());
        $this->assertSame(14, AuthPolicy::refreshTokenLifetimeDays());
    }

    public function test_malformed_env_values_fall_back_to_the_documented_defaults(): void
    {
        foreach (['abc', '', '2.5', '5min', 'true', 'null'] as $malformed) {
            $this->withAuthEnv(array_fill_keys(self::AUTH_ENV, $malformed), fn () => $this->assertDefaults());
        }
    }

    public function test_unset_env_values_use_the_documented_defaults(): void
    {
        $this->withAuthEnv(array_fill_keys(self::AUTH_ENV, null), fn () => $this->assertDefaults());
    }

    public function test_valid_env_values_are_used_and_out_of_range_values_are_clamped(): void
    {
        $this->withAuthEnv([
            'PASSWORD_RESET_OTP_EXPIRATION' => '7',
            'PASSWORD_RESET_OTP_COOLDOWN' => ' 3 ',
            'OTP_MAX_FAILED_ATTEMPTS' => '4',
            'PASSWORD_RESET_GRANT_EXPIRATION' => '15',
            'ACCESS_TOKEN_EXPIRATION_MINUTES' => '60',
            'REFRESH_TOKEN_EXPIRATION_DAYS' => '30',
        ], function () {
            $this->assertSame(420, AuthPolicy::otpLifetimeSeconds());
            $this->assertSame(180, AuthPolicy::resendCooldownSeconds());
            $this->assertSame(4, AuthPolicy::maxFailedOtpAttempts());
            $this->assertSame(900, AuthPolicy::resetGrantLifetimeSeconds());
            $this->assertSame(60, AuthPolicy::accessTokenLifetimeMinutes());
            $this->assertSame(30, AuthPolicy::refreshTokenLifetimeDays());
        });

        $this->withAuthEnv([
            'PASSWORD_RESET_OTP_EXPIRATION' => '0',
            'PASSWORD_RESET_OTP_COOLDOWN' => '-5',
            'OTP_MAX_FAILED_ATTEMPTS' => '0',
            'PASSWORD_RESET_GRANT_EXPIRATION' => '9999',
            'ACCESS_TOKEN_EXPIRATION_MINUTES' => '1',
            'REFRESH_TOKEN_EXPIRATION_DAYS' => '365',
        ], function () {
            $this->assertSame(60, AuthPolicy::otpLifetimeSeconds());
            $this->assertSame(60, AuthPolicy::resendCooldownSeconds());
            $this->assertSame(1, AuthPolicy::maxFailedOtpAttempts());
            $this->assertSame(3600, AuthPolicy::resetGrantLifetimeSeconds());
            $this->assertSame(5, AuthPolicy::accessTokenLifetimeMinutes());
            $this->assertSame(90, AuthPolicy::refreshTokenLifetimeDays());
        });
    }

    public function test_config_file_passes_raw_env_values_through(): void
    {
        $this->withAuthEnv(['OTP_MAX_FAILED_ATTEMPTS' => 'abc'], function () {
            // Not cast to 0 (which would have clamped to the minimum of 1).
            $this->assertSame('abc', config('mr_ashraf.otp_max_failed_attempts'));
            $this->assertSame(5, AuthPolicy::maxFailedOtpAttempts());
        });
    }
}
