<?php

namespace Database\Factories;

use App\Enums\OrderStage;
use App\Models\Automobile;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'automobile_id' => Automobile::factory(),
            'odometer_reading' => fake()->numberBetween(0, 250000),
            'stage' => OrderStage::Created,
            'date' => fake()->dateTimeBetween('-1 year'),
            'tax_rate' => 0.08,
            'amount_paid' => 0,
            'paid_in_full' => false,
        ];
    }
}
