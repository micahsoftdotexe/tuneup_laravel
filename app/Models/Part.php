<?php

namespace App\Models;

use Database\Factories\PartFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'quantity_type_id',
    'price',
    'margin',
    'quantity',
    'description',
    'part_number',
])]
class Part extends Model
{
    /** @use HasFactory<PartFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'margin' => 'decimal:2',
            'quantity' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<QuantityType, $this>
     */
    public function quantityType(): BelongsTo
    {
        return $this->belongsTo(QuantityType::class);
    }

    public function total(): float
    {
        $price = (float) $this->price;
        $margin = (float) $this->margin;
        $quantity = (float) $this->quantity;

        return round(($price + $price * ($margin / 100)) * $quantity, 2);
    }
}
