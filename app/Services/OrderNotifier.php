<?php

namespace App\Services;

use App\Mail\DeliveryAssignmentMail;
use App\Mail\OrderStatusMail;
use App\Mail\StaffOrderAlertMail;
use App\Models\Order;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use App\Support\Contact;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Email-only order notifications (SMS/WhatsApp postponed).
 * - queued, sent after the DB transaction commits (mailables use afterCommit)
 * - each (order, event, recipient) is sent at most once (order_notifications)
 * - every email is logged in email_logs and can be retried from admin
 * - admin on/off switches are respected (Admin → Email notifications)
 * - a mail failure is logged and never affects the order
 * Notifications only report what happened; they never change order or payment status.
 */
class OrderNotifier
{
    /** Customer event → [admin toggle, log type]. Anything else is an order update. */
    private const CUSTOMER_EVENT_GROUPS = [
        'payment_verified' => ['notify_customer_payments', 'customer_payment'],
        'payment_failed' => ['notify_customer_payments', 'customer_payment'],
        'out_for_delivery' => ['notify_customer_delivery', 'customer_delivery'],
        'delivered' => ['notify_delivery_completed', 'customer_delivery'],
    ];

    public function __construct(private EmailDispatcher $mailer) {}

    public function customer(Order $order, string $event, ?string $key = null): void
    {
        [$toggle, $type] = self::CUSTOMER_EVENT_GROUPS[$event] ?? ['notify_customer_orders', 'customer_order'];
        if (! $order->customer_email || ! EmailDispatcher::enabled($toggle)) {
            return;
        }

        $this->send($order, $key ?? $event, $order->customer_email, new OrderStatusMail($order, $event), $type);
    }

    public function staff(Order $order, string $event, bool $unique = true, ?string $key = null): void
    {
        $isPayment = $event === 'paid_order_needs_confirmation';
        if ($isPayment && ! EmailDispatcher::enabled('notify_care_payments')) {
            return;
        }

        $paymentId = $isPayment ? $order->successfulPayment()->value('id') : null;
        foreach (self::staffRecipients() as $email) {
            $dedupeKey = 'staff:'.($key ?? $event).($unique ? '' : ':'.now()->format('YmdHis').random_int(100, 999));
            $this->send($order, $dedupeKey, $email, new StaffOrderAlertMail($order, $event), $isPayment ? 'care_payment' : 'staff_alert', $paymentId);
        }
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
        $reassigned = $previous !== null;

        if (EmailDispatcher::enabled($reassigned ? 'notify_rider_reassigned' : 'notify_rider_assigned')) {
            $this->send($order, "rider_assigned:{$rider->id}:{$stamp}", $rider->user?->email,
                new DeliveryAssignmentMail($order, $rider, 'assigned'), $reassigned ? 'rider_reassigned' : 'rider_assigned');
        }

        if ($reassigned && EmailDispatcher::enabled('notify_rider_reassigned')) {
            $this->send($order, "rider_removed:{$previous->id}:{$stamp}", $previous->user?->email,
                new DeliveryAssignmentMail($order, $previous, 'removed'), 'rider_reassigned');
        }
    }

    /**
     * Customer Care recipients: active accounts with the Customer Care role
     * plus any extra internal address(es) from Store settings. Unique, valid.
     *
     * @return list<string>
     */
    public static function staffRecipients(): array
    {
        $emails = [];

        if (EmailDispatcher::enabled('notify_include_care_accounts')) {
            try {
                $emails = User::role(Access::CUSTOMER_CARE)->where('is_active', true)->pluck('email')->all();
            } catch (Throwable) {
                $emails = [];                                   // role not seeded yet
            }
        }

        $extra = EmailDispatcher::parseList(Setting::get('staff_alert_email'));
        $all = array_merge(EmailDispatcher::parseList(implode(',', $emails)), $extra);

        // Nobody configured at all → fall back to the support inbox (previous behaviour).
        if ($all === []) {
            $all = EmailDispatcher::parseList(Contact::email());
        }

        return array_values(array_unique($all));
    }

    private function send(Order $order, string $event, ?string $recipient, Mailable $mailable, string $type, ?int $paymentId = null): void
    {
        $recipient = EmailDispatcher::cleanAddress($recipient);
        if (! $recipient) {
            Log::info('Order email skipped: no valid recipient', ['order' => $order->order_number, 'event' => $event]);

            return;
        }

        try {
            $inserted = DB::table('order_notifications')->insertOrIgnore([
                'order_id' => $order->id,
                'event' => mb_substr($event, 0, 60),
                'recipient' => $recipient,
                'created_at' => now(),
            ]);
            if ($inserted === 0) {
                return;                                         // already sent
            }

            $this->mailer->queue($mailable, $recipient, $type, ['order_id' => $order->id, 'payment_id' => $paymentId]);
        } catch (Throwable $e) {
            Log::warning('Order email failed', ['order' => $order->order_number, 'event' => $event, 'error' => $e->getMessage()]);
            report($e);
        }
    }
}
