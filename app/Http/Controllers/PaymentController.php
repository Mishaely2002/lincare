<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhook;
use App\Services\Payments\ClickPesaClient;
use App\Services\Payments\ClickPesaException;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    /**
     * ClickPesa webhook (PAYMENT RECEIVED / PAYMENT FAILED). The payload is
     * stored for audit but NEVER trusted: it only triggers a server-side
     * status query against ClickPesa's API.
     */
    public function webhook(Request $request)
    {
        $payload = $request->json()->all() ?: $request->all();
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        $reference = is_string($data['orderReference'] ?? null) ? mb_substr($data['orderReference'], 0, 40) : null;

        $checksumValid = null;
        if (($key = config('services.clickpesa.checksum_key')) && isset($payload['checksum'])) {
            $checksumValid = hash_equals(ClickPesaClient::checksum($payload, $key), (string) $payload['checksum']);
        }

        $log = PaymentWebhook::create([
            'provider' => 'clickpesa',
            'event' => is_string($payload['event'] ?? null) ? mb_substr($payload['event'], 0, 60) : null,
            'reference' => $reference,
            'payload' => $payload,
            'checksum_valid' => $checksumValid,
        ]);

        $payment = $reference ? Payment::where('reference', $reference)->first() : null;
        if (! $payment) {
            $log->update(['result' => 'unknown_reference', 'processed_at' => now()]);

            return response()->json(['received' => true]);
        }

        $payment = $this->payments->verify($payment);
        $log->update(['result' => 'verified:'.$payment->status, 'processed_at' => now()]);

        return response()->json(['received' => true]);
    }

    /**
     * Return URL configured in the ClickPesa dashboard. ClickPesa does not
     * document query parameters for it, so we send the customer to their most
     * recent order awaiting payment, where the status is verified server-side.
     */
    public function return(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login')->with('status', 'Sign in to see your payment status.');
        }

        $order = $user->orders()->reorder()->where('created_at', '>=', now()->subDays(2))
            ->whereIn('status', ['pending_payment', 'awaiting_customer_care_confirmation', 'cancelled'])
            ->latest('id')->first();

        return $order
            ? redirect()->route('account.orders.payment', $order)
            : redirect()->route('account.orders.index');
    }

    /** "Pay now" — new ClickPesa attempt for an unpaid order still inside its payment window. */
    public function pay(Request $request, Order $order)
    {
        $this->authorizeOwner($request, $order);

        // A payment may already have gone through: check before asking for money again.
        if ($order->payments()->whereIn('status', ['pending', 'processing'])->exists()) {
            $this->payments->verifyOrder($order);
            $order->refresh();
        }

        if ($order->isPaid()) {
            return redirect()->route('account.orders.show', $order)->with('status', 'This order is already paid.');
        }
        if (! $order->paymentWindowOpen()) {
            return redirect()->route('account.orders.show', $order)->with('error', 'The payment window for this order has closed. Please place a new order.');
        }
        if (! $this->payments->available()) {
            return redirect()->route('account.orders.show', $order)->with('error', 'Online payment is temporarily unavailable. Please try again later.');
        }

        try {
            $payment = $this->payments->start($order);
        } catch (ClickPesaException $e) {
            return redirect()->route('account.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->away($payment->checkout_url);
    }

    /** Payment status page shown after returning from ClickPesa; verifies with ClickPesa (throttled). */
    public function status(Request $request, Order $order)
    {
        $this->authorizeOwner($request, $order);
        $this->verifyThrottled($order);

        return view('shop.payment-status', ['order' => $order->refresh()->load(['items', 'payments'])]);
    }

    /** JSON polled by the status page. */
    public function poll(Request $request, Order $order)
    {
        $this->authorizeOwner($request, $order);
        $this->verifyThrottled($order);
        $order->refresh();

        return response()->json([
            'payment_status' => $order->payment_status,
            'status' => $order->status,
            'paid' => $order->isPaid(),
            'attempt' => $order->payments()->value('status'),
            'url' => route('account.orders.show', $order),
        ]);
    }

    private function verifyThrottled(Order $order): void
    {
        if (! $order->isPaid() && $order->payments()->whereIn('status', ['pending', 'processing'])->exists()) {
            // ClickPesa allows 120 requests/min per IP: at most one check per order every 5 seconds.
            RateLimiter::attempt('verify-order:'.$order->id, 1, fn () => $this->payments->verifyOrder($order), 5);
        }
    }

    private function authorizeOwner(Request $request, Order $order): void
    {
        abort_unless($order->user_id && $order->user_id === $request->user()?->id, 404);
    }
}
