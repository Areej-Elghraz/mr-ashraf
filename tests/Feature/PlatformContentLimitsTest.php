<?php

namespace Tests\Feature;

use App\Models\About;
use App\Models\Faq;
use App\Models\SocialLink;
use App\Models\User;
use App\Services\OtpService;
use Database\Seeders\PlatformContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Shared input limits (config mr_ashraf.validation): FAQ question / answer, About bio, link
 * URLs — boundary, max + 1, nullable / required, unchanged legacy values on Update, and the
 * rules follow the configuration. Errors keep the standard 422 envelope.
 */
class PlatformContentLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['access']);
    }

    public function test_faq_create_limits(): void
    {
        $ok = $this->postJson('/api/v1/admin/platform/faqs', ['question' => str_repeat('س', 255), 'answer' => str_repeat('ج', 2000)])->assertCreated();
        $this->assertSame(2000, mb_strlen(Faq::findOrFail($ok->json('data.id'))->answer));

        $this->postJson('/api/v1/admin/platform/faqs', ['question' => 'سؤال؟', 'answer' => str_repeat('ج', 2001)])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('answer');
        $this->postJson('/api/v1/admin/platform/faqs', ['question' => str_repeat('س', 256), 'answer' => 'إجابة'])
            ->assertStatus(422)->assertJsonValidationErrors('question');
        $this->postJson('/api/v1/admin/platform/faqs', ['question' => 'سؤال؟'])
            ->assertStatus(422)->assertJsonValidationErrors('answer');
    }

    public function test_faq_update_limits_and_legacy_answer(): void
    {
        $faq = Faq::create(['question' => 'سؤال؟', 'answer' => 'إجابة', 'is_visible' => true]);

        $this->patchJson("/api/v1/admin/platform/faqs/{$faq->id}", ['answer' => str_repeat('ج', 2000)])->assertOk();
        $this->patchJson("/api/v1/admin/platform/faqs/{$faq->id}", ['answer' => str_repeat('ج', 2001)])
            ->assertStatus(422)->assertJsonValidationErrors('answer');
        // Omitted => untouched (sometimes).
        $this->patchJson("/api/v1/admin/platform/faqs/{$faq->id}", ['is_visible' => false])->assertOk();

        // A legacy answer longer than the limit stays editable while unchanged; any change must fit.
        $legacy = str_repeat('ق', 2500);
        DB::table('faqs')->where('id', $faq->id)->update(['answer' => $legacy]);
        $this->putJson("/api/v1/admin/platform/faqs/{$faq->id}", ['question' => 'سؤال جديد؟', 'answer' => $legacy])->assertOk();
        $this->assertSame($legacy, $faq->fresh()->answer);
        $this->putJson("/api/v1/admin/platform/faqs/{$faq->id}", ['answer' => $legacy.'!'])
            ->assertStatus(422)->assertJsonValidationErrors('answer');
    }

    public function test_about_bio_limits_and_legacy_bio(): void
    {
        About::create(['image' => 'about/existing.jpg']);

        $this->patchJson('/api/v1/admin/platform/about', ['bio' => str_repeat('ب', 5000)])->assertOk();
        $this->patchJson('/api/v1/admin/platform/about', ['bio' => str_repeat('ب', 5001)])
            ->assertStatus(422)->assertJsonValidationErrors('bio');
        $this->patchJson('/api/v1/admin/platform/about', ['bio' => null])->assertOk()->assertJsonPath('data.bio', null);
        $this->patchJson('/api/v1/admin/platform/about', ['name' => str_repeat('ن', 256)])
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $legacy = str_repeat('ق', 6000);
        DB::table('abouts')->update(['bio' => $legacy]);
        $this->patchJson('/api/v1/admin/platform/about', ['name' => 'م. أشرف', 'bio' => $legacy])->assertOk();
        $this->patchJson('/api/v1/admin/platform/about', ['bio' => $legacy.'!'])
            ->assertStatus(422)->assertJsonValidationErrors('bio');
    }

    public function test_link_url_limit(): void
    {
        $this->seed(PlatformContentSeeder::class);
        $link = SocialLink::firstOrFail();
        $base = 'https://example.com/';

        $this->putJson("/api/v1/admin/platform/social-links/{$link->id}", ['url' => $base.str_repeat('a', 255 - strlen($base)), 'is_visible' => true])->assertOk();
        $this->putJson("/api/v1/admin/platform/social-links/{$link->id}", ['url' => $base.str_repeat('a', 256 - strlen($base)), 'is_visible' => true])
            ->assertStatus(422)->assertJsonValidationErrors('url');
    }

    public function test_rules_follow_the_shared_configuration(): void
    {
        config(['mr_ashraf.validation.faq_answer_max' => 10, 'mr_ashraf.validation.about_bio_max' => 5]);
        About::create(['image' => 'about/existing.jpg']);

        $this->postJson('/api/v1/admin/platform/faqs', ['question' => 'سؤال؟', 'answer' => str_repeat('ج', 11)])
            ->assertStatus(422)->assertJsonValidationErrors('answer');
        $this->postJson('/api/v1/admin/platform/faqs', ['question' => 'سؤال؟', 'answer' => str_repeat('ج', 10)])->assertCreated();
        $this->patchJson('/api/v1/admin/platform/about', ['bio' => str_repeat('ب', 6)])
            ->assertStatus(422)->assertJsonValidationErrors('bio');

        $this->getJson('/api/v1/admin/validation-limits')->assertOk()
            ->assertJsonPath('data.faq.answer_max_length', 10)
            ->assertJsonPath('data.about.bio_max_length', 5);
    }

    public function test_otp_length_is_shared_by_generation_and_validation(): void
    {
        $this->assertSame(6, OtpService::OTP_LENGTH);
        $this->getJson('/api/v1/admin/validation-limits')->assertJsonPath('data.auth.otp_length', OtpService::OTP_LENGTH);

        $this->postJson('/api/v1/auth/verify-otp', ['identifier' => 'x@example.com', 'otp' => '12345'])
            ->assertStatus(422)->assertJsonValidationErrors('otp');
    }
}
