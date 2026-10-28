<?php

namespace Tests\Feature;

use App\Models\ContactInformation;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/**
 * Phone / WhatsApp numbers (App\Rules\PhoneNumber): ASCII digits with one optional leading `+`,
 * at most config('mr_ashraf.content_limits.phone') characters (default 20, the `+` counts), no
 * normalization. Applies to the Admin change-phone request, Supplier phone/WhatsApp and the
 * platform contact phone/WhatsApp. On Supplier / platform updates an unchanged legacy value passes.
 * Login and password-recovery identifiers are not restricted.
 */
class PhoneNumberValidationTest extends TestCase
{
    use RefreshDatabase;

    private const CONTACT_URI = '/api/v1/admin/platform/contact-information';

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $token = User::factory()->create(['phone' => '01000000000'])->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    /** @return array<string, string> */
    private function validNumbers(): array
    {
        return [
            'egyptian mobile' => '01012345678',
            'international' => '+201012345678',
            'leading zeros' => '0020101234567',
            'exactly 20 digits' => str_repeat('1', 20),
            'plus and 19 digits' => '+'.str_repeat('2', 19),
            'short (no minimum)' => '19400',
        ];
    }

    /** @return array<string, string> */
    private function invalidNumbers(): array
    {
        return [
            '21 digits' => str_repeat('1', 21),
            'plus and 20 digits' => '+'.str_repeat('2', 20),
            'letters' => '0101234abcd',
            'arabic-indic digits' => '٠١٠١٢٣٤٥٦٧٨',
            'eastern arabic-indic digits' => '۰۱۰۱۲۳۴۵۶۷۸',
            'inner space' => '0101 234 5678',
            'hyphens' => '010-1234-5678',
            'parentheses' => '(010)12345678',
            'plus in the middle' => '0101+2345678',
            'double plus' => '++201012345678',
            'plus only' => '+',
            'dot' => '0101234567.8',
        ];
    }

    private function storeSupplier(array $overrides = []): TestResponse
    {
        return $this->withHeaders($this->headers)->post('/api/v1/admin/suppliers', $overrides + [
            'manager' => 'أحمد',
            'name' => 'معرض',
            'description' => 'وصف',
            'phone' => '01000000000',
            'whatsapp' => '01000000001',
            'logo' => UploadedFile::fake()->image('logo.jpg'),
            'cover' => UploadedFile::fake()->image('cover.jpg'),
            'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
        ]);
    }

    private function updateSupplier(Supplier $supplier, array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->post("/api/v1/admin/suppliers/{$supplier->id}", $data + ['_method' => 'PATCH']);
    }

