<?php

namespace Tests\Feature;

use App\Models\AppLink;
use App\Models\ContactInformation;
use App\Models\Governorate;
use App\Models\PlatformStatistic;
use App\Models\SocialLink;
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

        // The configured Admin's credentials are accepted (the Email OTP is the mandatory next step).
        $this->postJson('/api/v1/auth/login', ['identifier' => 'owner@example.com', 'password' => 'a-strong-secret'])
            ->assertOk()->assertJsonPath('data.otp_required', true);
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

    public function test_repeated_seeding_is_idempotent_and_keeps_existing_data(): void
    {
        $this->configure('owner@example.com', '01000000001', 'a-strong-secret');
        $this->seed(DatabaseSeeder::class);

        $admin = User::sole();
        $originalHash = $admin->password;

        // The Admin edits platform content between runs.
        SocialLink::where('platform', 'facebook')->update(['url' => 'https://facebook.com/mr-ashraf', 'is_visible' => false]);
        AppLink::where('platform', 'android')->update(['url' => 'https://play.google.com/store/apps/details?id=mr.ashraf']);
        ContactInformation::sole()->update(['phone' => '01111111111', 'location' => 'مصر، دمياط']);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
        $admin->refresh();
        $this->assertSame('owner@example.com', $admin->email);
        $this->assertSame($originalHash, $admin->password);

        $this->assertSame(27, Governorate::count());
        $this->assertSame(3, SocialLink::count());
        $this->assertSame(2, AppLink::count());
        $this->assertSame(1, ContactInformation::count());
        $this->assertSame(1, PlatformStatistic::count());

        $facebook = SocialLink::where('platform', 'facebook')->sole();
        $this->assertSame('https://facebook.com/mr-ashraf', $facebook->url);
        $this->assertFalse((bool) $facebook->is_visible);
        $this->assertSame('https://play.google.com/store/apps/details?id=mr.ashraf', AppLink::where('platform', 'android')->sole()->url);
        $this->assertSame('01111111111', ContactInformation::sole()->phone);
        $this->assertSame('مصر، دمياط', ContactInformation::sole()->location);
    }

    public function test_changed_seed_credentials_never_create_a_second_admin_or_overwrite_the_existing_one(): void
    {
        $this->configure('owner@example.com', '01000000001', 'a-strong-secret');
        $this->seed(DatabaseSeeder::class);

        // The Admin changes their own email, phone and password through the API.
        $admin = User::sole();
        $admin->forceFill(['email' => 'changed@example.com', 'phone' => '01099999999', 'password' => 'admin-chosen-pass'])->save();
        $changedHash = $admin->fresh()->password;

        // Someone re-runs the seeder, with the original and then with different seed credentials.
        $this->seed(DatabaseSeeder::class);
        $this->configure('other@example.com', '01022222222', 'another-secret');
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
        $admin = User::sole();
        $this->assertSame('changed@example.com', $admin->email);
        $this->assertSame('01099999999', $admin->phone);
        $this->assertSame($changedHash, $admin->password);

        // Neither set of seed credentials can log in; the Admin's own credentials still can.
        $this->postJson('/api/v1/auth/login', ['identifier' => 'owner@example.com', 'password' => 'a-strong-secret'])->assertUnprocessable()->assertJsonValidationErrors('identifier');
        $this->postJson('/api/v1/auth/login', ['identifier' => 'other@example.com', 'password' => 'another-secret'])->assertUnprocessable()->assertJsonValidationErrors('identifier');
        $this->postJson('/api/v1/auth/login', ['identifier' => 'changed@example.com', 'password' => 'admin-chosen-pass'])
            ->assertOk()->assertJsonPath('data.otp_required', true);
    }

    public function test_existing_admin_skips_admin_seeding_without_seed_credentials_and_still_seeds_platform_data(): void
    {
        $admin = User::factory()->create();

        foreach ([[null, null, null], ['', '', ''], ['not-an-email', '', 'short']] as [$email, $phone, $password]) {
            $this->configure($email, $phone, $password);

            $this->seed(DatabaseSeeder::class);
        }

        $this->assertSame([$admin->id], User::pluck('id')->all());
        $this->assertSame(27, Governorate::count());
        $this->assertSame(3, SocialLink::count());
        $this->assertSame(2, AppLink::count());
        $this->assertSame(1, ContactInformation::count());
    }

    public function test_more_than_one_user_fails_without_changing_any_account_or_seeding(): void
    {
        $this->configure('owner@example.com', '01000000001', 'a-strong-secret');
        $users = User::factory()->count(2)->create();
        $before = User::orderBy('id')->get(['id', 'email', 'phone', 'password'])->toArray();

        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('Seeding should fail when more than one User exists.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('found 2', $e->getMessage());
            $this->assertStringNotContainsString('a-strong-secret', $e->getMessage());
            foreach ($users as $user) {
                $this->assertStringNotContainsString($user->email, $e->getMessage());
            }
        }

        $this->assertSame($before, User::orderBy('id')->get(['id', 'email', 'phone', 'password'])->toArray());
        $this->assertSame(0, Governorate::count());
        $this->assertSame(0, SocialLink::count());
    }

    public function test_no_credentials_are_hardcoded_in_the_seeder(): void
    {
        $source = file_get_contents(database_path('seeders/DatabaseSeeder.php'));

        $this->assertDoesNotMatchRegularExpression('/[\w.+-]+@[\w-]+\.[\w.]+/', $source);
        $this->assertDoesNotMatchRegularExpression("/Hash::make\\('/", $source);
    }
}
