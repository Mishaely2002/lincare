<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A ward / service area we deliver to (Admin → Delivery areas). */
class DeliveryArea extends Model
{
    protected $attributes = ['region' => 'Dar es Salaam', 'is_active' => true, 'free_delivery_eligible' => true, 'sort_order' => 0];

    protected $fillable = ['region', 'district', 'ward', 'delivery_fee', 'free_delivery_eligible', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'delivery_fee' => 'integer',
            'free_delivery_eligible' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('region')->orderBy('district')->orderBy('sort_order')->orderBy('ward');
    }

    public function label(): string
    {
        return "{$this->ward}, {$this->district}, {$this->region}";
    }

    /** Fee for this area before the free-delivery rule is applied. */
    public function baseFee(): int
    {
        return $this->delivery_fee ?? Setting::int('default_delivery_fee');
    }
}
