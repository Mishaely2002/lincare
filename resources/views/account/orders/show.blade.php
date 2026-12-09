@extends('account.layout')
@php
    use App\Models\Order;
    use App\Support\Money;
    // First time the order reached each status (actual timestamps only — no estimates).
    $reached = $order->histories->filter(fn ($h) => $h->from_status !== $h->to_status)
        ->groupBy('to_status')->map(fn ($g) => $g->first()->created_at);
    $currentIndex = array_search($order->status, Order::FLOW, true);
    $payment = $order->payments->firstWhere('status', 'paid') ?? $order->payments->first();
    $refund = $order->refunds->first();
@endphp

@section('title', 'Order #'.$order->order_number)

@section('account')
<nav class="flex items-center gap-2 text-sm text-muted mb-6">
    <a href="{{ route('account.orders.index') }}" class="hover:text-brand">&larr; My orders</a>
    <span>/</span>
    <span class="text-deep">#{{ $order->order_number }}</span>
</nav>

<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h2 class="text-2xl tracking-tight">Order #{{ $order->order_number }}</h2>
        <p class="mt-1 text-sm text-muted">Placed {{ $order->created_at->format('d M Y, H:i') }}</p>
    </div>
    <div class="flex gap-2">
        <span class="badge {{ $order->badgeClass() }}">{{ $order->statusLabel() }}</span>
        <span class="badge {{ $order->paymentBadgeClass() }}">Payment: {{ $order->paymentLabel() }}</span>
    </div>
</div>

{{-- Pay now --}}
@if ($order->paymentWindowOpen())
    <div class="mt-6 card border-red/30 bg-red/5 p-5">
        <p class="font-semibold text-deep">Payment needed</p>
        <p class="mt-1 text-sm text-muted">Pay {{ Money::format($order->total) }} with ClickPesa before {{ $order->payment_expires_at?->format('H:i, d M') }} or the order is cancelled automatically and your items are released.</p>
        <div class="mt-4 flex flex-wrap gap-3">
            <form method="POST" action="{{ route('account.orders.pay', $order) }}">@csrf<button class="btn btn-red">Pay now with ClickPesa</button></form>
            @if ($order->payments->isNotEmpty())<a href="{{ route('account.orders.payment', $order) }}" class="btn btn-outline">I already paid — check status</a>@endif
        </div>
    </div>
@endif

{{-- Delivery code --}}
@if ($order->status === 'out_for_delivery' && $order->delivery_otp)
    <div class="mt-6 card border-brand bg-brand-50 p-5 text-center">
        <p class="text-xs font-bold uppercase tracking-wider text-muted">Your delivery code</p>
        <p class="mt-1 font-mono text-4xl font-bold tracking-[.3em] text-deep">{{ $order->delivery_otp }}</p>
        <p class="mt-2 text-sm text-muted">Give this code to the rider only after you receive your items. The order is already paid — never pay the rider.</p>
        @if ($order->rider)<p class="mt-2 text-sm text-deep">Rider: <strong>{{ $order->rider->name }}</strong></p>@endif
    </div>
@endif

{{-- Confirm receipt --}}
@if ($order->status === 'delivered')
    <div class="mt-6 card border-[#0F7A3D]/30 bg-[#E7F6EC] p-5">
        <p class="font-semibold text-deep">Did you receive everything?</p>
        <p class="mt-1 text-sm text-muted">Confirm to complete your order. If something is missing or wrong, contact us instead.</p>
        <form method="POST" action="{{ route('account.orders.received', $order) }}" class="mt-4">@csrf<button class="btn btn-primary">Yes, I received my order</button></form>
    </div>
@endif

@if ($order->cancellation_requested_at && $order->status !== 'cancelled')
    <div class="mt-6 alert-info alert"><x-lc-icon name="info" class="size-5 shrink-0" /><p>You asked to cancel this order on {{ $order->cancellation_requested_at->format('d M, H:i') }}. Customer Care will contact you.</p></div>
@endif

{{-- Timeline --}}
<div class="mt-6 card p-5">
    <h3 class="text-base font-semibold mb-4">Order progress</h3>
    @if ($order->status === 'cancelled')
        <p class="text-sm text-red font-semibold">Cancelled {{ $order->cancelled_at?->format('d M Y, H:i') }}{{ $order->cancel_reason ? ' — '.$order->cancel_reason : '' }}</p>
    @endif
    <ol class="mt-2 space-y-0">
        @foreach (Order::FLOW as $i => $status)
            @php
                $at = $reached[$status] ?? ($status === 'pending_payment' ? $order->created_at : null);
                $done = $at && ($currentIndex === false || $i <= $currentIndex);
                $current = $status === $order->status;
            @endphp
            <li class="relative flex gap-3 pb-5 last:pb-0">
                @unless ($loop->last)<span class="absolute left-[11px] top-6 h-full w-0.5 {{ $done && $i < ($currentIndex ?: 0) ? 'bg-brand' : 'bg-line' }}" aria-hidden="true"></span>@endunless
                <span @class([
                    'relative z-10 flex size-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold',
                    'bg-brand text-white' => $done,
                    'bg-light text-muted ring-1 ring-line' => ! $done,
                    'ring-4 ring-brand-100' => $current,
                ])>{{ $done ? '✓' : $i + 1 }}</span>
                <div class="min-w-0">
                    <p @class(['text-sm', 'font-semibold text-deep' => $done || $current, 'text-muted' => ! $done])>{{ Order::STATUSES[$status] }}</p>
                    @if ($done)<p class="text-xs text-muted">{{ $at->format('d M Y, H:i') }}</p>@endif
                </div>
            </li>
        @endforeach
    </ol>
