<?php

namespace Database\Seeders;

use App\Models\QuantityType;
use Illuminate\Database\Seeder;

class QuantityTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Gallon', 'Each', 'Quarts'] as $description) {
            QuantityType::firstOrCreate(['description' => $description]);
        }
    }
}
