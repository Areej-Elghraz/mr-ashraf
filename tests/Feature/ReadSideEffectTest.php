<?php

namespace Tests\Feature;

use App\Models\About;
use App\Models\Category;
use App\Models\ContactInformation;
use App\Models\PlatformStatistic;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GET requests must not create or modify application/domain database state.
 */
class ReadSideEffectTest extends TestCase
{
    use RefreshDatabase;

    private array $writes = [];

    private function recordWrites(): void
    {
        $this->writes = [];

        DB::listen(function (QueryExecuted $query) {
            $sql = strtolower(ltrim($query->sql));

            // Sanctum's token usage update (last_used_at) is auth bookkeeping, not domain state.
            if (! str_starts_with($sql, 'select') && ! str_contains($sql, 'personal_access_tokens')) {
                $this->writes[] = $query->sql;
            }
        });
    }

    private function adminHeaders(): array
    {
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function emptyContactInformation(): array
    {
        return [
            'id' => null,
            'phone' => null,
            'whatsapp' => null,
            'email' => null,
            'address' => ['country' => null, 'city' => null, 'place' => null],
        ];
    }

    public function test_admin_contact_information_get_does_not_write_when_no_row_exists(): void
    {
        $headers = $this->adminHeaders();
        $this->recordWrites();

        $this->withHeaders($headers)->getJson('/api/v1/admin/platform/contact-information')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', $this->emptyContactInformation());

        $this->assertSame([], $this->writes);
        $this->assertSame(0, ContactInformation::query()->count());
    }

    public function test_public_contact_information_get_does_not_write_when_no_row_exists(): void
    {
        $this->recordWrites();

        $this->getJson('/api/v1/public/platform/contact-information')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', $this->emptyContactInformation());

        $this->assertSame([], $this->writes);
        $this->assertSame(0, ContactInformation::query()->count());
    }

    public function test_contact_information_get_returns_persisted_values_unchanged(): void
    {
        $row = ContactInformation::create([
            'phone' => '0100', 'whatsapp' => '0111', 'email' => 'info@example.com',
            'country' => 'Egypt', 'city' => 'Cairo', 'place' => 'Nasr City',
        ]);

        $this->recordWrites();

        $expected = [
            'id' => $row->id,
            'phone' => '0100',
            'whatsapp' => '0111',
            'email' => 'info@example.com',
            'address' => ['country' => 'Egypt', 'city' => 'Cairo', 'place' => 'Nasr City'],
        ];

        $this->getJson('/api/v1/public/platform/contact-information')->assertOk()->assertJsonPath('data', $expected);
        $this->withHeaders($this->adminHeaders())->getJson('/api/v1/admin/platform/contact-information')->assertOk()->assertJsonPath('data', $expected);

        $this->assertSame(1, ContactInformation::query()->count());
    }

    public function test_admin_contact_information_update_still_initializes_the_row(): void
    {
        $this->withHeaders($this->adminHeaders())->putJson('/api/v1/admin/platform/contact-information', [
            'phone' => '0100', 'whatsapp' => '0111', 'email' => 'info@example.com',
            'country' => 'Egypt', 'city' => 'Cairo', 'place' => 'Nasr City',
        ])->assertOk()->assertJsonPath('data.address.city', 'Cairo');

        $this->assertSame(1, ContactInformation::query()->count());
    }

    public function test_public_platform_statistics_get_does_not_write_and_stays_live(): void
    {
        Product::factory()->count(2)->create();
        About::create(['experience_start_year' => now()->year - 7]);

        $this->assertSame(0, PlatformStatistic::query()->count());
        $this->recordWrites();

        $this->getJson('/api/v1/public/platform/statistics')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertExactJson([
                'success' => true,
                'message' => 'تم جلب الإحصائيات بنجاح.',
                'data' => [
                    'years_of_experience' => 7,
                    'products_count' => 2,
                    'categories_count' => Category::count(),
                    'suppliers_count' => Supplier::count(),
                ],
            ]);

        $this->assertSame([], $this->writes);
        $this->assertSame(0, PlatformStatistic::query()->count());
    }

    public function test_public_platform_statistics_on_empty_platform(): void
    {
        $this->recordWrites();

        $this->getJson('/api/v1/public/platform/statistics')
            ->assertOk()
            ->assertJsonPath('data', [
                'years_of_experience' => 0,
                'products_count' => 0,
                'categories_count' => 0,
                'suppliers_count' => 0,
            ]);

        $this->assertSame([], $this->writes);
        $this->assertSame(0, PlatformStatistic::query()->count());
    }
}
