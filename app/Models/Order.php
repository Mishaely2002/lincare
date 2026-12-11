<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Order lifecycle (payment first, no cash on delivery):
 * pending_payment → awaiting_customer_care_confirmation → confirmed → processing
 * → ready_for_dispatch → out_for_delivery → delivered → completed   (+ cancelled)
 * Status changes go through App\Services\OrderWorkflow only.
 */
class Order extends Model
{
    use HasFactory;

    public const STATUSES = [
        'pending_payment' => 'Awaiting payment',
        'awaiting_customer_care_confirmation' => 'Paid – awaiting confirmation',
        'confirmed' => 'Confirmed',
        'processing' => 'Being prepared',
        'ready_for_dispatch' => 'Ready for dispatch',
        'out_for_delivery' => 'Out for delivery',
        'delivered' => 'Delivered',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    public const PAYMENT_STATUSES = Payment::STATUSES;

    /** Rider-side delivery progress (orders.rider_status). */
    public const RIDER_STATUSES = [
        'assigned' => 'Assigned',
        'contact_pending' => 'Customer Contact Pending',
        'contacted' => 'Customer Contacted',
        'location_confirmed' => 'Location Confirmed',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'failed' => 'Failed Delivery',
        'returned' => 'Returned to Store',
    ];

    /** The happy path, in order — used for the customer timeline. */
    public const FLOW = [
        'pending_payment', 'awaiting_customer_care_confirmation', 'confirmed', 'processing',
        'ready_for_dispatch', 'out_for_delivery', 'delivered', 'completed',
    ];

    protected $attributes = [
        'status' => 'pending_payment',
        'payment_status' => 'pending',
        'payment_method' => 'clickpesa',
        'stock_state' => 'none',
        'delivery_fee' => 0,
    ];

    protected $fillable = [
        'user_id', 'session_id', 'order_number', 'status',
        'customer_name', 'customer_phone', 'customer_email',
        'delivery_area_id', 'region', 'district', 'ward', 'street', 'house_number', 'landmark', 'delivery_instructions',
        'subtotal', 'delivery_fee', 'total', 'pricing_snapshot', 'notes', 'payment_method',
        'payment_status', 'payment_expires_at', 'paid_at', 'confirmed_at',
    ];

    protected $hidden = ['delivery_otp'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'delivery_fee' => 'integer',
            'total' => 'integer',
            'pricing_snapshot' => 'array',
            'payment_expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'flagged_at' => 'datetime',
            'assigned_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancellation_requested_at' => 'datetime',
            'delivery_otp' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            if (blank($order->order_number)) {
                do {
                    $number = 'LC'.now()->format('ymd').strtoupper(Str::random(5));
                } while (static::where('order_number', $number)->exists());
                $order->order_number = $number;
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'order_number';
    }

    // ── Relations ─────────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function deliveryArea(): BelongsTo
    {
        return $this->belongsTo(DeliveryArea::class);
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('id');
    }

    public function successfulPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->whereIn('status', ['paid', 'refunded'])->latestOfMany();
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    public function careNotes(): HasMany
    {
        return $this->hasMany(CustomerCareNote::class)->orderByDesc('id');
    }

    public function locationConfirmation(): HasOne
    {
        return $this->hasOne(DeliveryLocationConfirmation::class);
    }

    public function communications(): HasMany
    {
        return $this->hasMany(DeliveryCommunication::class)->latest('id');
    }

    /** Every GPS pin shared for this order, newest first. */
    public function gpsLocations(): HasMany
    {
        return $this->hasMany(DeliveryGpsLocation::class)->latest('id');
    }

    /** The pin in use (newest submission). */
    public function currentGpsLocation(): HasOne
    {
        return $this->hasOne(DeliveryGpsLocation::class)->where('is_current', true)->latest('id');
    }

    public function locationVerifications(): HasMany
    {
        return $this->hasMany(DeliveryLocationVerification::class)->latest('id');
    }

    public function sharingSessions(): HasMany
    {
        return $this->hasMany(LocationSharingSession::class)->latest('id');
    }

    public function liveSharingSession(): HasOne
    {
        return $this->hasOne(LocationSharingSession::class)->where('status', 'active')->where('expires_at', '>', now())->latest('id');
    }

    public function locationAccessLogs(): HasMany
    {
        return $this->hasMany(LocationAccessLog::class)->latest('id');
    }

    /** Location status, "awaiting" when no confirmation has been recorded yet. */
    public function locationStatus(): string
    {
        return $this->locationConfirmation?->location_confirmation_status ?? 'awaiting';
    }

    public function locationConfirmed(): bool
    {
        return $this->locationStatus() === 'location_confirmed';
    }

    public function riderStatusLabel(): ?string
    {
        return $this->rider_status ? (self::RIDER_STATUSES[$this->rider_status] ?? $this->rider_status) : null;
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderByDesc('id');
    }

    // ── Scopes ────────────────────────────────────────────────

    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopeRecent(Builder $query, int $days = 30): Builder
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('payment_status', 'paid');
    }

    // ── Helpers ───────────────────────────────────────────────

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? Str::headline($this->status);
    }

    public function paymentLabel(): string
    {
        return self::PAYMENT_STATUSES[$this->payment_status] ?? Str::headline($this->payment_status);
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function awaitingPayment(): bool
    {
        return $this->status === 'pending_payment' && ! $this->isPaid();
    }

    public function paymentWindowOpen(): bool
    {
        return $this->awaitingPayment() && (! $this->payment_expires_at || $this->payment_expires_at->isFuture());
    }

    /** Customer may cancel before Customer Care confirms (a paid order then needs a refund). */
    public function canBeCancelledByCustomer(): bool
    {
        return in_array($this->status, ['pending_payment', 'awaiting_customer_care_confirmation'], true)
            && ! $this->cancellation_requested_at;
    }

    public function addressLines(): array
    {
        return array_values(array_filter([
            trim(implode(', ', array_filter([$this->house_number, $this->street]))),
            $this->ward && $this->district ? "{$this->ward}, {$this->district}" : null,
            $this->region,
            $this->landmark ? 'Landmark: '.$this->landmark : null,
        ]));
    }

    public function getBadgeColor(): string
    {
        return self::badgeColor($this->status);
    }

    /** Storefront badge CSS class. */
    public function badgeClass(): string
    {
        return match ($this->status) {
            'pending_payment' => 'badge-warn',
            'awaiting_customer_care_confirmation' => 'badge-info',
            'delivered', 'completed' => 'badge-ok',
            'cancelled' => 'badge-out',
            default => 'badge-brand',
        };
    }

    public function paymentBadgeClass(): string
    {
        return match ($this->payment_status) {
            'paid' => 'badge-ok',
            'failed', 'cancelled' => 'badge-out',
            'refunded' => 'badge-info',
            default => 'badge-warn',
        };
    }

    public static function badgeColor(?string $status): string
    {
        return match ($status) {
            'pending_payment' => 'gray',
            'awaiting_customer_care_confirmation' => 'warning',
            'confirmed', 'processing' => 'info',
            'ready_for_dispatch', 'out_for_delivery' => 'primary',
            'delivered', 'completed' => 'success',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    public static function paymentBadgeColor(?string $status): string
    {
        return match ($status) {
            'paid' => 'success',
            'processing' => 'info',
            'failed', 'cancelled' => 'danger',
            'refunded' => 'warning',
            default => 'gray',
        };
    }
}
