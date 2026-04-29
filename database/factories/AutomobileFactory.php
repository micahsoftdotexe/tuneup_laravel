<?php

namespace Database\Factories;

use App\Models\Automobile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Automobile>
 */
class AutomobileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vin' => strtoupper(Str::random(17)),
            'make' => fake()->randomElement(['Ford', 'Toyota', 'Chevrolet', 'Honda', 'Nissan', 'BMW']),
            'model' => fake()->word(),
            'year' => fake()->numberBetween(1990, (int) date('Y') + 1),
            'motor_number' => fake()->bothify('MTR-########'),
        ];
    }
}
