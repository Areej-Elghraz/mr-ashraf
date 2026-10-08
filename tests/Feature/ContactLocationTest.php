<?php

namespace Tests\Feature;

use App\Models\ContactInformation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Platform contact `location`: one free-form text that replaces the old structured address
 * (country / city / place), editable through the Admin Contact Information API and
 * returned by Admin and Public.
 */
class ContactLocationTest extends TestCase
{
    use RefreshDatabase;

    private const URI = '/api/v1/admin/platform/contact-information';

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_10_08_000002_replace_contact_address_with_location.php');
    }

    public function test_schema_has_location_and_no_structured_address(): void
    {
        $this->assertTrue(Schema::hasColumns('contact_information', ['phone', 'whatsapp', 'email', 'location']));

        foreach (['country', 'city', 'place'] as $removed) {
            $this->assertFalse(Schema::hasColumn('contact_information', $removed), $removed);
        }
    }

    public function test_location_is_set_on_first_update_and_returned_everywhere(): void
    {
        $expected = ['id' => 1, 'phone' => null, 'whatsapp' => null, 'email' => null, 'location' => 'مصر، دمياط، السنانية'];

        $this->withHeaders($this->headers)->putJson(self::URI, ['location' => 'مصر، دمياط، السنانية'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', $expected);

        $this->assertSame(1, ContactInformation::count());
        $this->getJson('/api/v1/public/platform/contact-information')->assertOk()->assertJsonPath('data', $expected);
        $this->withHeaders($this->headers)->getJson(self::URI)->assertOk()->assertJsonPath('data', $expected);
    }

    public function test_address_fields_are_gone_from_the_contract(): void
    {
        ContactInformation::create(['phone' => '0100', 'location' => 'مصر، دمياط']);

        // Old fields are not accepted as input and never come back in a response.
        $response = $this->withHeaders($this->headers)->putJson(self::URI, ['country' => 'x', 'city' => 'y', 'place' => 'z'])->assertOk();

        foreach ([$response->json('data'), $this->getJson('/api/v1/public/platform/contact-information')->json('data')] as $data) {
            foreach (['address', 'country', 'city', 'place'] as $removed) {
                $this->assertArrayNotHasKey($removed, $data);
            }
            $this->assertSame('مصر، دمياط', $data['location']);
        }
    }

    public function test_updating_other_fields_preserves_location_and_null_clears_it(): void
    {
        ContactInformation::create(['phone' => '0100', 'whatsapp' => '0111', 'email' => 'info@example.com', 'location' => 'مصر، دمياط، السنانية']);

        $this->withHeaders($this->headers)->putJson(self::URI, ['phone' => '0122'])
            ->assertOk()
            ->assertJsonPath('data.phone', '0122')
            ->assertJsonPath('data.location', 'مصر، دمياط، السنانية');

        $this->withHeaders($this->headers)->putJson(self::URI, ['location' => null])->assertOk()->assertJsonPath('data.location', null);
        $this->assertNull(ContactInformation::first()->location);
        $this->assertSame('info@example.com', ContactInformation::first()->email);
    }

    public function test_location_validation(): void
    {
        $this->withHeaders($this->headers)->putJson(self::URI, ['location' => str_repeat('م', 500)])
            ->assertOk()
            ->assertJsonPath('data.location', str_repeat('م', 500));

        $response = $this->withHeaders($this->headers)->putJson(self::URI, ['location' => str_repeat('م', 501)])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
            ->assertJsonValidationErrors(['location']);
        $this->assertStringContainsString('الموقع', $response->json('errors.location.0'));

        $this->withHeaders($this->headers)->putJson(self::URI, ['location' => ['not', 'text']])
            ->assertUnprocessable()->assertJsonValidationErrors(['location']);

        $this->assertSame(str_repeat('م', 500), ContactInformation::first()->location);
    }

    public function test_location_requires_admin_authentication(): void
    {
        $this->putJson(self::URI, ['location' => 'x'])->assertUnauthorized();
        $this->assertSame(0, ContactInformation::count());
    }

    // ------------------------------------------------------------------ data migration

    public function test_migration_combines_non_empty_address_parts_and_drops_the_columns(): void
    {
        $this->migration()->down();

        DB::table('contact_information')->insert([
            ['id' => 1, 'phone' => '0100', 'country' => 'مصر', 'city' => ' دمياط ', 'place' => 'السنانية', 'location' => null],
            ['id' => 2, 'phone' => '0111', 'country' => 'مصر', 'city' => '', 'place' => null, 'location' => null],
            ['id' => 3, 'phone' => '0122', 'country' => null, 'city' => null, 'place' => null, 'location' => 'موجود مسبقًا'],
            ['id' => 4, 'phone' => '0133', 'country' => null, 'city' => null, 'place' => null, 'location' => null],
        ]);

        $this->migration()->up();

        $this->assertSame([
            1 => 'مصر، دمياط، السنانية',
            2 => 'مصر',
            3 => 'موجود مسبقًا',
            4 => null,
        ], DB::table('contact_information')->orderBy('id')->pluck('location', 'id')->all());
        $this->assertSame(['0100', '0111', '0122', '0133'], DB::table('contact_information')->orderBy('id')->pluck('phone')->all());

        foreach (['country', 'city', 'place'] as $removed) {
            $this->assertFalse(Schema::hasColumn('contact_information', $removed));
        }
    }

    public function test_migration_aborts_without_changes_when_location_and_address_conflict(): void
    {
        $this->migration()->down();
        DB::table('contact_information')->insert(['id' => 1, 'country' => 'مصر', 'city' => null, 'place' => null, 'location' => 'نص موجود']);

        try {
            $this->migration()->up();
            $this->fail('The migration should abort on a conflict.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('row 1', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumns('contact_information', ['country', 'city', 'place']));
        $this->assertSame('نص موجود', DB::table('contact_information')->value('location'));
        $this->assertSame('مصر', DB::table('contact_information')->value('country'));
    }

    public function test_migration_aborts_instead_of_truncating_an_overlong_address(): void
    {
        $this->migration()->down();
        DB::table('contact_information')->insert(['id' => 1, 'country' => str_repeat('م', 250), 'city' => str_repeat('د', 250), 'place' => null, 'location' => null]);

        try {
            $this->migration()->up();
            $this->fail('The migration should abort on an overlong address.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('502 characters', $e->getMessage());
        }

        $this->assertNull(DB::table('contact_information')->value('location'));
        $this->assertTrue(Schema::hasColumn('contact_information', 'country'));
    }

    public function test_migration_down_restores_empty_columns_and_keeps_location(): void
    {
        ContactInformation::create(['location' => 'مصر، دمياط']);

        $this->migration()->down();

        $this->assertTrue(Schema::hasColumns('contact_information', ['country', 'city', 'place']));
        $this->assertSame('مصر، دمياط', DB::table('contact_information')->value('location'));
        $this->assertNull(DB::table('contact_information')->value('country'));
    }
}
