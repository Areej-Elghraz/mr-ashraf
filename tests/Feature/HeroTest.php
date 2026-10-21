<?php

namespace Tests\Feature;

use App\Models\Hero;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\RunsOrphanCleanup;
use Tests\TestCase;

/**
 * The single homepage Hero: always-present nullable singleton row, public / admin read,
 * first-save completeness, partial updates, validation, safe image replacement, the
 * hero_banners -> heroes migration, database-enforced single row and orphan cleanup.
 */
class HeroTest extends TestCase
{
    use RefreshDatabase;
    use RunsOrphanCleanup;

    private const ADMIN_URI = '/api/v1/admin/platform/hero';

    private const PUBLIC_URI = '/api/v1/public/platform/hero';

    private const EMPTY = ['title' => null, 'description' => null, 'image' => null];

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
    }

    protected function tearDown(): void
    {
        Hero::clearBootedModels();

        parent::tearDown();
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_10_09_000000_rename_hero_banners_to_heroes.php');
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
            'image' => UploadedFile::fake()->image('hero.jpg'),
        ], $overrides));
    }

    // ------------------------------------------------------------------ schema & setup

    public function test_fresh_install_has_exactly_one_nullable_hero_row(): void
    {
        $this->assertTrue(Schema::hasTable('heroes'));
        $this->assertFalse(Schema::hasTable('hero_banners'));

        $this->assertSame([Hero::SINGLETON_ID], Hero::query()->pluck('id')->all());
        $this->assertSame(self::EMPTY, Hero::sole()->only(['title', 'description', 'image']));

        foreach (['title', 'description', 'image'] as $column) {
            $this->assertTrue(collect(Schema::getColumns('heroes'))->firstWhere('name', $column)['nullable'], $column);
        }
    }

    public function test_the_database_allows_only_one_hero_row(): void
    {
        $row = ['title' => 't', 'description' => 'd', 'image' => 'heroes/x.jpg', 'created_at' => now(), 'updated_at' => now()];

        try {
            DB::table('heroes')->insert(['id' => 2] + $row);
            $this->fail('A second row id must be rejected by the database.');
        } catch (QueryException) {
        }

        try {
            DB::table('heroes')->where('id', 1)->update(['id' => 2]);
            $this->fail('Changing the id must be rejected by the database.');
        } catch (QueryException) {
        }

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('heroes')->insert(['id' => 1] + $row);
    }

    // ------------------------------------------------------------------ migration of existing data

    public function test_migrating_a_configured_legacy_table_preserves_data_and_moves_the_image(): void
    {
        $this->migration()->down();
        $this->assertTrue(Schema::hasTable('hero_banners'));
        $this->assertSame(0, DB::table('hero_banners')->count());

        Storage::disk('public')->put('hero_banners/abc.jpg', 'image-bytes');
        DB::table('hero_banners')->insert([
            'id' => 1, 'title' => 'عنوان قائم', 'description' => 'وصف قائم', 'image' => 'hero_banners/abc.jpg',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasTable('hero_banners'));
        $hero = Hero::sole();
        $this->assertSame(['title' => 'عنوان قائم', 'description' => 'وصف قائم', 'image' => 'heroes/abc.jpg'], $hero->only(['title', 'description', 'image']));
        Storage::disk('public')->assertMissing('hero_banners/abc.jpg');
        $this->assertSame('image-bytes', Storage::disk('public')->get('heroes/abc.jpg'));

        // Idempotent: running it again changes nothing.
        $this->migration()->up();
        $this->assertSame($hero->only(['title', 'description', 'image']), Hero::sole()->only(['title', 'description', 'image']));

        $this->getJson(self::PUBLIC_URI)->assertOk()->assertJsonPath('data.image', url('storage/heroes/abc.jpg'));
    }

    public function test_migrating_an_unconfigured_install_creates_the_null_row(): void
    {
        $this->migration()->down();
        $this->migration()->up();

        $this->assertSame(self::EMPTY, Hero::sole()->only(['title', 'description', 'image']));
    }

    public function test_a_missing_image_file_keeps_its_path_untouched(): void
    {
        $this->migration()->down();
        DB::table('hero_banners')->insert([
            'id' => 1, 'title' => 't', 'description' => 'd', 'image' => 'hero_banners/missing.jpg',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();

        $this->assertSame('hero_banners/missing.jpg', Hero::sole()->image);
    }

    public function test_rollback_restores_the_previous_schema_and_moves_the_image_back(): void
    {
        $this->configure()->assertOk();
        $path = Hero::sole()->image;

        $this->migration()->down();

        $this->assertFalse(Schema::hasTable('heroes'));
        $row = DB::table('hero_banners')->sole();
        $this->assertSame('hero_banners/'.basename($path), $row->image);
        Storage::disk('public')->assertExists($row->image);
        Storage::disk('public')->assertMissing($path);

        $this->migration()->up();
        $this->assertSame($path, Hero::sole()->image);
    }

    public function test_rollback_refuses_a_partially_empty_row_and_changes_nothing(): void
    {
        DB::table('heroes')->where('id', 1)->update(['title' => 'نص فقط']);

        try {
            $this->migration()->down();
            $this->fail('Rollback must refuse a partially empty Hero.');
        } catch (RuntimeException) {
        }

        $this->assertTrue(Schema::hasTable('heroes'));
        $this->assertSame('نص فقط', Hero::sole()->title);
    }

    // ------------------------------------------------------------------ reads

    public function test_public_get_returns_null_fields_before_configuration_never_null_data(): void
    {
        $this->getJson(self::PUBLIC_URI)
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'تم جلب بيانات الواجهة الرئيسية بنجاح.', 'data' => self::EMPTY]);
    }

    public function test_admin_get_returns_null_fields_before_configuration_without_writing(): void
    {
        $before = Hero::sole()->updated_at;

        $this->withToken($this->token)->getJson(self::ADMIN_URI)
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'تم جلب بيانات الواجهة الرئيسية بنجاح.', 'data' => self::EMPTY]);

        $this->assertSame(1, Hero::count());
        $this->assertEquals($before, Hero::sole()->updated_at);
    }

    public function test_public_and_admin_get_return_the_configured_hero(): void
    {
        $this->configure()->assertOk();
        $hero = Hero::sole();

        $expected = [
            'title' => 'أثاث فاخر لمنزلك',
            'description' => 'اكتشف أحدث تشكيلات الأثاث من أفضل الموردين',
            'image' => url('storage/'.$hero->image),
        ];

        $this->getJson(self::PUBLIC_URI)->assertOk()->assertJsonPath('data', $expected);
        $this->withToken($this->token)->getJson(self::ADMIN_URI)->assertOk()->assertJsonPath('data', $expected);
        $this->assertStringStartsWith('heroes/', $hero->image);
    }

    public function test_reads_still_return_an_object_if_the_row_was_removed_externally(): void
    {
        DB::table('heroes')->delete();

        $this->getJson(self::PUBLIC_URI)->assertOk()->assertJsonPath('data', self::EMPTY);
        $this->withToken($this->token)->getJson(self::ADMIN_URI)->assertOk()->assertJsonPath('data', self::EMPTY);
    }

    public function test_admin_endpoints_require_an_access_token(): void
    {
        $this->getJson(self::ADMIN_URI)->assertUnauthorized();
        $this->patchJson(self::ADMIN_URI, ['title' => 'x'])->assertUnauthorized();

        $refresh = User::factory()->create()->createToken('admin', ['refresh'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($refresh)->getJson(self::ADMIN_URI)->assertForbidden();
        $this->withToken($refresh)->patchJson(self::ADMIN_URI, ['title' => 'x'])->assertForbidden();

        $this->assertSame(self::EMPTY, Hero::sole()->only(['title', 'description', 'image']));
    }

    public function test_only_hero_routes_exist_for_this_feature(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->methods()[0].' '.$route->uri());

        $this->assertSame(
            ['GET api/v1/admin/platform/hero', 'GET api/v1/public/platform/hero', 'PATCH api/v1/admin/platform/hero'],
            $uris->filter(fn ($uri) => str_contains($uri, 'hero'))->sort()->values()->all()
        );

        $this->getJson('/api/v1/public/platform/hero-banner')->assertNotFound();
        $this->withToken($this->token)->getJson('/api/v1/admin/platform/hero-banner')->assertNotFound();
    }

    // ------------------------------------------------------------------ first save

    public function test_first_save_requires_all_three_fields_and_leaves_the_row_empty_otherwise(): void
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
        $this->assertSame(self::EMPTY, Hero::sole()->only(['title', 'description', 'image']));
        $this->assertSame([], Storage::disk('public')->allFiles('heroes'));
    }

    public function test_first_save_configures_the_existing_row(): void
    {
        $this->configure()
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تحديث الواجهة الرئيسية بنجاح.')
            ->assertJsonPath('data.title', 'أثاث فاخر لمنزلك')
            ->assertJsonStructure(['data' => ['title', 'description', 'image']]);

        $hero = Hero::sole();
        $this->assertSame(Hero::SINGLETON_ID, $hero->id);
        $this->assertTrue($hero->isConfigured());
        Storage::disk('public')->assertExists($hero->image);
    }

    public function test_a_removed_row_is_recreated_by_a_complete_save(): void
    {
        DB::table('heroes')->delete();

        $this->patchMultipart(['title' => 'عنوان'])->assertUnprocessable()->assertJsonValidationErrors(['description', 'image']);
        $this->assertSame(0, Hero::count());

        $this->configure()->assertOk();
        $this->assertSame([1], Hero::query()->pluck('id')->all());
    }

    public function test_concurrent_recreation_ends_with_one_row_holding_the_last_values(): void
    {
        DB::table('heroes')->delete();

        // A competing save already committed the row...
        Storage::disk('public')->put('heroes/competitor.jpg', 'x');
        DB::table('heroes')->insert([
            'id' => 1, 'title' => 'منافس', 'description' => 'وصف منافس', 'image' => 'heroes/competitor.jpg',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // ...but this request saw no row (validation + first lookup), like a concurrent request.
        $misses = 2;
        Hero::addGlobalScope('simulated_race', function ($query) use (&$misses) {
            if ($misses-- > 0) {
                $query->whereRaw('1 = 0');
            }
        });

        $this->configure()->assertOk()->assertJsonPath('data.title', 'أثاث فاخر لمنزلك');
        Hero::clearBootedModels();

        // The losing insert hit the single-row key and was retried as an update of the winner.
        $hero = Hero::sole();
        $this->assertSame('أثاث فاخر لمنزلك', $hero->title);
        Storage::disk('public')->assertExists($hero->image);
        Storage::disk('public')->assertMissing('heroes/competitor.jpg');
    }

    // ------------------------------------------------------------------ partial updates & validation

    public function test_partial_updates_keep_omitted_fields_and_the_image(): void
    {
        $this->configure()->assertOk();
        $image = Hero::sole()->image;

        $this->withToken($this->token)->patchJson(self::ADMIN_URI, ['title' => 'عنوان جديد'])
            ->assertOk()
            ->assertJsonPath('data.title', 'عنوان جديد')
            ->assertJsonPath('data.description', 'اكتشف أحدث تشكيلات الأثاث من أفضل الموردين');

        $this->patchMultipart(['description' => 'وصف جديد'])->assertOk();

        $hero = Hero::sole();
        $this->assertSame('عنوان جديد', $hero->title);
        $this->assertSame('وصف جديد', $hero->description);
        $this->assertSame($image, $hero->image);
        Storage::disk('public')->assertExists($image);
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

        $this->assertSame(str_repeat('ع', 30), Hero::sole()->title);
        $this->assertSame(str_repeat('و', 70), Hero::sole()->description);
    }

    public function test_explicit_null_blank_and_invalid_values_are_rejected_on_update(): void
    {
        $this->configure()->assertOk();

        foreach (['', '   ', null] as $blank) {
            $this->withToken($this->token)->patchJson(self::ADMIN_URI, ['title' => $blank, 'description' => $blank])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['title', 'description']);
        }

        $this->patchMultipart(['image' => ''])->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->withToken($this->token)->patchJson(self::ADMIN_URI, ['title' => ['array']])->assertUnprocessable()->assertJsonValidationErrors(['title']);

        $hero = Hero::sole();
        $this->assertSame('أثاث فاخر لمنزلك', $hero->title);
        $this->assertTrue($hero->isConfigured());
    }

    public function test_image_follows_the_shared_image_policy(): void
    {
        $this->configure(['image' => UploadedFile::fake()->image('big.jpg')->size(2049)])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->configure(['image' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->assertFalse(Hero::sole()->isConfigured());

        // SVG is not accepted (real file: content-based detection, as in production).
        $path = tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');
        $this->configure(['image' => new UploadedFile($path, 'logo.svg', null, null, true)])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->assertFalse(Hero::sole()->isConfigured());

        $this->configure(['image' => UploadedFile::fake()->image('logo.png')])->assertOk();
        $this->assertStringEndsWith('.png', Hero::sole()->image);
    }

    // ------------------------------------------------------------------ image replacement

    public function test_replacing_the_image_deletes_the_old_file_after_commit(): void
    {
        $this->configure()->assertOk();
        $old = Hero::sole()->image;

        $this->patchMultipart(['image' => UploadedFile::fake()->image('new.png')])->assertOk();

        $new = Hero::sole()->image;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertExists($new);
        Storage::disk('public')->assertMissing($old);
        $this->assertSame([$new], Storage::disk('public')->allFiles('heroes'));
    }

    public function test_a_failed_save_keeps_the_old_row_and_file_and_removes_the_new_file(): void
    {
        $this->configure()->assertOk();
        $before = Hero::sole()->only(['title', 'description', 'image']);

        Hero::saving(function () {
            throw new RuntimeException('Simulated database failure.');
        });

        $this->patchMultipart(['title' => 'لن يحفظ', 'image' => UploadedFile::fake()->image('new.jpg')])
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertSame($before, Hero::sole()->only(['title', 'description', 'image']));
        $this->assertSame([$before['image']], Storage::disk('public')->allFiles('heroes'));
    }

    public function test_old_image_survives_until_an_outer_transaction_commits(): void
    {
        $this->configure()->assertOk();
        $old = Hero::sole()->image;

        DB::beginTransaction();
        $this->patchMultipart(['image' => UploadedFile::fake()->image('new.jpg')])->assertOk();
        Storage::disk('public')->assertExists($old);
        DB::rollBack();

        $this->assertSame($old, Hero::sole()->image);
        Storage::disk('public')->assertExists($old);
    }

    // ------------------------------------------------------------------ orphan cleanup

    public function test_orphan_cleanup_keeps_the_active_hero_image(): void
    {
        $this->configure()->assertOk();
        $active = Hero::sole()->image;
        Storage::disk('public')->put('heroes/orphan.jpg', 'x');

        // A configured grace of 0 is clamped to the 24-hour minimum.
        config(['mr_ashraf.orphan_cleanup.grace_hours' => 0]);
        $this->assertSame('ok', $this->runApprovedOrphanCleanup()['status']);

        Storage::disk('public')->assertExists($active);
        Storage::disk('public')->assertMissing('heroes/orphan.jpg');
    }
}
