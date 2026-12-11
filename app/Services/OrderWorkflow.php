<?php

namespace App\Services;

use App\Models\CustomerCareNote;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Refund;
use App\Models\Rider;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The only place an order changes status. Enforces the allowed transitions,
 * the "paid before anything happens" rule, stock (reserve → deduct | release,
 * each exactly once), status history, audit log and email notifications.
 */
class OrderWorkflow
{
    /** from => allowed targets */
    public const TRANSITIONS = [
        'pending_payment' => ['awaiting_customer_care_confirmation', 'cancelled'],
        'awaiting_customer_care_confirmation' => ['confirmed', 'cancelled'],
        'confirmed' => ['processing', 'cancelled'],
        'processing' => ['ready_for_dispatch', 'cancelled'],
        'ready_for_dispatch' => ['out_for_delivery', 'processing', 'cancelled'],
        'out_for_delivery' => ['delivered', 'ready_for_dispatch'],   // back = delivery attempt failed
        'delivered' => ['completed'],
        'completed' => [],
        'cancelled' => [],
    ];

    /** Customer emails per new status. */
    private const CUSTOMER_EVENTS = [
        'awaiting_customer_care_confirmation' => 'payment_verified',
        'confirmed' => 'confirmed',
        'processing' => 'processing',
        'ready_for_dispatch' => 'ready_for_dispatch',
        'out_for_delivery' => 'out_for_delivery',
        'delivered' => 'delivered',
        'cancelled' => 'cancelled',
    ];

    /** Internal (staff) emails per new status. */
    private const STAFF_EVENTS = [
        'awaiting_customer_care_confirmation' => 'paid_order_needs_confirmation',
        'ready_for_dispatch' => 'ready_for_dispatch',
        'cancelled' => 'cancelled',
    ];

    public function __construct(private InventoryService $inventory, private OrderNotifier $notifier) {}

