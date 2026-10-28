<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ScratchTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_delete()
    {
        $user = User::factory()->create();
        $c = Category::factory()->create();
        $s = Supplier::factory()->create();
        $p = Product::factory()->create(['category_id' => $c->id, 'supplier_id' => $s->id]);

        Sanctum::actingAs($user, ['access']);
        $response = $this->deleteJson("/api/v1/admin/categories/{$c->id}", ['confirm' => true]);

        // Print exception if it's a 500
        if ($response->status() === 500) {
            echo $response->getContent();
        }

        $response->assertStatus(200);
    }
}
