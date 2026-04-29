<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Support\UsState;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'street_address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'state' => fake()->randomElement(UsState::codes()),
            'zip' => fake()->postcode(),
            'phone_number_1' => fake()->numerify('##########'),
            'phone_number_2' => null,
        ];
    }
}
