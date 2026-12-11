<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Customer-controlled live location sharing for one order (works only while the customer's page is open). */
class LocationSharingSession extends Model
{
    public const STATUSES = [
        'active' => 'Sharing live',
        'stopped' => 'Stopped by customer',
        'expired' => 'Expired',
        'ended' => 'Ended (order finished)',
    ];

    protected $fillable = [
        'order_id', 'user_id', 'status', 'stop_reason', 'started_at', 'expires_at', 'stopped_at',
        'last_latitude', 'last_longitude', 'last_accuracy_m', 'last_update_at', 'update_count',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'stopped_at' => 'datetime',
            'last_update_at' => 'datetime',
            'last_latitude' => 'float',
            'last_longitude' => 'float',
            'last_accuracy_m' => 'float',
            'update_count' => 'integer',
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

    public function updates(): HasMany
    {
        return $this->hasMany(LocationUpdate::class, 'session_id');
    }

    /** Active and not yet past its expiry time. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', 'active')->where('expires_at', '>', now());
    }

    public function isLive(): bool
    {
        return $this->status === 'active' && $this->expires_at?->isFuture();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function lastPoint(): ?array
    {
        if ($this->last_latitude === null || $this->last_longitude === null) {
            return null;
        }

        return [
            'lat' => round($this->last_latitude, 7),
            'lng' => round($this->last_longitude, 7),
            'accuracy' => $this->last_accuracy_m !== null ? (int) round($this->last_accuracy_m) : null,
            'at' => $this->last_update_at?->toIso8601String(),
        ];
    }
}
