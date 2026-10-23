<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Faq;
use App\Models\Hero;
use App\Models\PlatformNotification;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\CatalogReadinessResult;
use Database\Seeders\Dev\DevDataSeeder;
use Database\Seeders\GovernorateSeeder;
use Database\Seeders\PlatformContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * The development / Postman seed data: realistic, idempotent, created through the real Form
 * Requests and services, and harmless to the existing Admin.
 */
class DevDataSeederTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Mail::fake();
        Http::fake();
        $this->seed([GovernorateSeeder::class, PlatformContentSeeder::class]);
        $this->admin = User::factory()->create(['email' => 'owner@example.com', 'password' => Hash::make('owner-password-1')]);
        $this->admin->createToken('admin_access', ['access']);
    }

    private function seedDev(): void
    {
        $this->seed(DevDataSeeder::class);
    }

    private function supplier(string $name): Supplier
    {
        return Supplier::withTrashed()->where('name', DevDataSeeder::MARK.' '.$name)->firstOrFail();
    }

    public function test_it_seeds_the_documented_scenarios(): void
    {
        $this->seedDev();

        $this->assertSame(16, Category::withTrashed()->where('name', 'like', DevDataSeeder::MARK.'%')->count());
        $this->assertSame(6, Supplier::withTrashed()->where('name', 'like', DevDataSeeder::MARK.'%')->count());
        $this->assertSame(39, Product::withTrashed()->where('name', 'like', DevDataSeeder::MARK.'%')->count());
        $this->assertSame(4, Faq::query()->where('question', 'like', DevDataSeeder::MARK.'%')->count());

        // Trash: the deleted supplier with its two products (cascade), one self-deleted
        // product and one self-deleted Child category.
        $this->assertTrue($this->supplier('معرض قديم')->trashed());
        $this->assertSame(3, Product::onlyTrashed()->count());
        $this->assertSame(1, Category::onlyTrashed()->count());

        // Hidden: one supplier, one Parent, four products of الرواد (+ inherited ones).
        $this->assertFalse($this->supplier('معرض الفخامة')->is_visible);
        $this->assertFalse(Category::where('name', DevDataSeeder::MARK.' ديكور')->firstOrFail()->is_visible);

        // Public counts follow the public eligibility (28 = 10 + 8 + 5 + 5).
        $this->getJson('/api/v1/public/platform/statistics')->assertOk()
            ->assertJsonPath('data.products_count', 28)
            ->assertJsonPath('data.suppliers_count', 4);

        // Every product has exactly one primary image.
        Product::withTrashed()->with('images')->get()->each(
            fn (Product $p) => $this->assertSame(1, $p->images->where('is_primary', true)->count(), $p->name)
        );

        // Platform content was empty, so it is filled.
        $this->assertTrue(Hero::current()->isConfigured());
    }

    public function test_catalog_readiness_scenarios(): void
    {
        $this->seedDev();
        config(['mr_ashraf.catalog.enabled' => true]);
        $readiness = app(CatalogReadiness::class);

        $this->assertTrue($readiness->evaluate($this->supplier('معرض النور للأثاث')->id)->available);
        $this->assertTrue($readiness->evaluate($this->supplier('دمياط هاوس')->id)->available);

        $amal = $readiness->evaluate($this->supplier('معرض الأمل')->id);
        $this->assertFalse($amal->available);
        $this->assertSame([CatalogReadinessResult::NOT_ENOUGH_PRODUCTS], $amal->reasons);

        $rowad = $readiness->evaluate($this->supplier('الرواد للأثاث')->id);
        $this->assertSame([CatalogReadinessResult::NOT_ENOUGH_PRODUCTS], $rowad->reasons);
        $this->assertSame(5, $rowad->eligibleProductsCount);

        $this->assertSame([CatalogReadinessResult::SUPPLIER_UNAVAILABLE], $readiness->evaluate($this->supplier('معرض الفخامة')->id)->reasons);
    }

    public function test_notifications_follow_the_publication_rules(): void
    {
        $this->seedDev();

        // Published and still current: two verified visible suppliers and three products whose
        // Featured window contains now. The cancelled one, the future and the past window are not.
        $this->getJson('/api/v1/public/notifications?paginate=0&limit=16')->assertOk()
            ->assertJsonPath('meta.total_count', 5);
        // Nothing was pushed: every row is still pending (no FCM call).
        $this->assertSame(0, PlatformNotification::query()->where('push_state', '!=', PlatformNotification::PUSH_PENDING)->count());
    }

    public function test_reruns_are_idempotent_and_the_admin_is_untouched(): void
    {
        $passwordHash = $this->admin->password;
        $tokens = $this->admin->tokens()->pluck('token')->all();

        $this->seedDev();
        $counts = [Category::withTrashed()->count(), Supplier::withTrashed()->count(), Product::withTrashed()->count(), Faq::count(), PlatformNotification::count()];
        $files = count(Storage::disk('public')->allFiles());

        $this->seedDev();

        $this->assertSame($counts, [Category::withTrashed()->count(), Supplier::withTrashed()->count(), Product::withTrashed()->count(), Faq::count(), PlatformNotification::count()]);
        $this->assertSame($files, count(Storage::disk('public')->allFiles()));

        $this->assertSame(1, User::count());
        $this->admin->refresh();
        $this->assertSame('owner@example.com', $this->admin->email);
        $this->assertSame($passwordHash, $this->admin->password);
        $this->assertSame($tokens, $this->admin->tokens()->pluck('token')->all());

        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_seeded_images_are_new_files_and_existing_files_are_untouched(): void
    {
        $disk = Storage::disk('public');
        $disk->put('product_images/owner.jpg', 'owner-bytes');
        $disk->put('suppliers/logos/owner.png', 'owner-logo');

        $this->seedDev();

        $this->assertSame('owner-bytes', $disk->get('product_images/owner.jpg'));
        $this->assertSame('owner-logo', $disk->get('suppliers/logos/owner.png'));

        $referenced = collect()
            ->merge(Product::withTrashed()->with('images')->get()->flatMap->images->pluck('path'))
            ->merge(Supplier::withTrashed()->get()->flatMap(fn (Supplier $s) => [$s->getRawOriginal('logo'), $s->getRawOriginal('cover'), $s->getRawOriginal('catalog_cover')]))
            ->merge(Category::withTrashed()->get()->flatMap(fn (Category $c) => [$c->getRawOriginal('image'), $c->getRawOriginal('catalog_cover')]))
            ->filter();

        $this->assertNotContains('product_images/owner.jpg', $referenced);
        $this->assertNotContains('suppliers/logos/owner.png', $referenced);
        $this->assertSame($referenced->count(), $referenced->unique()->count(), 'every seeded record owns its own file');
        $referenced->each(function (string $path) use ($disk) {
            $this->assertTrue($disk->exists($path), $path);
            $this->assertNotFalse(getimagesizefromstring($disk->get($path)), $path);
        });
    }

    public function test_existing_platform_content_is_never_overwritten(): void
    {
        Hero::query()->whereKey(Hero::SINGLETON_ID)->update(['title' => 'عنوان المالك', 'description' => 'وصف المالك', 'image' => 'heroes/owner.jpg']);

        $this->seedDev();

        $hero = Hero::current();
        $this->assertSame('عنوان المالك', $hero->title);
        $this->assertSame('heroes/owner.jpg', $hero->image);
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        app(DevDataSeeder::class)->run();
    }
}
