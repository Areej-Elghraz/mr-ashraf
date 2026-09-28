<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'manager' => $this->faker->name(),
            'name' => $this->faker->company(),
            'logo' => $this->faker->imageUrl(),
            'cover' => $this->faker->imageUrl(),
            'description' => $this->faker->sentence(),
            'is_visible' => true,
            'is_verified' => true,
        ];
    }
}
