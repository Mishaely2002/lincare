<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One live-sharing point (kept for config('gps.retention_days') days). */
class LocationUpdate extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['session_id', 'order_id', 'latitude', 'longitude', 'accuracy_m', 'heading', 'speed_mps', 'captured_at'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'float',
            'heading' => 'float',
            'speed_mps' => 'float',
            'captured_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(LocationSharingSession::class, 'session_id');
    }
}
