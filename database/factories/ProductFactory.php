<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'category_id' => Category::factory(),
            'name' => $this->faker->words(3, true),
            'price' => $this->faker->randomFloat(2, 10, 1000),
            'description' => $this->faker->sentence(),

            // Specifications
            'base_material' => 'Wood',
            'color' => 'Brown / White',
            'width' => 120.50,
            'height' => 80.00,
            'style_pattern' => 'Modern',
            'pieces_count' => 3,
            'manufacturing_origin_country' => 'Egypt',

            // Visibility flags
            'base_material_visible' => true,
            'color_visible' => true,
            'size_visible' => true,
            'style_pattern_visible' => true,
            'pieces_count_visible' => true,
            'manufacturing_origin_country_visible' => true,
        ];
    }
}
