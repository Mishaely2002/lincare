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

/** Branded customer email for one order event (placed, paid, confirmed … refund). */
class OrderStatusMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksEmailLog;

    public int $tries = 5;

    public array $backoff = [30, 120, 600];

    /** event => [subject, heading, message] */
    public const EVENTS = [
        'payment_pending' => ['Your Lin Care Order Has Been Received', 'Your order is waiting for payment', 'We have reserved your items. Complete your ClickPesa payment to send the order to our team. Unpaid orders are cancelled automatically when the payment window closes.'],
        'payment_verified' => ['Payment Verified', 'Payment received — thank you!', 'We verified your payment with ClickPesa. Our Customer Care team will now confirm your order.'],
        'payment_failed' => ['Payment Requires Attention', 'Your payment was not completed', 'ClickPesa reported that the payment did not go through. No order work has started. You can try again from My Orders while the payment window is open.'],
        'confirmed' => ['Order Confirmed', 'Your order is confirmed', 'Customer Care has confirmed your order. We will start preparing it shortly.'],
        'processing' => ['Your Order Is Being Prepared', 'We are preparing your order', 'Our team is picking and packing your items.'],
        'ready_for_dispatch' => ['Your Order Is Ready for Dispatch', 'Your order is packed and ready', 'Your order is packed and waiting for a rider.'],
        'out_for_delivery' => ['Your Order Is On Its Way', 'Your order is on the way', 'A rider has collected your order. Share the delivery code below with the rider only when you receive your items.'],
        'delivered' => ['Your Order Has Been Delivered', 'Your order was delivered', 'The rider has marked your order as delivered. Please confirm you received it from My Orders. If anything is wrong, contact us.'],
        'cancelled' => ['Order Cancelled', 'Your order was cancelled', 'Your order has been cancelled.'],
        'refund_recorded' => ['Refund in Progress', 'A refund has been recorded', 'We have recorded a refund for this order. Our team will return the money and confirm by email.'],
        'refund_completed' => ['Refund Completed', 'Your refund has been completed', 'We have returned your money for this order.'],
    ];

    public function __construct(public Order $order, public string $event)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $subject = self::EVENTS[$this->event][0] ?? 'Order Update';

        return new Envelope(subject: $subject.' – '.$this->order->order_number);
    }

    public function content(): Content
    {
        $order = $this->order->fresh(['items', 'refunds']) ?? $this->order;
        [, $heading, $body] = self::EVENTS[$this->event] ?? [null, 'Order update', 'Your order status changed.'];

        return new Content(view: 'emails.order-status', with: [
            'order' => $order,
            'event' => $this->event,
            'heading' => $heading,
            'body' => $body,
            'otp' => $this->event === 'out_for_delivery' && $order->status === 'out_for_delivery' ? $order->delivery_otp : null,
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
