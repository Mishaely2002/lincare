<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Raw incoming provider webhook, kept for audit. Never trusted on its own. */
class PaymentWebhook extends Model
{
    protected $fillable = ['provider', 'event', 'reference', 'payload', 'checksum_valid', 'result', 'processed_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'checksum_valid' => 'boolean', 'processed_at' => 'datetime'];
    }
}
