<?php

namespace Tests\Feature;

use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GovernorateEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_governorates_publicly_as_id_and_name_only(): void
    {
        Governorate::create(['name' => 'القاهرة']);
        Governorate::create(['name' => 'الجيزة']);

        $this->getJson('/api/v1/public/governorates')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'تم جلب المحافظات بنجاح.',
                'data' => [
                    ['id' => 1, 'name' => 'القاهرة'],
                    ['id' => 2, 'name' => 'الجيزة'],
                ],
            ]);
    }

    public function test_empty_list_is_a_json_array(): void
    {
        $response = $this->getJson('/api/v1/public/governorates')->assertOk();

        $this->assertSame('[]', json_encode($response->json('data')));
        $this->assertStringContainsString('"data":[]', $response->getContent());
    }

    public function test_is_a_single_query(): void
    {
        Governorate::create(['name' => 'القاهرة']);

        DB::enableQueryLog();
        $this->getJson('/api/v1/public/governorates')->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'governorates'));

        $this->assertCount(1, $queries);
    }
}
