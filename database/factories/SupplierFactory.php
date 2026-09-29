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
            // Relative public-disk paths, like production rows (no physical file is created).
            'logo' => 'suppliers/logos/'.$this->faker->uuid().'.jpg',
            'cover' => 'suppliers/covers/'.$this->faker->uuid().'.jpg',
            'description' => $this->faker->sentence(),
            'is_visible' => true,
            'is_verified' => true,
        ];
    }
}
