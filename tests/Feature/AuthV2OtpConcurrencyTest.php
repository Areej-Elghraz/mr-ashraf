<?php

namespace Tests\Feature;

use App\Models\AdminLoginChallenge;
use App\Models\User;
use App\Services\LoginOtpService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\MariaDbGate;
use Tests\TestCase;

class AuthV2OtpConcurrencyTest extends TestCase
{
    public function test_two_processes_consume_a_bound_email_otp_exactly_once(): void
    {
        $this->requireDisposableRegressionDatabase();
        Mail::fake();
        $admin = User::factory()->create();
        try {
            $binding = Str::random(64);
            app(LoginOtpService::class)->issue($admin, LoginOtpService::BEARER, $binding);
            $statuses = $this->verifyConcurrently($admin, $binding, $this->sentOtp('login'));
            sort($statuses);
            $this->assertSame(['gone', 'ok'], $statuses);
            $this->assertSame(1, AdminLoginChallenge::query()->where('user_id', $admin->id)->whereNotNull('consumed_at')->count());
        } finally {
            $admin->delete();
        }
    }

    public function test_two_wrong_verifications_do_not_lose_attempt_bookkeeping(): void
    {
        $this->requireDisposableRegressionDatabase();
        Mail::fake();
        $admin = User::factory()->create();
        try {
            $binding = Str::random(64);
            app(LoginOtpService::class)->issue($admin, LoginOtpService::BEARER, $binding);
            $wrong = $this->sentOtp('login') === '000000' ? '111111' : '000000';
            $this->assertSame(['invalid', 'invalid'], $this->verifyConcurrently($admin, $binding, $wrong));
            $challenge = AdminLoginChallenge::query()->where('user_id', $admin->id)->sole();
            $this->assertSame(2, $challenge->attempts);
            $this->assertNull($challenge->consumed_at);
        } finally {
            $admin->delete();
        }
    }

    private function requireDisposableRegressionDatabase(): void
    {
        if (getenv('INTEGRATION_SCENARIO') !== 'regression' || ! MariaDbGate::enabled()) {
            $this->markTestSkipped('Isolated committed MariaDB regression data required.');
        }
        MariaDbGate::assert();
    }

    /** @return list<string> */
    private function verifyConcurrently(User $admin, string $binding, string $code): array
    {
        $start = (string) (microtime(true) + 2);
        $workers = [];
        try {
            for ($index = 0; $index < 2; $index++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/auth-v2-otp-worker.php'), (string) $admin->id, $binding, $start], base_path(), ['INTEGRATION_SYNTHETIC_OTP' => $code], timeout: 30);
                $worker->start();
                $workers[] = $worker;
            }
            $statuses = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), 'Isolated OTP worker failed: '.$worker->getErrorOutput());
                $statuses[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR)['status'];
            }

            return $statuses;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }
}
