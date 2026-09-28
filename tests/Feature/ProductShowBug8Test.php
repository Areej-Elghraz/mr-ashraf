<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductShowBug8Test extends TestCase
{
    use RefreshDatabase;

    public function test_bug_8(): void
    {
        $supplier = Supplier::factory()->create(['is_visible' => true]);
        $category = Category::factory()->create(['is_visible' => true]);
        $product = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'is_visible' => true,
        ]);

        $response = $this->get('/api/v1/public/products/'.$product->id);

        if ($response->status() === 500) {
            $response->dump();
        }

        $response->assertStatus(200);
    }
}
