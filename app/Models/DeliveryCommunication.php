<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** History of calls, emails and rider reports about one delivery. */
class DeliveryCommunication extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'call' => 'Telephone call',
        'email' => 'Email to customer',
        'rider_report' => 'Rider report',
        'note' => 'Note',
    ];

    public const OUTCOMES = [
        'reached' => 'Customer reached',
        'unreachable' => 'Customer could not be reached',
        'location_confirmed' => 'Location confirmed',
        'location_unclear' => 'Location unclear',
        'address_changed' => 'Delivery address changed',
        'needs_correction' => 'Address needs correction',
        'details_requested' => 'Location details requested',
        'delivery_failed' => 'Delivery could not be completed',
        'returned_to_store' => 'Items returned to store',
        'note' => 'Note',
    ];

    protected $fillable = ['order_id', 'rider_id', 'customer_id', 'communication_type', 'communication_status', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->communication_type] ?? $this->communication_type;
    }

    public function outcomeLabel(): string
    {
        return self::OUTCOMES[$this->communication_status] ?? $this->communication_status;
    }
}
