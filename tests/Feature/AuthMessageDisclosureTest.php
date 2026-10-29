<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithAdminSpa;
use Tests\TestCase;

/**
 * Validation messages of EXISTING credentials (login password, step-up password, submitted OTP
 * codes) never reveal the expected length or format, while NEW passwords keep their detailed
 * rules. Only the message text is under test: status, keys and types stay as they were.
 */
class AuthMessageDisclosureTest extends TestCase
{
    use InteractsWithAdminSpa, RefreshDatabase;

    private const LOGIN = 'بيانات تسجيل الدخول غير صحيحة.';

    private const OTP_REQUIRED = 'رمز التحقق مطلوب.';

    private const OTP = 'رمز التحقق غير صحيح أو منتهي الصلاحية.';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->configureAdminSpa();
        $this->admin = User::factory()->create(['email' => 'admin@test.com', 'phone' => '01000000000']);
    }

    public function test_a_short_or_long_login_password_gets_a_generic_message_with_the_same_shape(): void
    {
        foreach (['abc', str_repeat('a', 300)] as $password) {
            $device = $this->device();
            $this->csrf($device);

            $response = $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => $password])
                ->assertUnprocessable()
                ->assertExactJson([
                    'success' => false,
                    'message' => 'البيانات المدخلة غير صحيحة.',
                    'errors' => ['password' => [self::LOGIN]],
                ]);
            $this->assertStringNotContainsString('6', (string) $response->json('errors.password.0'));
        }
    }

    public function test_a_wrong_but_well_formed_login_still_gives_the_unchanged_identifier_message(): void
    {
        $device = $this->device();
        $this->csrf($device);

        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'message' => 'البيانات المدخلة غير صحيحة.', 'errors' => ['identifier' => ['بيانات الدخول غير صحيحة.']]]);
    }

    public function test_a_malformed_login_otp_gets_the_generic_code_message_under_the_same_key(): void
    {
        $device = $this->device();
        $this->csrf($device);
        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])->assertOk();

        foreach (['12345', 'abcdef', ''] as $code) {
            $response = $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $code])->assertUnprocessable();

            $this->assertSame('البيانات المدخلة غير صحيحة.', $response->json('message'));
            $this->assertIsArray($response->json('errors.code'), 'A field error stays an array (React tells it from the string errors.code).');
            $this->assertSame([$code === '' ? self::OTP_REQUIRED : self::OTP], $response->json('errors.code'));
        }
    }

    public function test_a_missing_code_gets_the_localized_required_message_in_both_active_requests(): void
    {
        $device = $this->device();
        $this->csrf($device);
        $this->spa($device, 'POST', '/api/v1/auth/session/login', ['identifier' => 'admin@test.com', 'password' => 'password'])->assertOk();

        $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', [])
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'message' => 'البيانات المدخلة غير صحيحة.', 'errors' => ['code' => [self::OTP_REQUIRED]]]);

        $confirm = $this->device();
        $this->spaLogin($confirm, $this->admin);
        $this->spa($confirm, 'POST', '/api/v1/auth/session/confirm', ['password' => 'password'])
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'message' => 'البيانات المدخلة غير صحيحة.', 'errors' => ['code' => [self::OTP_REQUIRED]]]);
    }

    public function test_the_step_up_confirmation_hides_the_password_and_code_rules(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        $this->spa($device, 'POST', '/api/v1/auth/session/confirm', ['password' => str_repeat('a', 300), 'code' => '12'])
            ->assertUnprocessable()
            ->assertExactJson([
                'success' => false,
                'message' => 'البيانات المدخلة غير صحيحة.',
                'errors' => ['password' => ['بيانات التحقق غير صحيحة.'], 'code' => [self::OTP]],
            ]);
    }

    public function test_the_session_status_endpoint_exposes_no_password_or_otp_rules(): void
    {
        $device = $this->device();

        $response = $this->spa($device, 'GET', '/api/v1/auth/session')->assertUnauthorized();

        $this->assertSame(['code' => 'UNAUTHENTICATED'], $response->json('errors'));
        $this->assertStringNotContainsString('حرف', (string) $response->getContent());
    }

    public function test_a_malformed_email_change_otp_does_not_reveal_its_length(): void
    {
        Sanctum::actingAs($this->admin, ['access']);

        $this->postJson('/api/v1/auth/change-email/verify', ['otp' => '12'])
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'message' => 'البيانات المدخلة غير صحيحة.', 'errors' => ['otp' => [self::OTP]]]);

        $this->postJson('/api/v1/auth/change-phone/verify', ['otp' => '12345678'])
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'message' => 'البيانات المدخلة غير صحيحة.', 'errors' => ['otp' => [self::OTP]]]);
    }

    public function test_a_malformed_password_reset_otp_keeps_its_status_and_hides_the_length(): void
    {
        $this->postJson('/api/v1/auth/verify-otp', ['identifier' => 'admin@test.com', 'otp' => '12'])
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'message' => 'البيانات المدخلة غير صحيحة.', 'errors' => ['otp' => [self::OTP]]]);

        // A well-formed wrong code is still the unchanged 400 (and identical for unknown accounts).
        $known = $this->postJson('/api/v1/auth/verify-otp', ['identifier' => 'admin@test.com', 'otp' => '123456']);
        $unknown = $this->postJson('/api/v1/auth/verify-otp', ['identifier' => 'nobody@test.com', 'otp' => '123456']);
        $known->assertStatus(400);
        $this->assertSame($known->getContent(), $unknown->getContent());
    }

    public function test_new_passwords_keep_their_detailed_rules(): void
    {
        Sanctum::actingAs($this->admin, ['access']);
        $min = (int) config('mr_ashraf.validation.password_min');

        $response = $this->postJson('/api/v1/auth/change-password', ['current_password' => 'password', 'password' => 'abc', 'password_confirmation' => 'abd'])
            ->assertUnprocessable();

        $messages = implode(' ', $response->json('errors.password'));
        $this->assertStringContainsString((string) $min, $messages);
        $this->assertStringContainsString('تأكيد', $messages);

        $reset = $this->postJson('/api/v1/auth/reset-password', ['identifier' => 'admin@test.com', 'token' => 'x', 'password' => 'abc', 'password_confirmation' => 'abc'])
            ->assertUnprocessable();
        $this->assertStringContainsString((string) $min, implode(' ', $reset->json('errors.password')));
    }

    public function test_a_wrong_current_password_keeps_its_message_status_and_key(): void
    {
        Sanctum::actingAs($this->admin, ['access']);

        $this->postJson('/api/v1/auth/change-password', ['current_password' => 'wrong-one', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'message' => 'البيانات المدخلة غير صحيحة.', 'errors' => ['current_password' => ['كلمة المرور الحالية غير صحيحة.']]]);
    }
}
