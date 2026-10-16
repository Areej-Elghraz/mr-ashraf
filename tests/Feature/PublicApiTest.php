<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_categories_only_shows_visible()
    {
        $visible = Category::factory()->create(['is_visible' => true, 'name' => 'Visible Cat']);
        $hidden = Category::factory()->create(['is_visible' => false, 'name' => 'Hidden Cat']);
        Product::factory()->create(['category_id' => $visible->id]);
        Product::factory()->create(['category_id' => $hidden->id]);

        $response = $this->getJson('/api/v1/public/categories');

        $response->assertStatus(200);
        $response->assertJsonFragment(['name' => 'Visible Cat']);
        $response->assertJsonMissing(['name' => 'Hidden Cat']);
    }

    public function test_public_suppliers_shows_visible_including_unverified()
    {
        Supplier::factory()->create(['is_visible' => true, 'is_verified' => true, 'name' => 'Valid Supplier']);
        Supplier::factory()->create(['is_visible' => false, 'is_verified' => true, 'name' => 'Hidden Supplier']);
        Supplier::factory()->create(['is_visible' => true, 'is_verified' => false, 'name' => 'Unverified Supplier']);

        $response = $this->getJson('/api/v1/public/suppliers');

        $response->assertStatus(200);
        $response->assertJsonFragment(['name' => 'Valid Supplier']);
        $response->assertJsonMissing(['name' => 'Hidden Supplier']);
        $response->assertJsonFragment(['name' => 'Unverified Supplier']);
    }

    public function test_public_supplier_show_returns_404_if_hidden()
    {
        $hidden = Supplier::factory()->create(['is_visible' => false, 'is_verified' => true]);
        $unverified = Supplier::factory()->create(['is_visible' => true, 'is_verified' => false]);
        $valid = Supplier::factory()->create(['is_visible' => true, 'is_verified' => true]);

        $this->getJson("/api/v1/public/suppliers/{$hidden->id}")->assertStatus(404);
        $this->getJson("/api/v1/public/suppliers/{$unverified->id}")->assertStatus(200);
        $this->getJson("/api/v1/public/suppliers/{$valid->id}")->assertStatus(200);
    }
}
