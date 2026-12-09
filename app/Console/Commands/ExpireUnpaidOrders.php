<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderWorkflow;
use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;

/**
 * Runs every 5 minutes (routes/console.php):
 *  1. re-checks open ClickPesa attempts (catches missed webhooks);
 *  2. cancels orders whose payment window closed unpaid and releases their stock.
 */
class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid';

    protected $description = 'Verify pending ClickPesa payments and cancel unpaid orders after the payment window';

    public function handle(PaymentService $payments, OrderWorkflow $workflow): int
    {
        $verified = 0;
        $expired = 0;

        Order::where('status', 'pending_payment')->where('payment_status', '!=', 'paid')
            ->whereHas('payments', fn ($q) => $q->whereIn('status', ['pending', 'processing']))
            ->where('created_at', '>=', now()->subDays(3))
            ->each(function (Order $order) use ($payments, &$verified) {
                if ($payments->available()) {
                    $payments->verifyOrder($order);
                    $verified++;
                }
            });

        Order::where('status', 'pending_payment')->where('payment_status', '!=', 'paid')
            ->where('payment_expires_at', '<', now())
            ->each(function (Order $order) use ($workflow, &$expired) {
                // A payment still being processed at ClickPesa gets a short grace period.
                if ($order->payments()->where('status', 'processing')->exists() && $order->payment_expires_at->gt(now()->subMinutes(30))) {
                    return;
                }
                try {
                    $workflow->transition($order, 'cancelled', null, 'Payment window expired', ['reason' => 'Not paid within the payment window']);
                    $expired++;
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        $this->info("Verified {$verified} order(s); cancelled {$expired} unpaid order(s).");

        return self::SUCCESS;
    }
}
