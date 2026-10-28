<?php

namespace Tests\Feature;

use App\Models\Governorate;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\GovernorateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GovernorateArabicNamesTest extends TestCase
{
    use RefreshDatabase;

    /** Fresh-schema assertions require reset auto-increment values on MariaDB too. */
    protected function beforeRefreshingDatabase(): void
    {
        RefreshDatabaseState::$migrated = false;
    }

    private const ENGLISH = [
        'Cairo', 'Giza', 'Alexandria', 'Dakahlia', 'Red Sea', 'Beheira',
        'Fayoum', 'Gharbiya', 'Ismailia', 'Menofia', 'Minya', 'Qaliubiya',
        'New Valley', 'Suez', 'Aswan', 'Assiut', 'Beni Suef', 'Port Said',
        'Damietta', 'Sharkia', 'South Sinai', 'Kafr Al sheikh', 'Matrouh',
        'Luxor', 'Qena', 'North Sinai', 'Sohag',
    ];

    private function migration(): object
    {
        return require database_path('migrations/2026_10_02_000000_rename_governorates_to_arabic.php');
    }

    private function seedLegacyEnglish(): void
    {
        foreach (self::ENGLISH as $name) {
            Governorate::create(['name' => $name]);
        }
    }

    public function test_fresh_install_seeds_the_canonical_arabic_names(): void
    {
        $this->seed(GovernorateSeeder::class);

        $this->assertSame(GovernorateSeeder::NAMES, Governorate::orderBy('id')->pluck('name')->all());
        $this->assertCount(27, GovernorateSeeder::NAMES);

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $response = $this->withToken($token)->getJson('/api/v1/admin/governorates')->assertOk()->assertJsonCount(27, 'data');
        $this->assertSame(['id' => 1, 'name' => 'القاهرة'], $response->json('data.0'));
        $this->assertSame(['id' => 27, 'name' => 'سوهاج'], $response->json('data.26'));
    }

    public function test_existing_english_rows_are_renamed_in_place_keeping_ids_and_delivery_areas(): void
    {
        $this->seedLegacyEnglish();
        $idsBefore = Governorate::orderBy('id')->pluck('id', 'name')->all();

        $product = Product::factory()->create(['delivery_available' => true]);
        $product->deliveryAreas()->sync([$idsBefore['Cairo'], $idsBefore['Sohag']]);

        $this->migration()->up();

        $this->assertSame(27, Governorate::count());
        $this->assertSame(GovernorateSeeder::NAMES, Governorate::orderBy('id')->pluck('name')->all());
        $this->assertSame($idsBefore['Cairo'], Governorate::where('name', 'القاهرة')->value('id'));
        $this->assertSame($idsBefore['Sohag'], Governorate::where('name', 'سوهاج')->value('id'));
        $this->assertEqualsCanonicalizing(['القاهرة', 'سوهاج'], $product->deliveryAreas()->pluck('name')->all());

        // Seeding afterwards creates no duplicates.
        $this->seed(GovernorateSeeder::class);
        $this->assertSame(27, Governorate::count());

        // Re-running the migration is a no-op.
        $this->migration()->up();
        $this->assertSame(GovernorateSeeder::NAMES, Governorate::orderBy('id')->pluck('name')->all());
    }

    public function test_both_spellings_present_are_merged_without_losing_or_duplicating_delivery_areas(): void
    {
        $english = Governorate::create(['name' => 'Cairo']);
        $arabic = Governorate::create(['name' => 'القاهرة']);

        $onBoth = Product::factory()->create();
        $onEnglishOnly = Product::factory()->create();
        $onBoth->deliveryAreas()->sync([$english->id, $arabic->id]);
        $onEnglishOnly->deliveryAreas()->sync([$english->id]);

        $this->migration()->up();

        $this->assertNull(Governorate::find($english->id));
        $this->assertSame(1, Governorate::where('name', 'القاهرة')->count());
        $this->assertSame([$arabic->id], $onBoth->deliveryAreas()->pluck('governorates.id')->all());
        $this->assertSame([$arabic->id], $onEnglishOnly->deliveryAreas()->pluck('governorates.id')->all());
        $this->assertSame(0, DB::table('product_delivery_areas')->where('governorate_id', $english->id)->count());
    }

    public function test_down_restores_the_english_names_in_place(): void
    {
        $this->seedLegacyEnglish();
        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame(self::ENGLISH, Governorate::orderBy('id')->pluck('name')->all());
    }
}
