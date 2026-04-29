<?php

use App\Models\Automobile;
use App\Models\Customer;

it('exposes fullName accessor', function (): void {
    $customer = Customer::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);

    expect($customer->full_name)->toBe('Jane Doe');
});

it('attaches and retrieves automobiles via the pivot', function (): void {
    $customer = Customer::factory()->create();
    $autos = Automobile::factory()->count(2)->create();

    $customer->automobiles()->attach($autos->pluck('id'));

    expect($customer->fresh()->automobiles)->toHaveCount(2);
    expect($autos->first()->fresh()->customers)->toHaveCount(1);
});

it('soft deletes customers', function (): void {
    $customer = Customer::factory()->create();

    $customer->delete();

    expect(Customer::count())->toBe(0)
        ->and(Customer::withTrashed()->count())->toBe(1);
});
