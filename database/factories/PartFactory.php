<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Part;
use App\Models\QuantityType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Part>
 */
class PartFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'quantity_type_id' => QuantityType::factory(),
            'price' => fake()->randomFloat(2, 1, 500),
            'margin' => fake()->randomFloat(2, 0, 50),
            'quantity' => fake()->randomFloat(2, 1, 10),
            'description' => fake()->sentence(),
            'part_number' => fake()->bothify('P-########'),
        ];
    }
}
