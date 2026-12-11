<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who viewed or changed a customer's location, and when. */
class LocationAccessLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'share' => 'Customer shared a location',
        'view_page' => 'Viewed the location',
        'live_feed' => 'Followed live location',
        'channel_auth' => 'Joined the live channel',
        'verify' => 'Verified / rejected the location',
        'live_start' => 'Customer started live sharing',
        'live_stop' => 'Customer stopped live sharing',
        'navigate' => 'Opened navigation',
    ];

    protected $fillable = ['order_id', 'user_id', 'role', 'action', 'ip_address'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
