<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_with_email()
    {
        $user = User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'admin@test.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => ['access_token', 'remember_token', 'user']]);
    }

    public function test_admin_can_login_with_phone()
    {
        $user = User::factory()->create([
            'phone' => '1234567890',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => '1234567890',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
    }

    public function test_login_rejects_invalid_credentials()
    {
        User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'admin@test.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['identifier']);
    }

    public function test_login_revokes_previous_tokens()
    {
        $user = User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        $user->createToken('old_token');

        $this->assertCount(1, $user->tokens);

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'admin@test.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->assertCount(2, $user->fresh()->tokens); // New Access + Remember tokens
    }

    public function test_failed_login_does_not_revoke_previous_tokens()
    {
        $user = User::factory()->create([
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
        ]);

        $user->createToken('old_token');

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'admin@test.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(422);
        $this->assertCount(1, $user->fresh()->tokens); // The old token should still exist
    }

    public function test_can_refresh_token_with_remember_token()
    {
        $user = User::factory()->create();
        $token = $user->createToken('admin_remember', ['refresh'])->plainTextToken;
        $user->createToken('admin_access', ['access']);

        $this->assertCount(2, $user->tokens);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/refresh');

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => ['access_token', 'remember_token']]);

        // The old tokens should be deleted and exactly 2 new ones should exist
        $this->assertCount(2, $user->fresh()->tokens);
    }

    public function test_cannot_refresh_token_with_access_token()
    {
        $user = User::factory()->create();
        $token = $user->createToken('admin_access', ['access'])->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/refresh');

        $response->assertStatus(403);
    }

    public function test_can_get_me_with_access_token()
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['access']);

        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
            ->assertJsonPath('data.user.email', $user->email);
    }

    public function test_cannot_get_me_with_remember_token()
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['refresh']);

        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(403);
    }

    public function test_can_logout()
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['access']);

        $response = $this->postJson('/api/v1/auth/logout');

        $response->assertStatus(200);
        $this->assertCount(0, $user->fresh()->tokens);
    }
}
