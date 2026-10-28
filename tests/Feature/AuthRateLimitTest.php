<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Per-IP throttles of the unauthenticated auth endpoints: each endpoint has its own counter
 * (named limiters `auth-<endpoint>`), so exhausting one never consumes another's allowance.
 */
class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private const RETRY_MESSAGE = 'تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.';

    /** Status of a request the endpoint accepts (no account involved, nothing sent). */
    private const ALLOWED_STATUS = [
        'login' => 422,
        'forgot-password' => 200,
        'verify-otp' => 400,
        'reset-password' => 400,
    ];

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function hit(string $endpoint, string $ip = '127.0.0.1'): TestResponse
    {
        // A fresh unknown identifier per forgot-password call, so the per-identifier OTP
        // cooldown never answers instead of the route throttle.
        $identifier = 'nobody-'.(++$this->sequence).'@example.com';
        $payload = match ($endpoint) {
            'login' => ['identifier' => $identifier, 'password' => 'wrong-password'],
            'forgot-password' => ['identifier' => $identifier],
            'verify-otp' => ['identifier' => $identifier, 'otp' => '000000'],
            'reset-password' => ['identifier' => $identifier, 'token' => str_repeat('x', 60), 'password' => 'new-password', 'password_confirmation' => 'new-password'],
        };

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/'.$endpoint, $payload);
    }

    private function assertAllowed(TestResponse $response, string $endpoint): void
    {
        $response->assertStatus(self::ALLOWED_STATUS[$endpoint]);
    }

    private function assertThrottled(TestResponse $response): void
    {
        $response->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', self::RETRY_MESSAGE);

        $retryAfter = $response->json('errors.retry_after_seconds');
        $this->assertIsInt($retryAfter);
        $this->assertGreaterThan(0, $retryAfter);
        $response->assertHeader('Retry-After', (string) $retryAfter);
        $this->assertEqualsCanonicalizing(['success', 'message', 'errors'], array_keys($response->json()));
        $this->assertSame(['retry_after_seconds' => $retryAfter], $response->json('errors'));
    }

    private function exhaust(string $endpoint, string $ip = '127.0.0.1'): void
    {
        foreach (range(1, AppServiceProvider::AUTH_RATE_LIMITS[$endpoint]) as $i) {
            $this->assertAllowed($this->hit($endpoint, $ip), $endpoint);
        }
        $this->assertThrottled($this->hit($endpoint, $ip));
    }

    /** @return array<string, array{0: string}> */
    public static function endpoints(): array
    {
        return array_combine(array_keys(self::ALLOWED_STATUS), array_map(fn ($e) => [$e], array_keys(self::ALLOWED_STATUS)));
    }

    public function test_the_limits_are_unchanged(): void
    {
        $this->assertSame(['login' => 5, 'forgot-password' => 3, 'verify-otp' => 5, 'reset-password' => 5], AppServiceProvider::AUTH_RATE_LIMITS);
    }

    #[DataProvider('endpoints')]
    public function test_each_endpoint_is_throttled_after_its_own_limit(string $endpoint): void
    {
        $this->exhaust($endpoint);
    }

    #[DataProvider('endpoints')]
    public function test_exhausting_one_endpoint_leaves_the_full_allowance_of_the_others(string $exhausted): void
    {
        $this->exhaust($exhausted);

        foreach (array_keys(self::ALLOWED_STATUS) as $other) {
            if ($other === $exhausted) {
                continue;
            }
            // Every other endpoint still accepts its complete budget, then throttles on its own.
            $this->exhaust($other);
        }

        // The first endpoint stays throttled.
        $this->assertThrottled($this->hit($exhausted));
    }

    public function test_failed_logins_no_longer_block_password_recovery(): void
    {
        // Former behaviour: the shared counter reached forgot-password's limit (3) after three
        // failed logins and answered 429.
        foreach (range(1, 3) as $i) {
            $this->assertAllowed($this->hit('login'), 'login');
        }

        $this->assertAllowed($this->hit('forgot-password'), 'forgot-password');
        $this->assertAllowed($this->hit('verify-otp'), 'verify-otp');
        $this->assertAllowed($this->hit('reset-password'), 'reset-password');
    }

    #[DataProvider('endpoints')]
    public function test_each_counter_is_per_client_ip(string $endpoint): void
    {
        $this->exhaust($endpoint, '10.0.0.1');

        $this->assertAllowed($this->hit($endpoint, '10.0.0.2'), $endpoint);
    }
}
