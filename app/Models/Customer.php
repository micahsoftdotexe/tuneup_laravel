<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'first_name',
    'last_name',
    'street_address',
    'city',
    'state',
    'zip',
    'phone_number_1',
    'phone_number_2',
])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return BelongsToMany<Automobile, $this>
     */
    public function automobiles(): BelongsToMany
    {
        return $this->belongsToMany(Automobile::class, 'customer_automobile');
    }

    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => trim(($this->first_name ?? '').' '.($this->last_name ?? '')),
        );
    }
}
