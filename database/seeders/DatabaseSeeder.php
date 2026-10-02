<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = $this->adminCredentials();

        User::create([
            'name' => 'Admin',
            'email' => $admin['email'],
            'phone' => $admin['phone'],
            'password' => Hash::make($admin['password']),
            'email_verified_at' => now(),
        ]);

        $this->call([
            GovernorateSeeder::class,
            PlatformContentSeeder::class,
        ]);
    }

    /**
     * Admin seed credentials from config (ADMIN_SEED_EMAIL / ADMIN_SEED_PHONE /
     * ADMIN_SEED_PASSWORD). Fails before writing anything when a value is missing or
     * invalid; error messages name the variables only, never their values.
     *
     * @return array{email: string, phone: string, password: string}
     */
    private function adminCredentials(): array
    {
        $config = config('mr_ashraf.admin_seed', []);
        $problems = [];

        if (! is_string($config['email'] ?? null) || filter_var($config['email'], FILTER_VALIDATE_EMAIL) === false) {
            $problems[] = 'ADMIN_SEED_EMAIL (a valid email address)';
        }

        if (! is_string($config['phone'] ?? null) || trim($config['phone']) === '') {
            $problems[] = 'ADMIN_SEED_PHONE';
        }

        // Same minimum as the change/reset password rules.
        if (! is_string($config['password'] ?? null) || strlen($config['password']) < 8) {
            $problems[] = 'ADMIN_SEED_PASSWORD (at least 8 characters)';
        }

        if ($problems !== []) {
            throw new RuntimeException('Admin seed credentials are missing or invalid. Set in .env: '.implode(', ', $problems).'.');
        }

        return [
            'email' => $config['email'],
            'phone' => trim($config['phone']),
            'password' => $config['password'],
        ];
    }
}
