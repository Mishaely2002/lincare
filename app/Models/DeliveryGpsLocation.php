<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A GPS pin shared for an order (customer at checkout / on the order page, or entered by Customer Care). */
class DeliveryGpsLocation extends Model
{
    public const STATUSES = [
        'pending' => 'Awaiting verification',
        'approved' => 'Verified',
        'rejected' => 'Rejected — new location needed',
        'superseded' => 'Replaced by a newer location',
    ];

    public const SOURCES = [
        'checkout' => 'Shared at checkout',
        'order_page' => 'Shared from My Orders',
        'care' => 'Entered by Customer Care',
    ];

    protected $fillable = [
        'order_id', 'user_id', 'latitude', 'longitude', 'accuracy_m', 'landmark', 'directions',
        'source', 'verification_status', 'is_current', 'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'float',
            'is_current' => 'boolean',
            'captured_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(DeliveryLocationVerification::class, 'gps_location_id')->latest('id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->verification_status] ?? $this->verification_status;
    }

    public static function badgeColor(?string $status): string
    {
        return match ($status) {
            'approved' => 'success',
            'rejected' => 'danger',
            'pending' => 'warning',
            default => 'gray',
        };
    }

    /** Point for maps / JSON (only ever sent to authorised viewers). */
    public function toMapPoint(): array
    {
        return [
            'lat' => round($this->latitude, 7),
            'lng' => round($this->longitude, 7),
            'accuracy' => $this->accuracy_m !== null ? (int) round($this->accuracy_m) : null,
            'status' => $this->verification_status,
            'status_label' => $this->statusLabel(),
            'landmark' => $this->landmark,
            'directions' => $this->directions,
            'at' => ($this->captured_at ?? $this->created_at)?->toIso8601String(),
        ];
    }
}