    /** Stored as-is, bypassing validation (data that predates the rule). */
    private function supplier(string $phone = '01000000000', string $whatsapp = '01000000001'): Supplier
    {
        $supplier = Supplier::factory()->create(['description' => 'قديم']);
        $supplier->contacts()->create(['type' => 'phone', 'value' => $phone]);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => $whatsapp]);

        return $supplier;
    }

    private function contact(Supplier $supplier, string $type): ?string
    {
        return $supplier->contacts()->where('type', $type)->value('value');
    }

    private function updateContact(array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->putJson(self::CONTACT_URI, $data);
    }

    public function test_default_limit_is_20_and_env_values_are_clamped(): void
    {
        $this->assertSame(20, config('mr_ashraf.content_limits.phone'));

        try {
            foreach (['0' => 1, '-5' => 1, 'abc' => 1, '9999' => 255, '15' => 15] as $raw => $expected) {
                $_SERVER['PHONE_MAX_LENGTH'] = $_ENV['PHONE_MAX_LENGTH'] = (string) $raw;
                $this->assertSame($expected, (require config_path('mr_ashraf.php'))['content_limits']['phone'], "raw {$raw}");
            }
        } finally {
            unset($_SERVER['PHONE_MAX_LENGTH'], $_ENV['PHONE_MAX_LENGTH']);
        }
    }

    public function test_supplier_create_accepts_valid_numbers_verbatim(): void
    {
        foreach ($this->validNumbers() as $label => $number) {
            $id = $this->storeSupplier(['phone' => $number, 'whatsapp' => $number])->assertCreated()->json('data.id');

            $supplier = Supplier::findOrFail($id);
            $this->assertSame($number, $this->contact($supplier, 'phone'), $label);
            $this->assertSame($number, $this->contact($supplier, 'whatsapp'), $label);
        }
    }

    public function test_supplier_create_rejects_invalid_numbers_with_clear_errors(): void
    {
        foreach ($this->invalidNumbers() as $label => $number) {
            $response = $this->storeSupplier(['phone' => $number, 'whatsapp' => $number])
                ->assertUnprocessable()
                ->assertJsonPath('success', false)
                ->assertJsonValidationErrors(['phone', 'whatsapp']);

            $message = $response->json('errors.phone.0');
            str_contains($label, 'digits') && ! str_contains($label, 'arabic')
                ? $this->assertStringContainsString('20', $message, $label)
                : $this->assertStringContainsString('أرقام إنجليزية', $message, $label);
            $this->assertStringContainsString('واتساب', $response->json('errors.whatsapp.0'), $label);
        }

        $this->assertSame(0, Supplier::count());
    }

    public function test_supplier_presence_rules_are_unchanged(): void
    {
        $this->storeSupplier(['phone' => '', 'whatsapp' => ''])->assertUnprocessable()->assertJsonValidationErrors(['phone', 'whatsapp']);
        $this->storeSupplier(['phone' => null])->assertUnprocessable()->assertJsonValidationErrors(['phone']);

        $supplier = $this->supplier();
        $this->updateSupplier($supplier, ['phone' => ''])->assertUnprocessable()->assertJsonValidationErrors(['phone']);
        $this->updateSupplier($supplier, ['whatsapp' => ''])->assertUnprocessable()->assertJsonValidationErrors(['whatsapp']);

        // Omitted => kept.
        $this->updateSupplier($supplier, ['manager' => 'محمود'])->assertOk();
        $this->assertSame('01000000000', $this->contact($supplier, 'phone'));
        $this->assertSame('01000000001', $this->contact($supplier, 'whatsapp'));
    }

    public function test_supplier_update_validates_new_numbers(): void
    {
        $supplier = $this->supplier();

        foreach ($this->invalidNumbers() as $label => $number) {
            $this->updateSupplier($supplier, ['phone' => $number, 'whatsapp' => $number])
                ->assertUnprocessable()->assertJsonValidationErrors(['phone', 'whatsapp']);
        }
        $this->assertSame('01000000000', $this->contact($supplier, 'phone'));

        $this->updateSupplier($supplier, ['phone' => '+201012345678', 'whatsapp' => '00201012345678'])->assertOk()
            ->assertJsonPath('data.phone', '+201012345678')
            ->assertJsonPath('data.whatsapp', '00201012345678');

        $this->withHeaders($this->headers)->putJson("/api/v1/admin/suppliers/{$supplier->id}", ['phone' => '010 1'])
            ->assertUnprocessable()->assertJsonValidationErrors(['phone']);
        $this->withHeaders($this->headers)->putJson("/api/v1/admin/suppliers/{$supplier->id}", ['phone' => '0101'])->assertOk();
        $this->assertSame('0101', $this->contact($supplier, 'phone'));
    }

    public function test_unchanged_legacy_supplier_numbers_pass_and_changed_ones_must_comply(): void
    {
        $legacyPhone = '0100 000 0000';
        $legacyWhatsapp = str_repeat('9', 30);
        $supplier = $this->supplier($legacyPhone, $legacyWhatsapp);

        // A full payload echoing the stored values (PATCH and PUT), and an unrelated edit.
        $this->updateSupplier($supplier, ['phone' => $legacyPhone, 'whatsapp' => $legacyWhatsapp, 'manager' => 'محمود'])->assertOk();
        $this->withHeaders($this->headers)->putJson("/api/v1/admin/suppliers/{$supplier->id}", ['phone' => $legacyPhone, 'whatsapp' => $legacyWhatsapp])->assertOk();
        $this->updateSupplier($supplier, ['is_verified' => '1'])->assertOk();
        $this->assertSame($legacyPhone, $this->contact($supplier, 'phone'));
        $this->assertSame($legacyWhatsapp, $this->contact($supplier, 'whatsapp'));

        // Changed but still invalid => rejected, stored values kept.
        $this->updateSupplier($supplier, ['phone' => '0100 000 0001', 'whatsapp' => $legacyWhatsapp.'9'])
            ->assertUnprocessable()->assertJsonValidationErrors(['phone', 'whatsapp']);
        $this->assertSame($legacyPhone, $this->contact($supplier, 'phone'));

        // Another Supplier's stored legacy value is not this Supplier's stored value.
        $other = $this->supplier();
        $this->updateSupplier($other, ['phone' => $legacyPhone])->assertUnprocessable()->assertJsonValidationErrors(['phone']);

        // Corrected => accepted.
        $this->updateSupplier($supplier, ['phone' => '01000000000', 'whatsapp' => '01000000001'])->assertOk();
        $this->assertSame('01000000000', $this->contact($supplier, 'phone'));
    }

    public function test_platform_contact_numbers_follow_the_rule_and_stay_nullable(): void
    {
        foreach ($this->validNumbers() as $label => $number) {
            $this->updateContact(['phone' => $number, 'whatsapp' => $number])->assertOk()
                ->assertJsonPath('data.phone', $number)->assertJsonPath('data.whatsapp', $number);
        }

        foreach ($this->invalidNumbers() as $label => $number) {
            $this->updateContact(['phone' => $number, 'whatsapp' => $number])
                ->assertUnprocessable()->assertJsonValidationErrors(['phone', 'whatsapp']);
        }
        $this->assertSame('19400', ContactInformation::sole()->phone);

        // null / empty => cleared (as before); omitted => kept.
        $this->updateContact(['phone' => null, 'whatsapp' => ''])->assertOk()
            ->assertJsonPath('data.phone', null)->assertJsonPath('data.whatsapp', null);
        $this->updateContact(['phone' => '01012345678'])->assertOk();
        $this->updateContact(['email' => 'info@example.com'])->assertOk()->assertJsonPath('data.phone', '01012345678');
    }

    public function test_unchanged_legacy_platform_numbers_pass_and_changed_ones_must_comply(): void
    {
        ContactInformation::query()->delete();
        ContactInformation::create(['phone' => '+20 10 1234 5678', 'whatsapp' => '010-1234-5678']);

        $this->updateContact(['phone' => '+20 10 1234 5678', 'whatsapp' => '010-1234-5678', 'location' => 'دمياط'])->assertOk();
        $this->assertSame('+20 10 1234 5678', ContactInformation::sole()->phone);

        $this->updateContact(['phone' => '+20 10 1234 5679'])->assertUnprocessable()->assertJsonValidationErrors(['phone']);
        $this->updateContact(['whatsapp' => '+201012345678'])->assertOk();
        $this->assertSame('+201012345678', ContactInformation::sole()->whatsapp);
        $this->assertSame('+20 10 1234 5678', ContactInformation::sole()->phone);
    }

    public function test_admin_change_phone_applies_the_rule_and_keeps_unique_confirmed_and_different(): void
    {
        Mail::fake();
        $user = User::factory()->create(['phone' => '01111111111', 'password' => Hash::make('password123')]);
        Sanctum::actingAs($user, ['access']);
        $initiate = fn (string $phone, ?string $confirmation = null) => $this->postJson('/api/v1/auth/change-phone', [
            'current_password' => 'password123',
            'new_phone' => $phone,
            'new_phone_confirmation' => $confirmation ?? $phone,
        ]);

        foreach ($this->invalidNumbers() as $label => $number) {
            $initiate($number)->assertUnprocessable()->assertJsonValidationErrors(['new_phone']);
        }
        $initiate('')->assertUnprocessable()->assertJsonValidationErrors(['new_phone']);
        // Existing semantics: unique among users, confirmed, different from the current phone.
        $initiate('01000000000')->assertUnprocessable()->assertJsonValidationErrors(['new_phone']);
        $initiate('01222222222', '01222222223')->assertUnprocessable()->assertJsonValidationErrors(['new_phone']);
        $initiate('01111111111')->assertUnprocessable()->assertJsonValidationErrors(['new_phone']);
        Mail::assertNothingSent();

        $initiate('+201222222222')->assertOk();
        $this->postJson('/api/v1/auth/change-phone/verify', ['otp' => $this->sentOtp('change_phone')])->assertOk();
        $this->assertSame('+201222222222', $user->fresh()->phone);
    }

    public function test_login_and_password_recovery_identifiers_are_not_restricted(): void
    {
        Mail::fake();
        // A legacy Admin phone that would not pass the new rule.
        User::query()->delete();
        $user = User::factory()->create(['phone' => '0100 000 0000', 'password' => Hash::make('password123')]);

        // Credentials accepted (the Email OTP is the mandatory next step).
        $this->postJson('/api/v1/auth/login', ['identifier' => '0100 000 0000', 'password' => 'password123'])
            ->assertOk()->assertJsonPath('data.otp_required', true);
        // Exact match, as before: no normalization of the identifier.
        $this->postJson('/api/v1/auth/login', ['identifier' => '01000000000', 'password' => 'password123'])
            ->assertUnprocessable()->assertJsonValidationErrors(['identifier']);

        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => '0100 000 0000'])->assertOk();
        $this->postJson('/api/v1/auth/verify-otp', ['identifier' => '0100 000 0000', 'otp' => $this->sentOtp()])
            ->assertOk()->assertJsonStructure(['data' => ['token']]);
        $this->assertSame('0100 000 0000', $user->fresh()->phone);
    }

    public function test_limit_follows_configuration(): void
    {
        config(['mr_ashraf.content_limits.phone' => 11]);

        $this->storeSupplier(['phone' => '010123456789'])->assertUnprocessable()->assertJsonValidationErrors(['phone']);
        $this->storeSupplier(['phone' => '01012345678', 'whatsapp' => '+2010123456'])->assertCreated();
        $this->updateContact(['phone' => '+2010123456'])->assertOk();
        $this->updateContact(['phone' => '+20101234567'])->assertUnprocessable()->assertJsonValidationErrors(['phone']);

        $this->withHeaders($this->headers)->getJson('/api/v1/admin/validation-limits')->assertOk()
            ->assertJsonPath('data.phone.max_length', 11)
            ->assertJsonPath('data.phone.max_length_includes_plus', true);
    }

    public function test_admin_seed_phone_is_validated_before_anything_is_written(): void
    {
        User::query()->delete();

        foreach (['0100 000 0000', '٠١٠٠٠٠٠٠٠٠٠', '+'.str_repeat('1', 20), 'abc'] as $phone) {
            config(['mr_ashraf.admin_seed' => ['email' => 'owner@example.com', 'phone' => $phone, 'password' => 'a-strong-secret']]);

            try {
                (new DatabaseSeeder)->run();
                $this->fail("seeding should fail for {$phone}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('ADMIN_SEED_PHONE', $e->getMessage());
                $this->assertStringContainsString('at most 20 characters', $e->getMessage());
                $this->assertStringNotContainsString('a-strong-secret', $e->getMessage());
            }
            $this->assertSame(0, User::count());
        }

        // Surrounding whitespace is trimmed as before; a valid number seeds the Admin.
        config(['mr_ashraf.admin_seed' => ['email' => 'owner@example.com', 'phone' => ' +201000000001 ', 'password' => 'a-strong-secret']]);
        (new DatabaseSeeder)->run();
        $this->assertSame('+201000000001', User::sole()->phone);
    }

    public function test_audit_command_reports_invalid_stored_numbers_without_changing_them(): void
    {
        DB::table('users')->update(['phone' => '0100 000 0000']);
        $valid = $this->supplier();
        $legacy = $this->supplier('010-1234-5678', str_repeat('9', 25));
        $trashed = $this->supplier('+20'.str_repeat('1', 20), '01000000001');
        $trashed->delete();
        ContactInformation::query()->delete();
        $contact = ContactInformation::create(['phone' => '01012345678', 'whatsapp' => '٠١٠١٢٣٤٥٦٧٨']);
        $userId = User::sole()->id;

        $snapshot = fn () => DB::table('users')->get()->toJson().DB::table('supplier_contacts')->orderBy('id')->get()->toJson().DB::table('contact_information')->get()->toJson();
        $before = $snapshot();

        $this->artisan('content:audit-limits')
            ->expectsOutput('Phone / WhatsApp values not matching the phone rule (ASCII digits, optional leading +, at most 20 characters): 5')
            ->expectsTable(['source', 'record_id', 'field', 'value', 'length', 'problem', 'trashed'], [
                ['users', $userId, 'phone', '0100 000 0000', 13, 'format', '-'],
                ['suppliers', $legacy->id, 'phone', '010-1234-5678', 13, 'format', 'no'],
                ['suppliers', $legacy->id, 'whatsapp', str_repeat('9', 25), 25, 'length', 'no'],
                ['suppliers', $trashed->id, 'phone', '+20'.str_repeat('1', 20), 23, 'length', 'yes'],
                ['contact_information', $contact->id, 'whatsapp', '٠١٠١٢٣٤٥٦٧٨', 11, 'format', '-'],
            ])
            ->expectsOutput('Read-only report: no record was changed.')
            ->assertSuccessful();

        $this->assertSame($before, $snapshot());
        $this->assertSame('01000000000', $this->contact($valid, 'phone'));
    }

    public function test_audit_command_fails_clearly_when_the_database_is_unavailable(): void
    {
        $default = config('database.default');
        config([
            'database.connections.unreachable' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'secret-value'],
            'database.default' => 'unreachable',
        ]);

        $this->artisan('content:audit-limits')
            ->expectsOutput('Cannot connect to the database (connection: unreachable). Start the database server and run the command again. Nothing was read or changed.')
            ->doesntExpectOutputToContain('secret-value')
            ->assertFailed();

        // Back to the suite's own connection (SQLite or MariaDB) for RefreshDatabase's rollback.
        config(['database.default' => $default]);
    }
}
