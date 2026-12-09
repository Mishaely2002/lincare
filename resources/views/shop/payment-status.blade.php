@extends('layouts.shop')
@php use App\Support\Money; $paid = $order->isPaid(); $open = $order->paymentWindowOpen(); $latest = $order->payments->first(); @endphp

@section('title', 'Payment status — order #'.$order->order_number)

@section('content')
<div class="container-site max-w-2xl py-10">
    @include('shop.partials.checkout-steps', ['step' => 3])

    <div class="card p-6 sm:p-8 text-center" data-payment-status data-poll="{{ ! $paid && $open ? route('account.orders.payment.poll', $order) : '' }}">
        @if ($paid)
            <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-[#E7F6EC] text-[#0F7A3D]"><x-lc-icon name="check-circle" class="size-9" /></span>
            <h1 class="mt-4 text-3xl">Payment received</h1>
            <p class="mt-2 text-muted">We verified your payment of <strong class="text-deep">{{ Money::format($order->total) }}</strong> with ClickPesa. Customer Care will confirm order #{{ $order->order_number }} shortly. You'll get an email at each step.</p>
        @elseif ($order->status === 'cancelled')
            <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-red/10 text-red"><x-lc-icon name="x" class="size-9" /></span>
            <h1 class="mt-4 text-3xl">Order cancelled</h1>
            <p class="mt-2 text-muted">This order was cancelled{{ $order->cancel_reason ? ': '.$order->cancel_reason : '' }}. If money left your account, contact us with order #{{ $order->order_number }}.</p>
        @elseif ($latest && $latest->status === 'failed')
            <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-red/10 text-red"><x-lc-icon name="alert" class="size-9" /></span>
            <h1 class="mt-4 text-3xl">Payment not completed</h1>
            <p class="mt-2 text-muted">ClickPesa reported that the payment did not go through. You can try again while the payment window is open.</p>
        @else
            <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-brand-50 text-brand"><x-lc-icon name="clock" class="size-9" /></span>
            <h1 class="mt-4 text-3xl">Checking your payment…</h1>
            <p class="mt-2 text-muted">We are confirming your payment with ClickPesa. This page updates automatically. If you approved the payment on your phone, please wait a moment.</p>
        @endif

        <dl class="mx-auto mt-6 max-w-sm space-y-1 text-left text-sm">
            <div class="flex justify-between"><dt class="text-muted">Order</dt><dd class="font-semibold text-deep">#{{ $order->order_number }}</dd></div>
            <div class="flex justify-between"><dt class="text-muted">Amount</dt><dd class="font-semibold text-deep">{{ Money::format($order->total) }}</dd></div>
            @if ($latest)<div class="flex justify-between"><dt class="text-muted">Payment reference</dt><dd class="font-mono text-deep">{{ $latest->reference }}</dd></div>@endif
            @if (! $paid && $open && $order->payment_expires_at)<div class="flex justify-between"><dt class="text-muted">Pay before</dt><dd class="text-deep">{{ $order->payment_expires_at->format('H:i, d M') }}</dd></div>@endif
        </dl>

        <div class="mt-8 flex flex-wrap justify-center gap-3">
            @if (! $paid && $open)
                <form method="POST" action="{{ route('account.orders.pay', $order) }}">@csrf
                    <button class="btn btn-red">Pay now with ClickPesa</button>
                </form>
            @endif
            <a href="{{ route('account.orders.show', $order) }}" class="btn btn-outline">View order</a>
        </div>
    </div>

    <div class="mt-6">@include('shop.partials.support-card')</div>
</div>
<script>
(() => {
    const el = document.querySelector('[data-payment-status]');
    const url = el && el.dataset.poll;
    if (!url) return;
    let tries = 0;
    const tick = async () => {
        if (++tries > 40) return;                       // ~5 minutes
        try {
            const r = await fetch(url, {headers: {Accept: 'application/json'}});
            const d = await r.json();
            if (d.paid || d.attempt === 'failed' || d.status === 'cancelled') { location.reload(); return; }
        } catch (e) {}
        setTimeout(tick, 7000);
    };
    setTimeout(tick, 5000);
})();
</script>
@endsection
