<?php

use App\Models\Part;

it('total applies margin then quantity', function (): void {
    $part = Part::factory()->create(['price' => 100, 'margin' => 25, 'quantity' => 4]);

    expect($part->total())->toBe(500.0);
});

it('total with zero margin equals price * quantity', function (): void {
    $part = Part::factory()->create(['price' => 12.50, 'margin' => 0, 'quantity' => 3]);

    expect($part->total())->toBe(37.50);
});
