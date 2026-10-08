<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_change_password()
    {
        $user = User::factory()->create([
            'password' => Hash::make('oldpassword123'),
        ]);

        Sanctum::actingAs($user, ['access']);

        $response = $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'oldpassword123',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertStatus(200);
        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
    }

    public function test_change_password_rejects_wrong_current_password()
    {
        $user = User::factory()->create([
            'password' => Hash::make('oldpassword123'),
        ]);

        Sanctum::actingAs($user, ['access']);

        $response = $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'wrongpassword',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertStatus(422);
    }

    public function test_can_change_email_two_step()
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'old@test.com',
            'password' => Hash::make('password123'),
        ]);
        Sanctum::actingAs($user, ['access']);

        $user->createToken('old_token');

        // Step 1: Initiate
        $response = $this->postJson('/api/v1/auth/change-email', [
            'current_password' => 'password123',
            'new_email' => 'new@test.com',
            'new_email_confirmation' => 'new@test.com',
        ]);

        $response->assertStatus(200);
        $this->assertEquals('old@test.com', $user->fresh()->email); // Ensure not changed yet
        $this->assertTrue(Cache::has("pending_email_{$user->id}"));
        $this->assertTrue(Cache::has("otp_change_email_{$user->id}"));

        $otp = $this->sentOtp('change_email');

        // Step 2: Verify
        $verifyResponse = $this->postJson('/api/v1/auth/change-email/verify', [
            'otp' => $otp,
        ]);

        $verifyResponse->assertStatus(200);
        $this->assertEquals('new@test.com', $user->fresh()->email);
        $this->assertCount(0, $user->fresh()->tokens); // All tokens revoked
    }

    public function test_can_change_phone_two_step()
    {
        Mail::fake();
        $user = User::factory()->create([
            'phone' => '1111111111',
            'password' => Hash::make('password123'),
        ]);
        Sanctum::actingAs($user, ['access']);

        $user->createToken('old_token');

        // Step 1: Initiate
        $response = $this->postJson('/api/v1/auth/change-phone', [
            'current_password' => 'password123',
            'new_phone' => '2222222222',
            'new_phone_confirmation' => '2222222222',
        ]);

        $response->assertStatus(200);
        $this->assertEquals('1111111111', $user->fresh()->phone); // Ensure not changed yet
        $this->assertTrue(Cache::has("pending_phone_{$user->id}"));
        $this->assertTrue(Cache::has("otp_change_phone_{$user->id}"));

        $otp = $this->sentOtp('change_phone');

        // Step 2: Verify
        $verifyResponse = $this->postJson('/api/v1/auth/change-phone/verify', [
            'otp' => $otp,
        ]);

        $verifyResponse->assertStatus(200);
        $this->assertEquals('2222222222', $user->fresh()->phone);
        $this->assertCount(0, $user->fresh()->tokens); // All tokens revoked
    }
}
