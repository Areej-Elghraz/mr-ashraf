<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use App\Support\Auth\ExactIdentifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithAdminSpa;
use Tests\TestCase;

/**
 * Strict exact identifier matching (G2.5 Option A) on every identifier-based lookup, with the
 * same result on SQLite (byte comparison) and MariaDB (utf8mb4_unicode_ci folds case, digit
 * scripts...). Runs in both suites; the two database-specific tests skip on the other engine.
 */
class ExactIdentifierTest extends TestCase
{
    use InteractsWithAdminSpa, RefreshDatabase;

    private const EMAIL = 'admin@test.com';

    private const PHONE = '01000000000';

    /** Spellings a collation may consider equal to the account, none of them exact. */
    private const VARIANTS = [
        'upper-case email' => 'ADMIN@TEST.COM',
        'mixed-case email' => 'Admin@test.com',
        'accented email' => 'ádmin@test.com',
        'Arabic-Indic digits' => '٠١٠٠٠٠٠٠٠٠٠',
        'full-width digits' => "\u{FF10}\u{FF11}\u{FF10}\u{FF10}\u{FF10}\u{FF10}\u{FF10}\u{FF10}\u{FF10}\u{FF10}\u{FF10}",
        'mixed digit scripts' => '01٠٠٠٠٠٠٠٠٠',
        'internal spaces' => '0100 000 0000',
    ];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->admin = User::factory()->create(['email' => self::EMAIL, 'phone' => self::PHONE, 'password' => Hash::make('secret123')]);
        $this->relaxOtpSendCap();
    }

    private function passwordStep(string $identifier, string $password = 'secret123')
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/auth/login', ['identifier' => $identifier, 'password' => $password]);
    }

    public function test_pick_returns_only_a_byte_identical_candidate(): void
    {
        // An ambiguous collation match: the database returned two rows, the first not exact.
        $variant = new User(['email' => 'Admin@test.com']);
        $exact = new User(['email' => self::EMAIL]);

        $this->assertSame($exact, ExactIdentifier::pick([$variant, $exact], 'email', self::EMAIL));
        $this->assertNull(ExactIdentifier::pick([$variant], 'email', self::EMAIL));
        $this->assertNull(ExactIdentifier::pick([], 'email', self::EMAIL));
        $this->assertNull(ExactIdentifier::pick([new User(['phone' => null])], 'phone', ''));
        $this->assertSame('email', ExactIdentifier::field(self::EMAIL));
        $this->assertSame('phone', ExactIdentifier::field('ádmin@test.com'));
    }

    public function test_lookup_finds_the_account_only_by_its_exact_identifier(): void
    {
        $this->assertTrue($this->admin->is(ExactIdentifier::find(self::EMAIL)));
        $this->assertTrue($this->admin->is(ExactIdentifier::find(self::PHONE)));

        foreach (self::VARIANTS as $label => $variant) {
            $this->assertNull(ExactIdentifier::find($variant), $label);
        }
    }

    public function test_login_requires_the_exact_identifier(): void
    {
        $this->passwordStep(self::EMAIL)->assertOk()->assertJsonPath('data.otp_required', true);
        $this->passwordStep(self::PHONE)->assertOk()->assertJsonPath('data.otp_required', true);

        foreach (self::VARIANTS as $label => $variant) {
            $this->passwordStep($variant)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('identifier')
                ->assertJsonPath('errors.identifier.0', 'بيانات الدخول غير صحيحة.');
        }

        // The SPA password step uses the same lookup.
        $this->configureAdminSpa();
        $device = $this->device();
        $this->csrf($device);
        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => self::VARIANTS['Arabic-Indic digits'], 'password' => 'secret123'])
            ->assertUnprocessable();
        $this->assertSame(0, DB::table('sessions')->whereNotNull('user_id')->count());
    }

    public function test_password_recovery_requires_the_exact_identifier(): void
    {
        foreach (self::VARIANTS as $label => $variant) {
            $this->postJson('/api/v1/auth/forgot-password', ['identifier' => $variant])->assertOk();
            $this->travel(3)->minutes(); // the identifier cooldown is keyed by the lower-cased text
        }
        Mail::assertNothingSent();

        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => self::EMAIL])->assertOk();
        $otp = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$otp) {
            $otp = $mail->otp;

            return $mail->purpose === 'password_reset';
        });

        $this->postJson('/api/v1/auth/verify-otp', ['identifier' => self::VARIANTS['upper-case email'], 'otp' => $otp])->assertStatus(400);
        $grant = $this->postJson('/api/v1/auth/verify-otp', ['identifier' => self::EMAIL, 'otp' => $otp])->assertOk()->json('data.token');

        foreach (['upper-case email', 'Arabic-Indic digits'] as $label) {
            $this->postJson('/api/v1/auth/reset-password', [
                'identifier' => self::VARIANTS[$label], 'token' => $grant, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
            ])->assertStatus(400);
        }
        $this->assertTrue(Hash::check('secret123', $this->admin->fresh()->password));

        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => self::EMAIL, 'token' => $grant, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
        ])->assertOk();
        $this->assertTrue(Hash::check('new-password-1', $this->admin->fresh()->password));
    }

    public function test_revoke_all_access_requires_the_exact_identifier(): void
    {
        foreach (['upper-case email', 'full-width digits', 'internal spaces'] as $label) {
            $this->artisan('auth:revoke-all-access', ['identifier' => self::VARIANTS[$label], '--force' => true])->assertFailed();
        }
        $this->assertSame(0, $this->admin->fresh()->auth_epoch);

        $this->artisan('auth:revoke-all-access', ['identifier' => self::PHONE, '--force' => true])->assertSuccessful();
        $this->assertSame(1, $this->admin->fresh()->auth_epoch);
    }

    public function test_other_spellings_never_consume_the_account_lockout_budget(): void
    {
        config(['mr_ashraf.login_identifier_max_attempts' => 3]);

        foreach (self::VARIANTS as $variant) {
            $this->passwordStep($variant, 'wrong-password')->assertUnprocessable();
        }
        $this->passwordStep(self::EMAIL)->assertOk();

        // Wrong passwords through the EXACT email and phone share the account budget.
        $this->passwordStep(self::EMAIL, 'wrong-password')->assertUnprocessable();
        $this->passwordStep(self::PHONE, 'wrong-password')->assertUnprocessable();
        $this->passwordStep(self::EMAIL, 'wrong-password')->assertUnprocessable();
        $this->passwordStep(self::PHONE)->assertStatus(429)->assertJsonPath('errors.code', 'LOGIN_LOCKED');
    }

    public function test_an_email_change_to_another_case_is_then_the_only_valid_spelling(): void
    {
        Sanctum::actingAs($this->admin, ['access']);
        $this->postJson('/api/v1/auth/change-email', ['current_password' => 'secret123', 'new_email' => 'Admin@Test.com', 'new_email_confirmation' => 'Admin@Test.com'])->assertOk();
        $otp = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$otp) {
            $otp = $mail->otp;

            return $mail->purpose === 'change_email';
        });
        $this->postJson('/api/v1/auth/change-email/verify', ['otp' => $otp])->assertOk();
        $this->assertSame('Admin@Test.com', $this->admin->fresh()->email);

        $this->passwordStep(self::EMAIL)->assertUnprocessable();
        $this->passwordStep('Admin@Test.com')->assertOk();
    }

    public function test_byte_comparing_database_keeps_case_variant_accounts_apart(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('MariaDB: the case-insensitive unique index forbids a case-variant second account (see the next test).');
        }

        $other = User::factory()->create(['email' => 'Admin@test.com', 'phone' => '01000000001', 'password' => Hash::make('other-pass')]);

        $this->assertTrue($this->admin->is(ExactIdentifier::find(self::EMAIL)));
        $this->assertTrue($other->is(ExactIdentifier::find('Admin@test.com')));
        $this->passwordStep('Admin@test.com', 'secret123')->assertUnprocessable(); // the other account's password
    }

    public function test_mariadb_uniqueness_is_stricter_than_identifier_matching(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('SQLite: the unique index compares bytes, like the identifier matching.');
        }

        // The collation folds these spellings: they can never be stored next to the account...
        foreach (['ADMIN@TEST.COM' => '01000000002', 'admin2@test.com' => self::VARIANTS['Arabic-Indic digits']] as $email => $phone) {
            try {
                DB::transaction(fn () => User::factory()->create(['email' => $email, 'phone' => $phone]));
                $this->fail("{$email} / {$phone} must violate the unique index");
            } catch (UniqueConstraintViolationException) {
                $this->addToAssertionCount(1);
            }
        }

        // ...although none of them logs in (exact matching).
        $this->passwordStep('ADMIN@TEST.COM')->assertUnprocessable();
    }
}
