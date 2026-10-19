<?php

namespace Database\Seeders;

use App\Models\User;
use App\Rules\PhoneNumber;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Safe to re-run: the platform seeders are
     * idempotent, and the Admin is created only when no User exists yet.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedAdmin();

            $this->call([
                GovernorateSeeder::class,
                PlatformContentSeeder::class,
            ]);
        });
    }

    /**
     * V1 has exactly one Admin (the only User). An existing Admin is never modified or
     * duplicated — even when the seed credentials changed or are no longer configured.
     * More than one User violates the single-Admin invariant: fail without touching any account.
     */
    private function seedAdmin(): void
    {
        $users = User::query()->count();

        if ($users > 1) {
            throw new RuntimeException("Expected at most one User (the single V1 Admin), found {$users}. Seeding aborted; no accounts were changed.");
        }

        if ($users === 1) {
            $this->command?->info('Admin already exists — Admin seeding skipped.');

            return;
        }

        $admin = $this->adminCredentials();

        User::create([
            'name' => 'Admin',
            'email' => $admin['email'],
            'phone' => $admin['phone'],
            'password' => Hash::make($admin['password']),
            'email_verified_at' => now(),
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

        // Same rule as the Admin change-phone request.
        if (! is_string($config['phone'] ?? null) || ! PhoneNumber::isValid(trim($config['phone']))) {
            $problems[] = 'ADMIN_SEED_PHONE (ASCII digits 0-9 with an optional leading +, at most '.PhoneNumber::maxLength().' characters)';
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
