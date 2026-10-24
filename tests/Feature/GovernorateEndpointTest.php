<?php

namespace Tests\Feature;

use App\Models\Governorate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GovernorateEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const URI = '/api/v1/admin/governorates';

    private function adminHeaders(array $abilities = ['access']): array
    {
        $token = User::factory()->create()->createToken('admin', $abilities)->plainTextToken;

        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    public function test_lists_governorates_for_the_admin_as_id_and_name_only(): void
    {
        // Ids come from the created rows (MariaDB keeps AUTO_INCREMENT after a rolled-back test).
        $cairo = Governorate::create(['name' => 'القاهرة']);
        $giza = Governorate::create(['name' => 'الجيزة']);

        $this->withHeaders($this->adminHeaders())->getJson(self::URI)
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'تم جلب المحافظات بنجاح.',
                'data' => [
                    ['id' => $cairo->id, 'name' => 'القاهرة'],
                    ['id' => $giza->id, 'name' => 'الجيزة'],
                ],
            ]);
    }

    public function test_requires_an_admin_access_token(): void
    {
        Governorate::create(['name' => 'القاهرة']);

        $this->getJson(self::URI)
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonMissingPath('data');

        // A refresh-only token does not carry the `access` ability.
        $this->withHeaders($this->adminHeaders(['refresh']))->getJson(self::URI)
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_public_governorates_route_is_not_exposed(): void
    {
        $this->getJson('/api/v1/public/governorates')->assertNotFound();
    }

    public function test_empty_list_is_a_json_array(): void
    {
        $response = $this->withHeaders($this->adminHeaders())->getJson(self::URI)->assertOk();

        $this->assertSame('[]', json_encode($response->json('data')));
        $this->assertStringContainsString('"data":[]', $response->getContent());
    }

    public function test_is_a_single_query(): void
    {
        Governorate::create(['name' => 'القاهرة']);
        $headers = $this->adminHeaders();

        DB::enableQueryLog();
        $this->withHeaders($headers)->getJson(self::URI)->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'governorates'));

        $this->assertCount(1, $queries);
    }
}
