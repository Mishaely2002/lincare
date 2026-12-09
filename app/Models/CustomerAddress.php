<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    protected $fillable = [
        'label', 'recipient_name', 'phone', 'district', 'ward', 'street', 'landmark',
        'latitude', 'longitude', 'is_default',
    ];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getSummaryAttribute(): string
    {
        return collect([$this->street, $this->landmark, $this->ward, $this->district])->filter()->implode(', ');
    }
}
