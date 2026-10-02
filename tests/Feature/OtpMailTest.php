<?php

namespace Tests\Feature;

use App\Jobs\SendPasswordResetOtp;
use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * OTP email presentation: purpose-specific text, the configured lifetime and the brand
 * styling, delivered through the unchanged OTP flows.
 */
class OtpMailTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        // A non-default lifetime proves the configured value is rendered.
        config(['mr_ashraf.otp_expiration_minutes' => 7, 'app.name' => 'MR Ashraf']);

        $this->user = User::factory()->create([
            'email' => 'admin@test.com',
            'phone' => '01000000000',
            'password' => Hash::make('secret123'),
        ]);
        $token = $this->user->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function sentMail(string $purpose): OtpMail
    {
        $sent = Mail::sent(OtpMail::class, fn (OtpMail $mail) => $mail->purpose === $purpose);
        $this->assertCount(1, $sent);

        return $sent->first();
    }

    private function assertCommonPresentation(OtpMail $mail, string $otp): string
    {
        $html = $mail->render();

        $this->assertStringContainsString($otp, $html);
        $this->assertStringContainsString('7 دقائق', $html);
        $this->assertStringNotContainsString('10 دقائق', $html);
        $this->assertStringContainsString('MR Ashraf', $html);
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('#FE5404', $html);
        $this->assertStringContainsString('إذا لم تطلب هذا الإجراء، يمكنك تجاهل هذه الرسالة بأمان.', $html);

        // No fake action link/button: there is no approved frontend verification URL.
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('<button', $html);
        $this->assertStringNotContainsString('href=', $html);

        // No leftovers of the old styling.
        $this->assertStringNotContainsString('color: red', $html);
        $this->assertDoesNotMatchRegularExpression('/brown|#8B4513|#A0522D|#6F4E37|#5C4033/i', $html);

        return $html;
    }

    public function test_forgot_password_email_uses_password_reset_text(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'admin@test.com'])->assertOk();

        $mail = $this->sentMail('password_reset');
        $this->assertTrue($mail->hasTo('admin@test.com'));
        $mail->assertHasSubject('رمز استعادة كلمة المرور');

        $html = $this->assertCommonPresentation($mail, Cache::get("otp_password_reset_{$this->user->id}"));
        $this->assertStringContainsString('إعادة تعيين كلمة المرور', $html);
        $this->assertStringNotContainsString('تأكيد البريد الإلكتروني الجديد', $html);
        $this->assertStringNotContainsString('تأكيد تغيير رقم الهاتف', $html);
    }

    public function test_change_email_email_uses_change_email_text(): void
    {
        $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-email', [
            'current_password' => 'secret123',
            'new_email' => 'new@test.com',
            'new_email_confirmation' => 'new@test.com',
        ])->assertOk();

        $mail = $this->sentMail('change_email');
        $this->assertTrue($mail->hasTo('new@test.com'));
        $mail->assertHasSubject('تأكيد تغيير البريد الإلكتروني');

        $html = $this->assertCommonPresentation($mail, Cache::get("otp_change_email_{$this->user->id}"));
        $this->assertStringContainsString('تأكيد البريد الإلكتروني الجديد', $html);
        $this->assertStringNotContainsString('إعادة تعيين كلمة المرور', $html);
    }

    public function test_change_phone_email_uses_change_phone_text(): void
    {
        $this->withHeaders($this->headers)->postJson('/api/v1/auth/change-phone', [
            'current_password' => 'secret123',
            'new_phone' => '01111111111',
            'new_phone_confirmation' => '01111111111',
        ])->assertOk();

        $mail = $this->sentMail('change_phone');
        $this->assertTrue($mail->hasTo('admin@test.com'));
        $mail->assertHasSubject('تأكيد تغيير رقم الهاتف');

        $html = $this->assertCommonPresentation($mail, Cache::get("otp_change_phone_{$this->user->id}"));
        $this->assertStringContainsString('تأكيد تغيير رقم الهاتف', $html);
        $this->assertStringNotContainsString('إعادة تعيين كلمة المرور', $html);
    }

    public function test_expiration_text_follows_the_configured_lifetime(): void
    {
        $cases = [1 => 'دقيقة واحدة', 2 => 'دقيقتين', 5 => '5 دقائق', 10 => '10 دقائق', 15 => '15 دقيقة'];

        foreach ($cases as $minutes => $expected) {
            $this->assertStringContainsString($expected, (new OtpMail('123456', $minutes))->render(), "{$minutes} minutes");
        }
    }

    public function test_forgot_password_mail_is_still_delivered_through_the_queued_job(): void
    {
        Queue::fake();

        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'admin@test.com'])->assertOk();

        Queue::assertPushed(SendPasswordResetOtp::class, 1);
        Mail::assertNothingOutgoing();
    }
}
