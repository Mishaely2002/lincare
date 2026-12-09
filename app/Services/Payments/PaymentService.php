<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Services\AuditLogger;
use App\Services\OrderNotifier;
use App\Services\OrderWorkflow;
use App\Support\Contact;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Starts ClickPesa checkouts and verifies payments SERVER-SIDE.
 * An order becomes paid only when ClickPesa's payment-status API reports
 * SUCCESS/SETTLED for our reference, with the exact amount, in TZS.
 * Return pages, webhooks, screenshots or SMS never mark anything paid by themselves.
 */
class PaymentService
{
    public const PAID_STATUSES = ['SUCCESS', 'SETTLED'];
    public const PENDING_STATUSES = ['PROCESSING', 'PENDING'];
    public const FAILED_STATUSES = ['FAILED'];

    public function __construct(
        private ClickPesaClient $client,
        private OrderWorkflow $workflow,
        private OrderNotifier $notifier,
    ) {}

    public function available(): bool
    {
        return $this->client->isConfigured();
    }

    /** Create a fresh payment attempt and return the hosted checkout URL. */
    public function start(Order $order): Payment
    {
        if (! $order->paymentWindowOpen()) {
            throw new ClickPesaException('This order can no longer be paid. Please place a new order.');
        }

        // Re-use a link created in the last few minutes (double clicks, back button).
        $recent = $order->payments()->where('status', 'pending')->whereNotNull('checkout_url')
            ->where('created_at', '>=', now()->subMinutes(10))->first();
        if ($recent) {
            return $recent;
        }

        $payment = $order->payments()->create([
            'reference' => Payment::newReference($order),
            'amount' => $order->total,
            'currency' => 'TZS',
            'status' => 'pending',
        ]);

        try {
            $result = $this->client->generateCheckoutLink([
                'totalPrice' => (string) $order->total,
                'orderReference' => $payment->reference,
                'orderCurrency' => 'TZS',
                'customerName' => $order->customer_name,
                'customerEmail' => $order->customer_email,
                'customerPhone' => Contact::international($order->customer_phone),
                'description' => 'LinCare order '.$order->order_number,
            ]);
        } catch (\Throwable $e) {
            $payment->update(['status' => 'failed', 'provider_response' => ['error' => $e->getMessage()]]);
            Log::error('ClickPesa checkout link failed', ['order' => $order->order_number, 'error' => $e->getMessage()]);
            throw $e instanceof ClickPesaException ? $e : new ClickPesaException('Payment service is unavailable. Please try again shortly.');
        }

        $payment->update(['checkout_url' => $result['checkoutLink']]);
        AuditLogger::log('payment.started', $order, null, ['reference' => $payment->reference, 'amount' => $payment->amount]);

        return $payment;
    }

    /** Verify every open attempt for an order. Returns the order's (possibly new) payment status. */
    public function verifyOrder(Order $order): string
    {
        foreach ($order->payments()->whereIn('status', ['pending', 'processing'])->get() as $payment) {
            $this->verify($payment);
        }

        return $order->fresh()->payment_status;
    }

