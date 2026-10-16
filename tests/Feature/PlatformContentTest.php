<?php

namespace Tests\Feature;

use App\Models\About;
use App\Models\AppLink;
use App\Models\Category;
use App\Models\ContactInformation;
use App\Models\Faq;
use App\Models\PlatformStatistic;
use App\Models\Product;
use App\Models\SocialLink;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'PlatformContentSeeder']);
    }

    public function test_seeders_are_idempotent()
    {
        // Run seeders again to ensure no duplicates
        $this->artisan('db:seed', ['--class' => 'PlatformContentSeeder']);

        $this->assertEquals(1, ContactInformation::count());
        $this->assertEquals(1, PlatformStatistic::count());
        $this->assertEquals(3, SocialLink::count());
        $this->assertEquals(2, AppLink::count());
    }

    public function test_public_can_view_contact_information()
    {
        $response = $this->getJson('/api/v1/public/platform/contact-information');
        $response->assertStatus(200)
            ->assertJsonStructure(['data' => ['id', 'phone', 'whatsapp', 'email', 'location']]);
    }

    public function test_admin_can_update_contact_information()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin_access', ['access'])->plainTextToken;

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->putJson('/api/v1/admin/platform/contact-information', [
                'phone' => '123456789',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('123456789', ContactInformation::first()->phone);
    }

    public function test_unauthorized_cannot_update_contact_information()
    {
        $response = $this->putJson('/api/v1/admin/platform/contact-information', [
            'phone' => '123456789',
        ]);

        $response->assertStatus(401);
    }

    public function test_public_statistics_calculates_years_of_experience_and_counts()
    {
        $about = About::firstOrCreate([]);
        $about->experience_start_year = now()->subYears(5)->year;
        $about->save();

        Product::factory()->count(3)->create();
        Supplier::factory()->count(2)->create();
        Category::factory()->count(4)->create();

        $response = $this->getJson('/api/v1/public/platform/statistics');
        $response->assertStatus(200)
            ->assertJsonPath('data.years_of_experience', 5)
            ->assertJsonPath('data.products_count', Product::count())
            // The 3 Products' Categories; the 4 empty Categories are not counted.
            ->assertJsonPath('data.categories_count', 3)
            ->assertJsonPath('data.suppliers_count', Supplier::count());
    }

    public function test_public_can_view_visible_social_links()
    {
        SocialLink::where('platform', 'facebook')->update(['is_visible' => false]);

        $response = $this->getJson('/api/v1/public/platform/social-links');
        $response->assertStatus(200)
            ->assertJsonCount(2, 'data'); // Should return 2 (x, instagram)
    }

    public function test_admin_can_update_social_link()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin_access', ['access'])->plainTextToken;

        $link = SocialLink::first();

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->putJson("/api/v1/admin/platform/social-links/{$link->id}", [
                'url' => 'https://facebook.com/mrashraf',
                'is_visible' => true,
            ]);

        $response->assertStatus(200);
        $this->assertEquals('https://facebook.com/mrashraf', $link->fresh()->url);
    }

    public function test_admin_can_manage_faqs()
    {
        $admin = User::factory()->create();
        $token = $admin->createToken('admin_access', ['access'])->plainTextToken;

        $response = $this->withHeaders(['Authorization' => "Bearer $token"])
            ->postJson('/api/v1/admin/platform/faqs', [
                'question' => 'How to buy?',
                'answer' => 'Just click buy.',
                'is_visible' => true,
            ]);

        $response->assertStatus(201);
        $faqId = $response->json('data.id');

        $this->assertEquals(1, Faq::count());

        $this->getJson('/api/v1/public/platform/faqs')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Update FAQ
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->putJson("/api/v1/admin/platform/faqs/{$faqId}", [
                'is_visible' => false,
            ])->assertStatus(200);

        $this->getJson('/api/v1/public/platform/faqs')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // Delete FAQ
        $this->withHeaders(['Authorization' => "Bearer $token"])
            ->deleteJson("/api/v1/admin/platform/faqs/{$faqId}")
            ->assertStatus(200);

        $this->assertEquals(0, Faq::count());
    }
}
