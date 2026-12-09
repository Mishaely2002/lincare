<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A refund owed to a customer. ClickPesa has no documented refund API, so the
 * money is returned manually and staff record the proof reference here.
 */
class Refund extends Model
{
    public const STATUSES = ['pending' => 'Pending', 'completed' => 'Completed', 'rejected' => 'Rejected'];

    protected $fillable = ['order_id', 'payment_id', 'amount', 'reason', 'status', 'provider_reference', 'requested_by', 'processed_by', 'completed_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'completed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
