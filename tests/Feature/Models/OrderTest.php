<?php

use App\Enums\OrderStage;
use App\Models\Labor;
use App\Models\Order;
use App\Models\Part;

it('computes part total with margin and quantity', function (): void {
    $order = Order::factory()->create();
    Part::factory()->for($order)->create(['price' => 100, 'margin' => 20, 'quantity' => 2]);
    Part::factory()->for($order)->create(['price' => 50, 'margin' => 0, 'quantity' => 3]);

    expect($order->fresh()->load('parts')->partTotal())->toBe(390.0);
});

it('computes labor total as sum of prices', function (): void {
    $order = Order::factory()->create();
    Labor::factory()->for($order)->create(['price' => 75]);
    Labor::factory()->for($order)->create(['price' => 125.50]);

    expect($order->fresh()->load('labors')->laborTotal())->toBe(200.50);
});

it('subtotal = parts + labors', function (): void {
    $order = Order::factory()->create();
    Part::factory()->for($order)->create(['price' => 100, 'margin' => 0, 'quantity' => 1]);
    Labor::factory()->for($order)->create(['price' => 50]);

    expect($order->fresh()->load(['parts', 'labors'])->subtotal())->toBe(150.0);
});

it('taxAmount applies tax_rate to part total only', function (): void {
    $order = Order::factory()->create(['tax_rate' => 0.10]);
    Part::factory()->for($order)->create(['price' => 100, 'margin' => 0, 'quantity' => 1]);
    Labor::factory()->for($order)->create(['price' => 200]);

    expect($order->fresh()->load(['parts', 'labors'])->taxAmount())->toBe(10.0);
});

it('total = subtotal + tax', function (): void {
    $order = Order::factory()->create(['tax_rate' => 0.08]);
    Part::factory()->for($order)->create(['price' => 100, 'margin' => 0, 'quantity' => 1]);
    Labor::factory()->for($order)->create(['price' => 50]);

    expect($order->fresh()->load(['parts', 'labors'])->total())->toBe(158.0);
});

dataset('stage transitions', [
    'created can advance' => [OrderStage::Created, 1, true],
    'created cannot go back' => [OrderStage::Created, -1, false],
    'paid can go back' => [OrderStage::Paid, -1, true],
    'paid cannot advance' => [OrderStage::Paid, 1, false],
    'in-progress both directions' => [OrderStage::InProgress, 1, true],
]);

it('canChangeStage respects bounds', function (OrderStage $stage, int $increment, bool $expected): void {
    $order = Order::factory()->create(['stage' => $stage]);

    expect($order->canChangeStage($increment))->toBe($expected);
})->with('stage transitions');

it('casts stage column to OrderStage enum', function (): void {
    $order = Order::factory()->create(['stage' => OrderStage::Completed]);

    expect($order->fresh()->stage)->toBe(OrderStage::Completed);
});