</div>

<div class="mt-6 grid gap-6 md:grid-cols-2">
    <div class="card p-5">
        <h3 class="text-base font-semibold mb-3">Delivery</h3>
        <p class="text-sm text-deep">{{ $order->customer_name }} · {{ $order->customer_phone }}</p>
        <p class="mt-1 text-sm text-muted">{!! implode('<br>', array_map('e', $order->addressLines())) !!}</p>
        @if ($order->delivery_instructions)<p class="mt-2 text-sm"><span class="text-muted">Instructions:</span> {{ $order->delivery_instructions }}</p>@endif
        @if ($order->delivered_at)<p class="mt-2 text-sm text-[#0F7A3D] font-semibold">Delivered {{ $order->delivered_at->format('d M Y, H:i') }}</p>@endif
    </div>
    <div class="card p-5">
        <h3 class="text-base font-semibold mb-3">Payment</h3>
        <dl class="space-y-1 text-sm">
            <div class="flex justify-between"><dt class="text-muted">Method</dt><dd class="text-deep">ClickPesa</dd></div>
            <div class="flex justify-between"><dt class="text-muted">Status</dt><dd class="text-deep">{{ $order->paymentLabel() }}</dd></div>
            @if ($payment)<div class="flex justify-between"><dt class="text-muted">Reference</dt><dd class="font-mono text-deep">{{ $payment->reference }}</dd></div>@endif
            @if ($order->paid_at)<div class="flex justify-between"><dt class="text-muted">Paid</dt><dd class="text-deep">{{ $order->paid_at->format('d M Y, H:i') }}</dd></div>@endif
            @if ($refund)<div class="flex justify-between"><dt class="text-muted">Refund</dt><dd class="text-deep">{{ Money::format($refund->amount) }} · {{ \App\Models\Refund::STATUSES[$refund->status] ?? $refund->status }}</dd></div>@endif
        </dl>
    </div>
</div>

<div class="mt-6 card p-5">
    <h3 class="text-base font-semibold mb-4">Items</h3>
    <ul class="divide-y divide-line">
        @foreach ($order->items as $item)
            <li class="flex gap-4 py-3">
                <div class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-light">
                    @if ($item->product?->primary_image_url)
                        <img src="{{ $item->product->primary_image_url }}" alt="" class="size-full object-cover">
                    @else
                        <x-lc-icon name="basket" class="size-6 text-brand/25" />
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-deep">{{ $item->display_name }}</p>
                    <p class="text-sm text-muted">{{ $item->quantity }} × {{ Money::format($item->unit_price) }}</p>
                </div>
                <span class="font-semibold text-deep whitespace-nowrap">{{ Money::format($item->line_total) }}</span>
            </li>
        @endforeach
    </ul>
    <dl class="mt-4 space-y-1 border-t border-line pt-4 text-sm">
        <div class="flex justify-between"><dt class="text-muted">Products</dt><dd class="text-deep">{{ Money::format($order->subtotal) }}</dd></div>
        <div class="flex justify-between"><dt class="text-muted">Delivery</dt><dd class="text-deep">{{ $order->delivery_fee ? Money::format($order->delivery_fee) : 'Free' }}</dd></div>
        <div class="flex justify-between text-lg font-bold"><dt>Total</dt><dd>{{ Money::format($order->total) }}</dd></div>
    </dl>
</div>

{{-- Cancel --}}
@if ($order->canBeCancelledByCustomer())
    <details class="mt-6 card p-5">
        <summary class="cursor-pointer font-semibold text-deep">Cancel this order</summary>
        <p class="mt-2 text-sm text-muted">{{ $order->isPaid() ? 'Your order is paid. Customer Care will review your request and arrange a refund.' : 'Your order has not been paid, so it will be cancelled straight away.' }}</p>
        <form method="POST" action="{{ route('account.orders.cancel', $order) }}" class="mt-3 space-y-3">
            @csrf
            <x-field name="reason" label="Reason" required maxlength="250" />
            <button class="btn btn-outline text-red border-red/40">{{ $order->isPaid() ? 'Request cancellation' : 'Cancel order' }}</button>
        </form>
    </details>
@endif

<div class="mt-6">@include('shop.partials.support-card')</div>
@endsection
