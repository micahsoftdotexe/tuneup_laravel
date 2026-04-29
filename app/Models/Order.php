<?php

namespace App\Models;

use App\Enums\OrderStage;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'customer_id',
    'automobile_id',
    'odometer_reading',
    'stage',
    'date',
    'tax_rate',
    'amount_paid',
    'paid_in_full',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage' => OrderStage::class,
            'date' => 'date',
            'tax_rate' => 'decimal:4',
            'amount_paid' => 'decimal:2',
            'paid_in_full' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Automobile, $this>
     */
    public function automobile(): BelongsTo
    {
        return $this->belongsTo(Automobile::class);
    }

    /**
     * @return HasMany<Part, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(Part::class);
    }

    /**
     * @return HasMany<Labor, $this>
     */
    public function labors(): HasMany
    {
        return $this->hasMany(Labor::class);
    }

    /**
     * @return HasMany<Note, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    public function partTotal(): float
    {
        return round($this->parts->sum(fn (Part $part): float => $part->total()), 2);
    }

    public function laborTotal(): float
    {
        return round($this->labors->sum(fn (Labor $labor): float => $labor->total()), 2);
    }

    public function subtotal(): float
    {
        return round($this->partTotal() + $this->laborTotal(), 2);
    }

    public function taxAmount(): float
    {
        return round($this->partTotal() * (float) $this->tax_rate, 2);
    }

    public function total(): float
    {
        return round($this->subtotal() + $this->taxAmount(), 2);
    }

    public function canChangeStage(int $increment): bool
    {
        $target = $this->stage->value + $increment;

        return OrderStage::tryFrom($target) !== null;
    }
}
