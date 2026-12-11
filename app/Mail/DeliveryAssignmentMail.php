<?php

namespace App\Mail;

use App\Mail\Concerns\TracksEmailLog;
use App\Models\Order;
use App\Models\Rider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Rider emails.
 * - assigned: full delivery details, for the rider now responsible only
 * - removed:  "assignment updated" for the previous rider — no customer data
 * No payment information is ever included.
 */
class DeliveryAssignmentMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksEmailLog;

    public int $tries = 5;

    public array $backoff = [30, 120, 600];

    public function __construct(public Order $order, public Rider $rider, public string $kind = 'assigned')
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        // Agreed subject for new assignments; the order reference is in the email body.
        return new Envelope(subject: $this->kind === 'removed'
            ? 'Delivery Assignment Updated – '.$this->order->order_number
            : 'NEW DELIVERY ASSIGNED – LINCARE SUPERMARKET');
    }

    public function content(): Content
    {
        $order = $this->order->fresh(['items', 'locationConfirmation']) ?? $this->order;

        return new Content(view: 'emails.delivery-assignment', with: [
            'order' => $order,
            'riderName' => $this->rider->name,
            'assignmentRef' => 'DA-'.$order->order_number.'-R'.$this->rider->id,
            'location' => $order->locationConfirmation,
            'tel' => \App\Support\Phone::tel($order->customer_phone),
            'altTel' => \App\Support\Phone::tel($order->locationConfirmation?->alternative_contact_number),
            'kind' => $this->kind,
            'reassigned' => $this->kind === 'assigned' && $order->histories()->where('note', 'like', 'Reassigned from %')->exists(),
            'url' => route('rider.index'),
            'orderUrl' => route('rider.show', $order),
            'assignedAt' => ($order->assigned_at ?? now())->timezone(config('notifications.report_timezone')),
        ]);
    }

    public function rebuildPayload(): array
    {
        return ['order_id' => $this->order->id, 'rider_id' => $this->rider->id, 'kind' => $this->kind];
    }

    /** Admin preview only (never sent): show the email even if the order has since moved to another rider. */
    public static function rebuildForPreview(array $payload): ?static
    {
        $order = Order::find($payload['order_id'] ?? null);
        $rider = Rider::find($payload['rider_id'] ?? null);

        return $order && $rider ? new static($order, $rider, (string) ($payload['kind'] ?? 'assigned')) : null;
    }

    public static function rebuild(array $payload): ?static
    {
        $order = Order::find($payload['order_id'] ?? null);
        $rider = Rider::find($payload['rider_id'] ?? null);
        if (! $order || ! $rider) {
            return null;
        }
        // Never resend customer details to a rider who no longer holds the order.
        $kind = (string) ($payload['kind'] ?? 'assigned');
        if ($kind === 'assigned' && $order->rider_id !== $rider->id) {
            return null;
        }

        return new static($order, $rider, $kind);
    }
}
