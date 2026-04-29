<?php

namespace Database\Factories;

use App\Models\Labor;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Labor>
 */
class LaborFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'description' => fake()->sentence(),
            'notes' => null,
            'price' => fake()->randomFloat(2, 25, 500),
        ];
    }
}
