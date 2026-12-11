<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One business event (e.g. "order.placed" for order 42). The unique event_key
 * guarantees an event is recorded — and therefore notified — at most once.
 */
class NotificationEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['event_key', 'type', 'order_id', 'subject_user_id', 'actor_id', 'data', 'delivered_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'delivered_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function value(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }
}
