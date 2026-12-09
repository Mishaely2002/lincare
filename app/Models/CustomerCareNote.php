<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCareNote extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'note' => 'Note',
        'call' => 'Call made',
        'flag' => 'Issue flagged',
        'escalation' => 'Escalated',
        'resolved' => 'Issue resolved',
    ];

    protected $fillable = ['order_id', 'user_id', 'type', 'note'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
