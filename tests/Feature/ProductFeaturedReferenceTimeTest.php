<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductFeaturedReferenceTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_featured_reference_time_is_always_in_meta(): void
    {
        $admin = User::factory()->create();

        Product::factory()->create();

        // 1. Missing in request
        Sanctum::actingAs($admin, ['access']);
        $response = $this->getJson('/api/v1/admin/products');
        $response->assertStatus(200);

        $meta = $response->json('meta');
        $this->assertArrayHasKey('featured_reference_time', $meta);

        // 2. Provided in request
        $time = time() - 1000;
        $response2 = $this->getJson('/api/v1/public/products?featured_reference_time='.$time);
        $response2->assertStatus(200);

        $meta2 = $response2->json('meta');
        $this->assertEquals($time, $meta2['featured_reference_time']);
    }
}
