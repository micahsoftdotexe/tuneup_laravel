<?php

use App\Models\Labor;

it('total returns the price as a float', function (): void {
    $labor = Labor::factory()->create(['price' => 199.99]);

    expect($labor->total())->toBe(199.99);
});
