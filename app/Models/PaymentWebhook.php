<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentWebhook extends Model
{
    protected $fillable = ['provider', 'event', 'reference', 'payload', 'checksum_valid', 'result', 'processed_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'checksum_valid' => 'boolean', 'processed_at' => 'datetime'];
    }
}
