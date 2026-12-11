<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Rider;
use App\Services\Notifications\NotificationCenter;

/**
 * Order-side entry point to the notification engine. Every order notification
 * (customer, Customer Care, Market Boss, riders) is recorded here as a business
 * event in App\Services\Notifications\NotificationCenter, which sends it by
 * email and as a dashboard notification after the database transaction commits.
 * Notifications only report what happened; they never change order or payment status.
 */
class OrderNotifier
{
    /** Older staff event names → engine event types. */
    private const STAFF_TYPES = [
        'paid_order_needs_confirmation' => 'payment.received',
        'late_payment' => 'payment.late',
        'flagged' => 'order.flagged',
        'escalated' => 'order.escalated',
        'ready_for_dispatch' => 'order.ready_for_dispatch',
        'cancelled' => 'order.cancelled',
        'refund_recorded' => 'refund.recorded',
        'refund_completed' => 'refund.completed',
    ];

    public function __construct(private NotificationCenter $center) {}

    public function customer(Order $order, string $event, ?string $key = null): void
    {
        $this->center->record('customer.order_update', 'order:'.$order->id.':'.($key ?? $event), $order, data: ['event' => $event]);
    }

    public function staff(Order $order, string $event, bool $unique = true, ?string $key = null): void
    {
        $type = self::STAFF_TYPES[$event] ?? null;
        if (! $type) {
            return;
        }
        // Flags/escalations can happen more than once per order: each one is its own event.
        $suffix = $unique ? '' : ':'.now()->format('YmdHisv').random_int(100, 999);
        $this->center->record($type, 'order:'.$order->id.':'.($key ?? $event).$suffix, $order);
    }

    /** Market Boss business events: order.delivered, order.completed. */
    public function business(Order $order, string $type): void
    {
        $this->center->record($type, 'order:'.$order->id, $order);
    }

    /** Back-compat entry point: notify the order's current rider. */
    public function rider(Order $order, string $event): void
    {
        if ($event === 'rider_assigned' && $order->rider) {
            $this->riderAssigned($order, $order->rider, null);
        }
    }

    /**
     * New assignment → full details to the assigned rider only.
     * Reassignment → also tell the previous rider (no customer data).
     */
    public function riderAssigned(Order $order, Rider $rider, ?Rider $previous): void
    {
        if ($previous && $previous->id === $rider->id) {
            return;                                             // same rider again: nothing changed
        }

        $stamp = optional($order->assigned_at)->timestamp ?? now()->timestamp;
        $this->center->record('rider.assigned', 'order:'.$order->id.':rider:'.$rider->id.':'.$stamp, $order,
            data: ['rider_id' => $rider->id, 'previous_rider_id' => $previous?->id, 'reassigned' => $previous !== null]);

        if ($previous) {
            $this->center->record('rider.unassigned', 'order:'.$order->id.':rider:'.$previous->id.':'.$stamp, $order,
                data: ['previous_rider_id' => $previous->id, 'rider_id' => $rider->id]);
        }
    }

    /**
     * Customer Care email recipients: active Customer Care accounts plus any
     * extra internal address(es) from settings. Unique, valid.
     *
     * @return list<string>
     */
    public static function staffRecipients(): array
    {
        return app(NotificationCenter::class)->careEmails();
    }
}
