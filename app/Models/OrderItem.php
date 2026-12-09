<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id', 'product_id', 'product_name', 'sku', 'unit_label', 'quantity', 'unit_price', 'line_total',
    ];

    /** Name as it was when ordered (falls back to the live product for older rows). */
    public function getDisplayNameAttribute(): string
    {
        return $this->product_name ?: ($this->product?->name ?? 'Item');
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'integer',
            'line_total' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function getFormattedUnitPriceAttribute(): string
    {
        return \App\Support\Money::format($this->unit_price);
    }

    public function getFormattedLineTotalAttribute(): string
    {
        return \App\Support\Money::format($this->line_total);
    }
}