    /**
     * Ask ClickPesa for the real status of one attempt and apply it. Idempotent
     * and serialised per payment, so webhook + return page + cron can race safely.
     */
    public function verify(Payment $payment): Payment
    {
        if (! $payment->isOpen()) {
            return $payment;
        }

        return Cache::lock('payment-verify:'.$payment->id, 30)->block(15, function () use ($payment) {
            $payment->refresh();
            if (! $payment->isOpen()) {
                return $payment;
            }

            try {
                $records = $this->client->queryPayments($payment->reference);
            } catch (\Throwable $e) {
                Log::warning('ClickPesa verification failed', ['reference' => $payment->reference, 'error' => $e->getMessage()]);

                return $payment;                                   // try again later
            }

            $record = $this->pickRecord($records, $payment->reference);
            if (! $record) {
                return $payment;                                   // nothing at ClickPesa yet
            }

            $status = strtoupper((string) ($record['status'] ?? ''));
            $base = [
                'provider_status' => $status,
                'provider_payment_id' => $record['id'] ?? $payment->provider_payment_id,
                'channel' => $record['channel'] ?? $payment->channel,
                'collected_amount' => isset($record['collectedAmount']) ? (int) round((float) $record['collectedAmount']) : null,
                'provider_response' => $record,
            ];

            if (in_array($status, self::PAID_STATUSES, true)) {
                return $this->applyPaid($payment, $record, $base);
            }
            if (in_array($status, self::FAILED_STATUSES, true)) {
                $payment->update($base + ['status' => 'failed', 'verified_at' => now()]);
                AuditLogger::log('payment.failed', $payment->order, null, ['reference' => $payment->reference]);
                $this->notifier->customer($payment->order, 'payment_failed', key: 'payment_failed:'.$payment->id);

                return $payment;
            }

            // PROCESSING / PENDING / anything else: not paid yet.
            $payment->update($base + ['status' => in_array($status, self::PENDING_STATUSES, true) ? 'processing' : $payment->status]);

            return $payment;
        });
    }

    private function applyPaid(Payment $payment, array $record, array $base): Payment
    {
        $order = $payment->order;
        $currency = strtoupper((string) ($record['collectedCurrency'] ?? 'TZS'));
        $collected = $base['collected_amount'];

        if ($currency !== 'TZS' || $collected === null || $collected !== (int) $payment->amount) {
            // Money moved but not what we asked for: never auto-accept; close the attempt and hand to staff.
            $payment->update(['status' => 'failed', 'verified_at' => now(), 'provider_response' => $record + ['_lincare' => 'amount_or_currency_mismatch']] + $base);
            $this->workflow->flag($order, "Payment {$payment->reference} reported {$currency} ".($collected ?? '?')
                .' but the order total is TZS '.$payment->amount.'. Check ClickPesa before confirming.');

            return $payment;
        }

        $lateOrder = false;
        DB::transaction(function () use ($payment, $order, $base, &$lateOrder) {
            $payment->update($base + ['status' => 'paid', 'verified_at' => now()]);
            $order->forceFill(['payment_status' => 'paid', 'paid_at' => now(), 'payment_method' => 'clickpesa'])->save();
            // Other open attempts for the same order can no longer be used.
            $order->payments()->whereKeyNot($payment->id)->whereIn('status', ['pending', 'processing'])->update(['status' => 'cancelled']);
            $lateOrder = $order->status === 'cancelled';
        });

        AuditLogger::log('payment.verified', $order, null, ['reference' => $payment->reference, 'amount' => $payment->amount, 'provider_id' => $base['provider_payment_id']]);

        $order->refresh();
        if ($order->status === 'pending_payment') {
            $this->workflow->transition($order, 'awaiting_customer_care_confirmation', null, 'Payment verified with ClickPesa ('.$payment->reference.')');
        } elseif ($lateOrder) {
            // Paid after the window closed and stock was released.
            if ($this->workflow->reinstateAfterLatePayment($order)) {
                $this->notifier->customer($order->refresh(), 'payment_verified');
                $this->notifier->staff($order, 'paid_order_needs_confirmation');
            } else {
                $this->workflow->flag($order, 'Paid after the payment window, but some items are no longer in stock. Contact the customer and refund if needed.');
            }
            $this->notifier->staff($order, 'late_payment');
        }

        return $payment;
    }

    /** The record for our reference, preferring a successful one. */
    private function pickRecord(array $records, string $reference): ?array
    {
        $mine = array_values(array_filter($records, fn ($r) => is_array($r) && ($r['orderReference'] ?? null) === $reference));
        if (! $mine) {
            return null;
        }
        foreach ($mine as $r) {
            if (in_array(strtoupper((string) ($r['status'] ?? '')), self::PAID_STATUSES, true)) {
                return $r;
            }
        }

        return $mine[0];
    }
}
