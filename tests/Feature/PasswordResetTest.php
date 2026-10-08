<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_email_and_caches_otp()
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'admin@test.com']);

        $response = $this->postJson('/api/v1/auth/forgot-password', [
            'identifier' => 'admin@test.com',
        ]);

        $response->assertStatus(200);

        Mail::assertSent(OtpMail::class, function ($mail) {
            return $mail->hasTo('admin@test.com');
        });

        $this->assertTrue(Cache::has('otp_password_reset_'.$user->id));
    }

    public function test_verify_otp_returns_grant_token()
    {
        $user = User::factory()->create(['email' => 'admin@test.com']);
        app(OtpService::class)->putOtp($user, 'password_reset', '123456');

        $response = $this->postJson('/api/v1/auth/verify-otp', [
            'identifier' => 'admin@test.com',
            'otp' => '123456',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => ['token', 'reset_grant_expires_in_seconds']])
            ->assertJsonPath('data.reset_grant_expires_in_seconds', 600);

        $this->assertTrue(Cache::has('grant_password_reset_'.$user->id));
        $this->assertFalse(Cache::has('otp_password_reset_'.$user->id));
    }

    public function test_verify_otp_rejects_invalid_otp()
    {
        $user = User::factory()->create(['email' => 'admin@test.com']);
        app(OtpService::class)->putOtp($user, 'password_reset', '123456');

        $response = $this->postJson('/api/v1/auth/verify-otp', [
            'identifier' => 'admin@test.com',
            'otp' => '654321',
        ]);

        $response->assertStatus(400);
    }

    public function test_reset_password_with_valid_grant()
    {
        $user = User::factory()->create(['email' => 'admin@test.com', 'password' => Hash::make('oldpassword')]);
        $grantToken = Str::random(60);
        app(OtpService::class)->putGrant($user, 'password_reset', $grantToken);

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => 'admin@test.com',
            'token' => $grantToken,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertStatus(200);

        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
        $this->assertFalse(Cache::has('grant_password_reset_'.$user->id));
    }
}
