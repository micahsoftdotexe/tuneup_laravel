<?php

use App\Models\Customer;
use App\Models\Labor;
use App\Models\Note;
use App\Models\Order;
use App\Models\Part;
use App\Models\User;

it('eager loads the customer → orders → parts/labors/notes chain', function (): void {
    $customer = Customer::factory()->create();
    $order = Order::factory()->for($customer)->create();
    Part::factory()->for($order)->count(2)->create();
    Labor::factory()->for($order)->count(3)->create();
    Note::factory()->for($order)->for(User::factory(), 'creator')->create();

    $loaded = Customer::with(['orders.parts', 'orders.labors', 'orders.notes.creator'])->find($customer->id);

    expect($loaded->orders)->toHaveCount(1);
    expect($loaded->orders->first()->parts)->toHaveCount(2);
    expect($loaded->orders->first()->labors)->toHaveCount(3);
    expect($loaded->orders->first()->notes)->toHaveCount(1);
    expect($loaded->orders->first()->notes->first()->creator)->not->toBeNull();
});

it('User::notes returns notes the user authored', function (): void {
    $user = User::factory()->create();
    $order = Order::factory()->create();
    Note::factory()->for($order)->for($user, 'creator')->count(2)->create();
    Note::factory()->for($order)->create();

    expect($user->notes)->toHaveCount(2);
});