    public function canTransition(Order $order, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$order->status] ?? [], true);
    }

    /**
     * @param  array{reason?:string, note?:string, otp?:string, system?:bool}  $context
     */
    public function transition(Order $order, string $to, ?User $by = null, ?string $note = null, array $context = []): Order
    {
        $from = null;

        $order = DB::transaction(function () use ($order, $to, $by, $note, $context, &$from) {
            /** @var Order $locked */
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $this->canTransition($locked, $to)) {
                throw new DomainException('This order cannot move from "'.$locked->statusLabel().'" to "'.(Order::STATUSES[$to] ?? $to).'".');
            }
            // Nothing is confirmed, prepared or delivered before payment is verified.
            if ($to !== 'cancelled' && $from !== 'pending_payment' && ! $locked->isPaid()) {
                throw new DomainException('This order has no verified payment.');
            }
            if ($to === 'awaiting_customer_care_confirmation' && ! $locked->isPaid()) {
                throw new DomainException('Payment has not been verified.');
            }
            if ($to === 'out_for_delivery' && ! $locked->rider_id) {
                throw new DomainException('Assign a rider before dispatching the order.');
            }
            // Business rule: no dispatch until Customer Care has confirmed the delivery location.
            if ($to === 'ready_for_dispatch' && $from === 'processing') {
                $this->ensureLocationConfirmed($locked, 'mark it ready for dispatch');
            }
            if ($to === 'confirmed' && $locked->flagged_at) {
                throw new DomainException('Resolve the flagged issue before confirming this order.');
            }

            $now = now();
            $updates = ['status' => $to];

            switch ($to) {
                case 'confirmed':
                    $updates += ['confirmed_at' => $now, 'confirmed_by' => $by?->id];
                    break;
                case 'out_for_delivery':
                    $updates += ['dispatched_at' => $now, 'delivery_otp' => (string) random_int(100000, 999999), 'rider_status' => 'out_for_delivery'];
                    $this->deductStock($locked);
                    break;
                case 'ready_for_dispatch':
                    if ($from === 'out_for_delivery') {
                        $updates += ['dispatched_at' => null, 'delivery_otp' => null, 'rider_status' => 'failed'];
                    }
                    break;
                case 'delivered':
                    $updates += ['delivered_at' => $now, 'delivery_note' => $context['note'] ?? $note, 'rider_status' => 'delivered'];
                    break;
                case 'completed':
                    $updates += ['completed_at' => $now];
                    break;
                case 'cancelled':
                    $updates += ['cancelled_at' => $now, 'cancel_reason' => $context['reason'] ?? $note];
                    $this->returnStock($locked);
                    $locked->payments()->whereIn('status', ['pending', 'processing'])->update(['status' => 'cancelled']);
                    if ($locked->isPaid()) {
                        $this->openRefund($locked, $by, $context['reason'] ?? $note ?? 'Order cancelled');
                    } else {
                        $updates += ['payment_status' => 'cancelled'];
                    }
                    break;
            }

            $locked->forceFill($updates)->save();
            $this->history($locked, $from, $to, $note, $by);

            return $locked;
        });

        AuditLogger::log('order.status_changed', $order, ['status' => $from], ['status' => $to, 'note' => $note]);

        if ($event = self::CUSTOMER_EVENTS[$to] ?? null) {
            $this->notifier->customer($order, $event);
        }
        if ($event = self::STAFF_EVENTS[$to] ?? null) {
            $this->notifier->staff($order, $event);
        }
        if (in_array($to, ['delivered', 'completed'], true)) {
            $this->notifier->business($order, 'order.'.$to);       // Market Boss: delivery report / completed sale
        }
        // Customer live location sharing always stops when the delivery is finished or cancelled.
        if (in_array($to, GpsLocationService::FINAL, true)) {
            app(GpsLocationService::class)->endSessionsFor($order, 'order '.$to);
        }

        return $order;
    }

    /** Called at checkout, inside the order transaction. */
    public function reserveStock(Order $order): void
    {
        foreach ($order->items()->with('product')->get() as $item) {
            if ($item->product) {
                $this->inventory->reserve($item->product, $item->quantity);
            }
        }
        $order->forceFill(['stock_state' => 'reserved'])->save();
    }

    /** Try to re-reserve stock for a cancelled order whose payment arrived late. */
    public function reinstateAfterLatePayment(Order $order): bool
    {
        try {
            DB::transaction(function () use ($order) {
                $this->reserveStock($order);
                $order->forceFill(['status' => 'awaiting_customer_care_confirmation', 'cancelled_at' => null, 'cancel_reason' => null])->save();
                $this->history($order, 'cancelled', 'awaiting_customer_care_confirmation', 'Payment received after the payment window; order reinstated.');
            });

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    public function assignRider(Order $order, Rider $rider, ?User $by = null): void
    {
        if (! in_array($order->status, ['confirmed', 'processing', 'ready_for_dispatch'], true) || ! $order->isPaid()) {
            throw new DomainException('Riders can be assigned only to paid, confirmed orders that have not left the store.');
        }
        if (! $rider->is_active || ! $rider->user?->is_active) {
            throw new DomainException('This rider is not active.');
        }
        $this->ensureLocationConfirmed($order, 'assign a rider');

        $previous = $order->rider;
        $order->forceFill(['rider_id' => $rider->id, 'assigned_at' => now()] + ($previous?->id === $rider->id ? [] : ['rider_status' => 'assigned']))->save();
        $this->history($order, $order->status, $order->status,
            ($previous && $previous->id !== $rider->id ? 'Reassigned from '.$previous->name.' to ' : 'Rider assigned: ').$rider->name, $by);
        AuditLogger::log('order.rider_assigned', $order, ['rider_id' => $previous?->id], ['rider_id' => $rider->id]);
        $this->notifier->riderAssigned($order->setRelation('rider', $rider), $rider, $previous);
    }

    private function ensureLocationConfirmed(Order $order, string $action): void
    {
        if (DeliveryCoordinator::confirmationRequired() && ! $order->locationConfirmed()) {
            throw new DomainException("Confirm the customer's delivery location with the customer before you {$action}.");
        }
    }

    public function flag(Order $order, string $reason, ?User $by = null, bool $escalate = false): void
    {
        $order->forceFill(['flagged_at' => now(), 'flag_reason' => $reason])->save();
        $order->careNotes()->create(['user_id' => $by?->id, 'type' => $escalate ? 'escalation' : 'flag', 'note' => $reason]);
        $this->history($order, $order->status, $order->status, ($escalate ? 'Escalated: ' : 'Issue flagged: ').$reason, $by);
        $this->notifier->staff($order, $escalate ? 'escalated' : 'flagged', unique: false);
    }

    public function resolveFlag(Order $order, string $note, ?User $by = null): void
    {
        $order->forceFill(['flagged_at' => null, 'flag_reason' => null])->save();
        $order->careNotes()->create(['user_id' => $by?->id, 'type' => 'resolved', 'note' => $note]);
        $this->history($order, $order->status, $order->status, 'Issue resolved: '.$note, $by);
    }

    public function addNote(Order $order, string $note, string $type = 'note', ?User $by = null): CustomerCareNote
    {
        return $order->careNotes()->create(['user_id' => $by?->id, 'type' => $type, 'note' => $note]);
    }

    /** Customer asks to cancel. Unpaid: cancelled immediately. Paid: Customer Care decides (refund). */
    public function customerCancel(Order $order, string $reason): string
    {
        if (! $order->canBeCancelledByCustomer()) {
            throw new DomainException('This order can no longer be cancelled online. Please contact customer support.');
        }

        if ($order->status === 'pending_payment' && ! $order->isPaid()) {
            $this->transition($order, 'cancelled', $order->user, 'Cancelled by customer', ['reason' => $reason]);

            return 'cancelled';
        }

        $order->forceFill(['cancellation_requested_at' => now()])->save();
        $this->flag($order, 'Customer requested cancellation: '.$reason, $order->user);

        return 'requested';
    }

    public function completeRefund(Refund $refund, string $providerReference, ?User $by = null): void
    {
        if ($refund->status !== 'pending') {
            throw new DomainException('Only pending refunds can be completed.');
        }

        DB::transaction(function () use ($refund, $providerReference, $by) {
            $refund->update(['status' => 'completed', 'provider_reference' => $providerReference, 'processed_by' => $by?->id, 'completed_at' => now()]);
            $refund->payment?->update(['status' => 'refunded']);
            $refund->order->forceFill(['payment_status' => 'refunded'])->save();
            $this->history($refund->order, $refund->order->status, $refund->order->status, 'Refund completed (ref '.$providerReference.')', $by);
        });

        AuditLogger::log('refund.completed', $refund->order, null, ['refund_id' => $refund->id, 'amount' => $refund->amount, 'reference' => $providerReference]);
        $this->notifier->customer($refund->order, 'refund_completed', key: 'refund_completed:'.$refund->id);
        $this->notifier->staff($refund->order, 'refund_completed', key: 'refund_completed:'.$refund->id);
    }

    public function history(Order $order, ?string $from, string $to, ?string $note = null, ?User $by = null): void
    {
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note ? mb_substr($note, 0, 250) : null,
            'user_id' => $by?->id,
        ]);
    }

    private function openRefund(Order $order, ?User $by, string $reason): void
    {
        if ($order->refunds()->whereIn('status', ['pending', 'completed'])->exists()) {
            return;
        }

        $refund = $order->refunds()->create([
            'payment_id' => $order->successfulPayment?->id,
            'amount' => $order->total,
            'reason' => mb_substr($reason, 0, 250),
            'status' => 'pending',
            'requested_by' => $by?->id,
        ]);

        DB::afterCommit(function () use ($order, $refund) {
            $this->notifier->customer($order, 'refund_recorded', key: 'refund_recorded:'.$refund->id);
            $this->notifier->staff($order, 'refund_recorded', key: 'refund_recorded:'.$refund->id);
        });
    }

    private function deductStock(Order $order): void
    {
        if ($order->stock_state !== 'reserved') {
            return;                     // already deducted (re-dispatch after a failed attempt)
        }
        foreach ($order->items()->with('product')->get() as $item) {
            if ($item->product) {
                $this->inventory->fulfil($item->product, $item->quantity, $order->order_number);
            }
        }
        $order->stock_state = 'deducted';
    }

    private function returnStock(Order $order): void
    {
        $items = $order->items()->with('product')->get();

        if ($order->stock_state === 'reserved') {
            foreach ($items as $item) {
                if ($item->product) {
                    $this->inventory->release($item->product, $item->quantity);
                }
            }
            $order->stock_state = 'released';
        } elseif ($order->stock_state === 'deducted') {
            // Goods came back after a failed delivery.
            foreach ($items as $item) {
                if ($item->product) {
                    $this->inventory->record($item->product, 'returned', $item->quantity, 'Order cancelled after dispatch', null, $order->order_number);
                }
            }
            $order->stock_state = 'released';
        }
    }
}
