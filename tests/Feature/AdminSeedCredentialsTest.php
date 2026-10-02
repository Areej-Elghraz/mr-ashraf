<?php

namespace Tests\Feature;

use App\Models\Governorate;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminSeedCredentialsTest extends TestCase
{
    use RefreshDatabase;

    private function configure(?string $email, ?string $phone, ?string $password): void
    {
        config(['mr_ashraf.admin_seed' => ['email' => $email, 'phone' => $phone, 'password' => $password]]);
    }

    public function test_seeds_the_admin_from_configured_credentials(): void
    {
        $this->configure('owner@example.com', '01000000001', 'a-strong-secret');

        $this->seed(DatabaseSeeder::class);

        $admin = User::sole();
        $this->assertSame('owner@example.com', $admin->email);
        $this->assertSame('01000000001', $admin->phone);
        $this->assertTrue(Hash::check('a-strong-secret', $admin->password));
        $this->assertSame(27, Governorate::count());

        // The configured Admin can log in.
        $this->postJson('/api/v1/auth/login', ['identifier' => 'owner@example.com', 'password' => 'a-strong-secret'])->assertOk();
    }

    public function test_missing_or_weak_credentials_fail_before_writing_and_never_echo_the_password(): void
    {
        $cases = [
            'all missing' => [null, null, null, ['ADMIN_SEED_EMAIL', 'ADMIN_SEED_PHONE', 'ADMIN_SEED_PASSWORD']],
            'empty strings' => ['', '', '', ['ADMIN_SEED_EMAIL', 'ADMIN_SEED_PHONE', 'ADMIN_SEED_PASSWORD']],
            'invalid email' => ['not-an-email', '010', 'long-enough-1', ['ADMIN_SEED_EMAIL']],
            'weak password' => ['owner@example.com', '010', 'short7!', ['ADMIN_SEED_PASSWORD']],
        ];

        foreach ($cases as $label => [$email, $phone, $password, $expected]) {
            $this->configure($email, $phone, $password);

            try {
                (new DatabaseSeeder)->run();
                $this->fail("{$label}: seeding should have failed");
            } catch (RuntimeException $e) {
                foreach ($expected as $variable) {
                    $this->assertStringContainsString($variable, $e->getMessage(), $label);
                }
                if ($password !== null && $password !== '') {
                    $this->assertStringNotContainsString($password, $e->getMessage(), $label);
                }
            }

            $this->assertSame(0, User::count(), $label);
            $this->assertSame(0, Governorate::count(), $label);
        }
    }

    public function test_no_credentials_are_hardcoded_in_the_seeder(): void
    {
        $source = file_get_contents(database_path('seeders/DatabaseSeeder.php'));

        $this->assertDoesNotMatchRegularExpression('/[\w.+-]+@[\w-]+\.[\w.]+/', $source);
        $this->assertDoesNotMatchRegularExpression("/Hash::make\\('/", $source);
    }
}
