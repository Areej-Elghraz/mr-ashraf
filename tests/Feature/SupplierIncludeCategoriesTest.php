<?php

namespace Tests\Feature;

use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierIncludeCategoriesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic feature test example.
     */
    public function test_supplier_includes_categories(): void
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);

        $response = $this->getJson('/api/v1/public/suppliers?includes[]=categories');

        $response->assertStatus(200);

        // Print the JSON out for inspection if it failed
        if ($response->status() !== 200) {
            dump($response->json());
        }
    }
}
