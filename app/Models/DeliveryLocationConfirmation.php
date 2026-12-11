<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Customer Care's telephone confirmation of where an order must be delivered. */
class DeliveryLocationConfirmation extends Model
{
    public const STATUSES = [
        'awaiting' => 'Awaiting Location Confirmation',
        'customer_contacted' => 'Customer Contacted',
        'location_confirmed' => 'Location Confirmed',
        'unreachable' => 'Unable to Reach Customer',
        'needs_correction' => 'Address Needs Correction',
    ];

    protected $attributes = ['location_confirmation_status' => 'awaiting'];

    protected $fillable = [
        'order_id', 'customer_id', 'location_confirmation_status', 'confirmed_address', 'delivery_area_id',
        'district', 'ward', 'landmark', 'additional_directions', 'alternative_contact_number',
        'contact_notes', 'confirmed_by', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function deliveryArea(): BelongsTo
    {
        return $this->belongsTo(DeliveryArea::class);
    }

    public function isConfirmed(): bool
    {
        return $this->location_confirmation_status === 'location_confirmed';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->location_confirmation_status] ?? $this->location_confirmation_status;
    }

    public static function badgeColor(?string $status): string
    {
        return match ($status) {
            'location_confirmed' => 'success',
            'customer_contacted' => 'info',
            'unreachable', 'needs_correction' => 'danger',
            default => 'warning',
        };
    }
}
