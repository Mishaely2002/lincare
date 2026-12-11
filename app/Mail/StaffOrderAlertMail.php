<?php

namespace App\Mail;

use App\Mail\Concerns\TracksEmailLog;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Internal alert for Customer Care / staff. Links go to the (login-protected) admin panel. */
class StaffOrderAlertMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksEmailLog;

    public int $tries = 5;

    public array $backoff = [30, 120, 600];

    public const EVENTS = [
        'paid_order_needs_confirmation' => 'New Payment Received',
        'flagged' => 'Order flagged by Customer Care',
        'escalated' => 'Order escalated',
        'ready_for_dispatch' => 'Order ready for dispatch',
        'cancelled' => 'Order cancelled',
        'refund_recorded' => 'Refund needed',
        'refund_completed' => 'Refund completed',
        'late_payment' => 'Payment received after the payment window',
        'rider_assigned' => 'New delivery assigned to you',
    ];

    public function __construct(public Order $order, public string $event)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $title = self::EVENTS[$this->event] ?? 'Order update';

        // Customer Care payment alert uses the business's agreed subject format.
        return new Envelope(subject: $this->event === 'paid_order_needs_confirmation'
            ? $title.' – '.$this->order->order_number
            : '['.$title.'] #'.$this->order->order_number);
    }

    public function content(): Content
    {
        $order = $this->order->fresh(['items', 'rider.user', 'successfulPayment', 'locationConfirmation']) ?? $this->order;

        return new Content(view: 'emails.staff-order-alert', with: [
            'order' => $order,
            'event' => $this->event,
            'title' => self::EVENTS[$this->event] ?? 'Order update',
            'payment' => $order->successfulPayment,
            'url' => $this->event === 'rider_assigned' ? route('rider.show', $order) : url('/admin/orders/'.$order->order_number),
        ]);
    }

    public function rebuildPayload(): array
    {
        return ['order_id' => $this->order->id, 'event' => $this->event];
    }

    public static function rebuild(array $payload): ?static
    {
        $order = Order::find($payload['order_id'] ?? null);

        return $order ? new static($order, (string) ($payload['event'] ?? '')) : null;
    }
}
