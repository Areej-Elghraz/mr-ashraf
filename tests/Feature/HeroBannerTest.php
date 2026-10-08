<?php

namespace Tests\Feature;

use App\Models\HeroBanner;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * The single homepage Hero Banner: public / admin read, first-save creation, partial updates,
 * validation, safe image replacement, database-enforced single row and orphan cleanup.
 */
class HeroBannerTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_URI = '/api/v1/admin/platform/hero-banner';

    private const PUBLIC_URI = '/api/v1/public/platform/hero-banner';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
    }

    protected function tearDown(): void
    {
        HeroBanner::clearBootedModels();

        parent::tearDown();
    }

    private function patchMultipart(array $data): TestResponse
    {
        return $this->withToken($this->token)->post(self::ADMIN_URI, array_merge(['_method' => 'PATCH'], $data), ['Accept' => 'application/json']);
    }

    private function configure(array $overrides = []): TestResponse
    {
        return $this->patchMultipart(array_merge([
            'title' => 'أثاث فاخر لمنزلك',
            'description' => 'اكتشف أحدث تشكيلات الأثاث من أفضل الموردين',
            'image' => UploadedFile::fake()->image('banner.jpg'),
        ], $overrides));
    }

    // ------------------------------------------------------------------ reads

    public function test_public_get_returns_null_data_before_configuration_and_writes_nothing(): void
    {
        $this->getJson(self::PUBLIC_URI)
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'تم جلب البانر الرئيسي بنجاح.', 'data' => null]);

        $this->assertSame(0, HeroBanner::count());
    }

    public function test_admin_get_returns_empty_form_fields_before_configuration_and_writes_nothing(): void
    {
        $this->withToken($this->token)->getJson(self::ADMIN_URI)
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'تم جلب البانر الرئيسي بنجاح.',
                'data' => ['title' => null, 'description' => null, 'image' => null],
            ]);

        $this->assertSame(0, HeroBanner::count());
    }

    public function test_public_and_admin_get_return_the_configured_banner(): void
    {
        $this->configure()->assertOk();
        $banner = HeroBanner::current();

        $expected = [
            'title' => 'أثاث فاخر لمنزلك',
            'description' => 'اكتشف أحدث تشكيلات الأثاث من أفضل الموردين',
            'image' => url('storage/'.$banner->image),
        ];

        $this->getJson(self::PUBLIC_URI)->assertOk()->assertJsonPath('data', $expected);
        $this->withToken($this->token)->getJson(self::ADMIN_URI)->assertOk()->assertJsonPath('data', $expected);
        $this->assertStringStartsWith('hero_banners/', $banner->image);
    }

    public function test_admin_endpoints_require_an_access_token(): void
    {
        $this->getJson(self::ADMIN_URI)->assertUnauthorized();
        $this->patchJson(self::ADMIN_URI, ['title' => 'x'])->assertUnauthorized();

        $refresh = User::factory()->create()->createToken('admin', ['refresh'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($refresh)->getJson(self::ADMIN_URI)->assertForbidden();
        $this->withToken($refresh)->patchJson(self::ADMIN_URI, ['title' => 'x'])->assertForbidden();

        $this->assertSame(0, HeroBanner::count());
    }

    // ------------------------------------------------------------------ first save

    public function test_first_save_requires_all_three_fields_and_creates_nothing_otherwise(): void
    {
        $cases = [
            'title' => ['description' => 'وصف', 'image' => UploadedFile::fake()->image('b.jpg')],
            'description' => ['title' => 'عنوان', 'image' => UploadedFile::fake()->image('b.jpg')],
            'image' => ['title' => 'عنوان', 'description' => 'وصف'],
        ];

        foreach ($cases as $missing => $payload) {
            $response = $this->patchMultipart($payload)
                ->assertUnprocessable()
                ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
                ->assertJsonValidationErrors([$missing]);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $response->json("errors.{$missing}.0"));
        }

        $this->assertStringContainsString('العنوان', $this->patchMultipart([])->json('errors.title.0'));
        $this->assertSame(0, HeroBanner::count());
        $this->assertSame([], Storage::disk('public')->allFiles('hero_banners'));
    }

    public function test_first_save_creates_the_complete_banner(): void
    {
        $this->configure()
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تحديث البانر الرئيسي بنجاح.')
            ->assertJsonPath('data.title', 'أثاث فاخر لمنزلك')
            ->assertJsonStructure(['data' => ['title', 'description', 'image']]);

        $banner = HeroBanner::sole();
        $this->assertSame(HeroBanner::SINGLETON_ID, $banner->id);
        Storage::disk('public')->assertExists($banner->image);
    }

    // ------------------------------------------------------------------ partial updates & validation

    public function test_partial_updates_keep_omitted_fields_and_the_image(): void
    {
        $this->configure()->assertOk();
        $image = HeroBanner::current()->image;

        $this->withToken($this->token)->patchJson(self::ADMIN_URI, ['title' => 'عنوان جديد'])
            ->assertOk()
            ->assertJsonPath('data.title', 'عنوان جديد')
            ->assertJsonPath('data.description', 'اكتشف أحدث تشكيلات الأثاث من أفضل الموردين');

        $this->patchMultipart(['description' => 'وصف جديد'])->assertOk();

        $banner = HeroBanner::current();
        $this->assertSame('عنوان جديد', $banner->title);
        $this->assertSame('وصف جديد', $banner->description);
        $this->assertSame($image, $banner->image);
        Storage::disk('public')->assertExists($image);
        $this->assertSame(1, HeroBanner::count());
    }

    public function test_arabic_character_limits_for_title_and_description(): void
    {
        $this->configure()->assertOk();

        $this->withToken($this->token)->patchJson(self::ADMIN_URI, ['title' => str_repeat('ع', 30), 'description' => str_repeat('و', 70)])->assertOk();

        $response = $this->withToken($this->token)->patchJson(self::ADMIN_URI, ['title' => str_repeat('ع', 31), 'description' => str_repeat('و', 71)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'description']);
        $this->assertStringContainsString('30', $response->json('errors.title.0'));
        $this->assertStringContainsString('70', $response->json('errors.description.0'));

        $this->assertSame(str_repeat('ع', 30), HeroBanner::current()->title);
        $this->assertSame(str_repeat('و', 70), HeroBanner::current()->description);
    }

    public function test_empty_null_and_whitespace_values_are_rejected_on_update(): void
    {
        $this->configure()->assertOk();

        foreach (['', '   ', null] as $blank) {
            $this->withToken($this->token)->patchJson(self::ADMIN_URI, ['title' => $blank, 'description' => $blank])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['title', 'description']);
        }

        $this->patchMultipart(['image' => ''])->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->withToken($this->token)->patchJson(self::ADMIN_URI, ['title' => ['array']])->assertUnprocessable()->assertJsonValidationErrors(['title']);

        $banner = HeroBanner::current();
        $this->assertSame('أثاث فاخر لمنزلك', $banner->title);
        $this->assertNotEmpty($banner->image);
    }

    public function test_image_follows_the_shared_image_policy(): void
    {
        $this->configure(['image' => UploadedFile::fake()->image('big.jpg')->size(2049)])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->configure(['image' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->assertSame(0, HeroBanner::count());

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');
        $this->configure(['image' => $svg])->assertOk();
        $this->assertStringEndsWith('.svg', HeroBanner::current()->image);
    }

    // ------------------------------------------------------------------ image replacement

    public function test_replacing_the_image_deletes_the_old_file_after_commit(): void
    {
        $this->configure()->assertOk();
        $old = HeroBanner::current()->image;

        $this->patchMultipart(['image' => UploadedFile::fake()->image('new.png')])->assertOk();

        $new = HeroBanner::current()->image;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertExists($new);
        Storage::disk('public')->assertMissing($old);
        $this->assertSame([$new], Storage::disk('public')->allFiles('hero_banners'));
    }

    public function test_a_failed_save_keeps_the_old_row_and_file_and_removes_the_new_file(): void
    {
        $this->configure()->assertOk();
        $before = HeroBanner::current()->only(['title', 'description', 'image']);

        HeroBanner::saving(function () {
            throw new RuntimeException('Simulated database failure.');
        });

        $this->patchMultipart(['title' => 'لن يحفظ', 'image' => UploadedFile::fake()->image('new.jpg')])
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertSame($before, HeroBanner::current()->only(['title', 'description', 'image']));
        $this->assertSame([$before['image']], Storage::disk('public')->allFiles('hero_banners'));
    }

    public function test_old_image_survives_until_an_outer_transaction_commits(): void
    {
        $this->configure()->assertOk();
        $old = HeroBanner::current()->image;

        DB::beginTransaction();
        $this->patchMultipart(['image' => UploadedFile::fake()->image('new.jpg')])->assertOk();
        Storage::disk('public')->assertExists($old);
        DB::rollBack();

        // Rolled back: the old row and its file are intact.
        $this->assertSame($old, HeroBanner::current()->image);
        Storage::disk('public')->assertExists($old);
    }

    // ------------------------------------------------------------------ single row & concurrency

    public function test_the_database_allows_only_one_banner_row(): void
    {
        $this->configure()->assertOk();
        $this->configure()->assertOk();
        $this->assertSame(1, HeroBanner::count());

        $row = ['title' => 't', 'description' => 'd', 'image' => 'hero_banners/x.jpg', 'created_at' => now(), 'updated_at' => now()];

        try {
            DB::table('hero_banners')->insert(['id' => 2] + $row);
            $this->fail('A second row id must be rejected by the database.');
        } catch (QueryException) {
        }

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('hero_banners')->insert(['id' => 1] + $row);
    }

    public function test_concurrent_first_saves_end_with_one_row_holding_the_last_values(): void
    {
        // A competing first save already committed the row...
        Storage::disk('public')->put('hero_banners/competitor.jpg', 'x');
        DB::table('hero_banners')->insert([
            'id' => 1, 'title' => 'منافس', 'description' => 'وصف منافس', 'image' => 'hero_banners/competitor.jpg',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // ...but this request saw "no banner" (validation + first lookup), like a concurrent request.
        $misses = 2;
        HeroBanner::addGlobalScope('simulated_race', function ($query) use (&$misses) {
            if ($misses-- > 0) {
                $query->whereRaw('1 = 0');
            }
        });

        $this->configure()->assertOk()->assertJsonPath('data.title', 'أثاث فاخر لمنزلك');
        HeroBanner::clearBootedModels();

        // The losing insert hit the single-row key and was retried as an update of the winner.
        $banner = HeroBanner::sole();
        $this->assertSame('أثاث فاخر لمنزلك', $banner->title);
        Storage::disk('public')->assertExists($banner->image);
        Storage::disk('public')->assertMissing('hero_banners/competitor.jpg');
    }

    // ------------------------------------------------------------------ orphan cleanup

    public function test_orphan_cleanup_keeps_the_active_banner_image(): void
    {
        $this->configure()->assertOk();
        $active = HeroBanner::current()->image;
        Storage::disk('public')->put('hero_banners/orphan.jpg', 'x');

        config(['mr_ashraf.orphan_file_grace_hours' => 0]);
        Artisan::call('files:clean-orphans');

        Storage::disk('public')->assertExists($active);
        Storage::disk('public')->assertMissing('hero_banners/orphan.jpg');
    }
}
