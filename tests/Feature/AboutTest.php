<?php

namespace Tests\Feature;

use App\Models\About;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AboutTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_about()
    {
        Storage::fake('public');
        $admin = User::factory()->create();

        Sanctum::actingAs($admin, ['access']);

        // About must end with an image: an existing one is preserved when omitted.
        About::create(['image' => 'about/existing.jpg']);

        $response = $this->patchJson('/api/v1/admin/platform/about', [
            'name' => 'Ashraf',
            'bio' => 'A great bio',
            'experience_start_year' => 2010,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Ashraf')
            ->assertJsonPath('data.experience_start_year', 2010);

        $this->assertDatabaseHas('abouts', [
            'name' => 'Ashraf',
            'experience_start_year' => 2010,
        ]);
    }

    public function test_public_can_view_about_with_years_of_experience()
    {
        About::create([
            'name' => 'Ashraf',
            'bio' => 'Bio',
            'experience_start_year' => now()->year - 10,
        ]);

        $response = $this->getJson('/api/v1/public/platform/about');

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Ashraf')
            ->assertJsonPath('data.years_of_experience', 10);
    }
}
