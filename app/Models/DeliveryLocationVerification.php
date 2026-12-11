<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Customer Care approval / rejection of a shared GPS location (append-only history). */
class DeliveryLocationVerification extends Model
{
    public const UPDATED_AT = null;

    public const DECISIONS = ['approved' => 'Approved', 'rejected' => 'Rejected'];

    protected $fillable = ['order_id', 'gps_location_id', 'decision', 'notes', 'corrections', 'verified_by'];

    protected function casts(): array
    {
        return ['corrections' => 'array', 'created_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(DeliveryGpsLocation::class, 'gps_location_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
