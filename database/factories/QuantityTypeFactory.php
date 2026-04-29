<?php

namespace Database\Factories;

use App\Models\QuantityType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuantityType>
 */
class QuantityTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'description' => fake()->randomElement(['Gallon', 'Each', 'Quarts', 'Liter']),
        ];
    }
}
