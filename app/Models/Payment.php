<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** One ClickPesa checkout attempt for an order. Only server-side verification marks it paid. */
class Payment extends Model
{
    public const STATUSES = [
        'pending' => 'Pending',
        'processing' => 'Processing',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
        'refunded' => 'Refunded',
    ];

    protected $fillable = [
        'order_id', 'provider', 'reference', 'status', 'amount', 'currency', 'provider_payment_id',
        'provider_status', 'channel', 'checkout_url', 'collected_amount', 'provider_response', 'verified_at',
    ];

    protected $hidden = ['provider_response'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'collected_amount' => 'integer',
            'provider_response' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'processing'], true);
    }

    /** ClickPesa orderReference must be alphanumeric and unique per attempt. */
    public static function newReference(Order $order): string
    {
        $base = preg_replace('/[^A-Z0-9]/', '', strtoupper($order->order_number));
        do {
            $ref = $base.'P'.strtoupper(Str::random(5));
            $ref = preg_replace('/[^A-Z0-9]/', '', $ref);
        } while (static::where('reference', $ref)->exists());

        return $ref;
    }
}
