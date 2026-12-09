@extends('account.layout')

@section('title', 'My account')

@php
    use App\Models\Order;
    use App\Support\Money;

    $firstName = str($user->name)->before(' ');
    $hasCart = $cartItems->isNotEmpty();
    // Where the customer is in the ordering journey (for the step guide).
    $journey = $awaitingPayment->isNotEmpty() ? 3 : ($hasCart ? 2 : ($activeOrder ? 4 : 1));
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $trackSteps = [
        'awaiting_customer_care_confirmation' => 'Paid',
        'confirmed' => 'Confirmed',
        'processing' => 'Preparing',
        'ready_for_dispatch' => 'Ready',
        'out_for_delivery' => 'On the way',
        'delivered' => 'Delivered',
    ];
@endphp

@section('account')
<div class="space-y-6">
    {{-- ── Welcome ─────────────────────────────────────────────── --}}
    <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#0A1AA8] to-[#08085A] p-6 text-white sm:p-8">
        <span class="pointer-events-none absolute -right-10 -top-10 size-44 rounded-full bg-white/5"></span>
        <span class="pointer-events-none absolute -bottom-16 right-24 size-40 rounded-full bg-[#E80909]/20"></span>
        <div class="relative flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-white/70">{{ $greeting }},</p>
                <h2 class="mt-1 text-3xl text-white">Habari, {{ $firstName }}!</h2>
                <p class="mt-2 max-w-lg text-white/80">
                    @if ($awaitingPayment->isNotEmpty())
                        You have {{ $awaitingPayment->count() === 1 ? 'an order' : $awaitingPayment->count().' orders' }} waiting for payment.
                    @elseif ($hasCart)
                        Your cart is ready — confirm your order, request delivery and pay securely.
                    @elseif ($activeOrder)
                        Your order #{{ $activeOrder->order_number }} is {{ strtolower($activeOrder->statusLabel()) }}.
                    @else
                        Everything you need for home, car and personal care — delivered in Dar es Salaam.
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                @if ($hasCart)
                    <a href="#your-cart" class="btn bg-white text-deep hover:bg-brand-50">Review my cart</a>
                @endif
                <a href="{{ route('shop.home') }}" class="btn btn-red">Shop now <x-lc-icon name="arrow-right" class="size-4" /></a>
            </div>
        </div>
    </section>

    {{-- ── How ordering works (current step highlighted) ─────────── --}}
    <ol class="grid grid-cols-2 gap-2 sm:grid-cols-4" aria-label="Ordering steps">
        @foreach ([[1, 'cart', 'Add to cart'], [2, 'map-pin', 'Confirm & request delivery'], [3, 'shield', 'Pay with ClickPesa'], [4, 'truck', 'Track delivery']] as [$n, $icon, $label])
            <li @class(['flex items-center gap-2.5 rounded-xl border p-3 text-sm font-semibold',
                'border-brand bg-brand-50 text-brand' => $n === $journey,
                'border-line bg-white text-deep/70' => $n !== $journey])
                @if ($n === $journey) aria-current="step" @endif>
                <span @class(['flex size-8 shrink-0 items-center justify-center rounded-full',
                    'bg-brand text-white' => $n === $journey, 'bg-light text-deep/60' => $n !== $journey])><x-lc-icon :name="$icon" class="size-4" /></span>
                <span class="leading-tight"><span class="block text-[11px] font-bold uppercase tracking-wider opacity-70">Step {{ $n }}</span>{{ $label }}</span>
            </li>
        @endforeach
    </ol>

    {{-- ── Orders waiting for payment ─────────────────────────────── --}}
    @foreach ($awaitingPayment as $order)
        <section class="rounded-2xl border-2 border-[#E80909]/30 bg-red-50 p-5 sm:p-6" aria-label="Payment needed for order {{ $order->order_number }}">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex gap-3">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-red text-white"><x-lc-icon name="clock" class="size-5" /></span>
                    <div>
                        <p class="font-bold text-deep">Complete payment for order #{{ $order->order_number }}</p>
                        <p class="mt-0.5 text-sm text-muted">
                            {{ $order->items->sum('quantity') }} items · <strong class="text-deep">{{ Money::format($order->total) }}</strong>
                            @if ($order->delivery_fee == 0) (free delivery) @else (incl. {{ Money::format($order->delivery_fee) }} delivery) @endif
                        </p>
                        @if ($order->payment_expires_at)
                            <p class="mt-1 text-sm font-semibold text-red">
                                Time left: <span data-countdown="{{ $order->payment_expires_at->toIso8601String() }}">{{ now()->diffForHumans($order->payment_expires_at, true) }}</span>
                                <span class="font-normal text-muted">— unpaid orders are cancelled automatically.</span>
                            </p>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('account.orders.pay', $order) }}">@csrf<button class="btn btn-red">Pay now with ClickPesa</button></form>
                    @if ($order->payments->isNotEmpty())
                        <a href="{{ route('account.orders.payment', $order) }}" class="btn btn-outline bg-white">I already paid — check status</a>
                    @endif
                </div>
            </div>
            <p class="mt-3 text-xs text-muted">Your order is confirmed only after ClickPesa confirms the payment to us — screenshots or SMS messages are not needed.</p>
        </section>
    @endforeach

    {{-- ── Cart ready to confirm ──────────────────────────────────── --}}
    <section id="your-cart" class="card scroll-mt-40 p-5 sm:p-6">
        <div class="flex items-center justify-between gap-3">
            <h2 class="flex items-center gap-2 text-xl"><x-lc-icon name="cart" class="size-6 text-brand" /> Your cart</h2>
            @if ($hasCart)<a href="{{ route('cart.show') }}" class="text-sm font-semibold text-brand hover:underline">Edit cart</a>@endif
        </div>

        @if ($cartIssues)
            <div class="alert-warn alert mt-4" role="status">
                <x-lc-icon name="info" class="size-5 shrink-0" />
                <div><p class="font-semibold">We updated your cart to match current prices and stock:</p>
                    <ul class="mt-1 list-disc pl-5">@foreach ($cartIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul></div>
            </div>
        @endif

        @if ($hasCart)
            <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_320px]">
                <ul class="divide-y divide-line">
                    @foreach ($cartItems as $item)
                        <li class="flex items-center gap-3 py-3">
                            <span class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-light">
                                @if ($item->product->primary_image_url)<img src="{{ $item->product->primary_image_url }}" alt="" class="size-full object-contain p-1">@else<x-lc-icon name="basket" class="size-6 text-brand/25" />@endif
                            </span>
                            <span class="min-w-0 flex-1">
                                <a href="{{ route('shop.product', $item->product->slug) }}" class="block truncate font-semibold text-deep hover:text-brand">{{ $item->product->name }}</a>
                                <span class="text-sm text-muted">{{ $item->quantity }} × {{ Money::format($item->unit_price) }}</span>
                            </span>
                            <span class="whitespace-nowrap font-bold text-deep">{{ Money::format($item->unit_price * $item->quantity) }}</span>
                        </li>
                    @endforeach
                </ul>

                <div class="space-y-3 rounded-2xl bg-[#F3F5FC] p-4">
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-muted">Products ({{ $cartItems->sum('quantity') }})</dt><dd class="font-semibold text-deep">{{ Money::format($cartSubtotal) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-muted">Delivery</dt>
                            <dd class="font-semibold {{ $delivery['qualifies'] ? 'text-[#0F7A3D]' : 'text-deep' }}">{{ $delivery['qualifies'] ? 'FREE in Dar es Salaam' : 'From '.Money::format($defaultFee) }}</dd></div>
                        <div class="flex justify-between border-t border-line pt-2 text-base font-extrabold text-deep"><dt>Estimated total</dt>
                            <dd>{{ Money::format($cartSubtotal + ($delivery['qualifies'] ? 0 : $defaultFee)) }}</dd></div>
                    </dl>

                    @include('shop.partials.delivery-progress', ['delivery' => $delivery])

                    @if ($defaultAddress)
                        <p class="flex gap-2 text-xs text-muted"><x-lc-icon name="map-pin" class="size-4 shrink-0 text-red" />
                            <span>Saved address: <strong class="text-deep">{{ collect([$defaultAddress->street, $defaultAddress->ward, $defaultAddress->district])->filter()->unique()->implode(', ') }}</strong></span></p>
                    @endif

                    <a href="{{ route('checkout') }}" class="btn btn-red w-full">Confirm order &amp; request delivery <x-lc-icon name="arrow-right" class="size-4" /></a>
                    <p class="text-xs leading-relaxed text-muted">Next: choose your delivery area and address, review the exact total, then pay securely with ClickPesa. The final delivery fee depends on your area.</p>
                </div>
            </div>
        @else
            <div class="mt-4 flex flex-col items-center rounded-2xl bg-[#F3F5FC] px-6 py-8 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-white text-brand shadow-sm"><x-lc-icon name="cart" class="size-6" /></span>
                <p class="mt-3 font-semibold text-deep">Your cart is empty</p>
                <p class="mt-1 text-sm text-muted">Free delivery in Dar es Salaam on orders of {{ Money::format($delivery['threshold']) }} or more.</p>
                <a href="{{ route('shop.catalogue') }}" class="btn btn-primary mt-4">Start shopping</a>
            </div>
        @endif
    </section>

    {{-- ── Live order tracker ─────────────────────────────────────── --}}
    @if ($activeOrder)
        @php $current = array_search($activeOrder->status, array_keys($trackSteps), true); @endphp
        <section class="card p-5 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="flex items-center gap-2 text-xl"><x-lc-icon name="truck" class="size-6 text-brand" /> Track your order</h2>
                    <p class="mt-1 text-sm text-muted">#{{ $activeOrder->order_number }} · {{ $activeOrder->items->sum('quantity') }} items · {{ Money::format($activeOrder->total) }}</p>
                </div>
                <a href="{{ route('account.orders.show', $activeOrder) }}" class="btn btn-outline btn-sm">Order details</a>
            </div>
            <ol class="mt-5 grid grid-cols-6 gap-1" aria-label="Order progress">
                @foreach (array_values($trackSteps) as $i => $label)
                    <li class="flex flex-col items-center gap-1.5 text-center" @if ($i === $current) aria-current="step" @endif>
                        <span @class(['h-2 w-full rounded-full',
                            'bg-[#0F7A3D]' => $i < $current, 'bg-brand' => $i === $current, 'bg-line' => $i > $current])></span>
                        <span @class(['text-[11px] font-semibold leading-tight sm:text-xs',
                            'text-brand' => $i === $current, 'text-deep/70' => $i < $current, 'text-muted/70' => $i > $current])>{{ $label }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="mt-4 rounded-xl bg-brand-50 p-3 text-sm text-deep">
                <strong>{{ $activeOrder->statusLabel() }}.</strong>
                @switch($activeOrder->status)
                    @case('awaiting_customer_care_confirmation') Payment received — Customer Care will confirm your order shortly. @break
                    @case('confirmed') Your order is confirmed and will be prepared soon. @break
                    @case('processing') We are packing your items. @break
                    @case('ready_for_dispatch') Packed and waiting for a rider. @break
                    @case('out_for_delivery') A rider is on the way. Give them your delivery code when the items arrive. @break
                    @case('delivered') Delivered — thank you for shopping with LinCare! @break
                @endswitch
            </p>
        </section>
    @endif

    {{-- ── At a glance ─────────────────────────────────────────────── --}}
    <section class="lc-stats grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['shopping-bag', 'Total orders', $orderCount, 'text-deep', route('account.orders.index')],
            ['clock', 'In progress', $pendingOrders, 'text-[#9A5B00]', route('account.orders.index')],
            ['tag', 'Total spent', Money::format($totalSpent), 'text-deep', null],
            ['truck', 'Free deliveries', $freeDeliveries, 'text-[#0F7A3D]', null],
        ] as [$icon, $label, $value, $tone, $url])
            @php $tag = $url ? 'a' : 'div'; @endphp
            <{{ $tag }} @if ($url) href="{{ $url }}" @endif class="card flex items-center gap-3 p-4 {{ $url ? 'transition hover:-translate-y-0.5 hover:border-brand' : '' }}">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand"><x-lc-icon :name="$icon" class="size-5" /></span>
                <span class="min-w-0"><span class="block text-xs font-bold uppercase tracking-wider text-muted">{{ $label }}</span>
                    <span class="block truncate text-xl font-extrabold {{ $tone }}">{{ $value }}</span></span>
            </{{ $tag }}>
        @endforeach
    </section>

    {{-- ── Wishlist alerts ─────────────────────────────────────────── --}}
    @if ($wishlistDeals->isNotEmpty())
        <section class="card p-5 sm:p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="flex items-center gap-2 text-xl"><x-lc-icon name="heart" class="size-6 text-red" /> Wishlist alerts</h2>
                <a href="{{ route('account.wishlist') }}" class="text-sm font-semibold text-brand hover:underline">Open wishlist</a>
            </div>
            <ul class="mt-4 grid gap-3 sm:grid-cols-3">
                @foreach ($wishlistDeals as $p)
                    @php $onOffer = $p->compare_at_price && $p->compare_at_price > $p->price; @endphp
                    <li class="flex items-center gap-3 rounded-xl border border-line p-3">
                        <span class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-light">
                            @if ($p->primary_image_url)<img src="{{ $p->primary_image_url }}" alt="" class="size-full object-contain p-1">@else<x-lc-icon name="basket" class="size-5 text-brand/25" />@endif
                        </span>
                        <span class="min-w-0 flex-1">
                            <a href="{{ route('shop.product', $p->slug) }}" class="block truncate text-sm font-semibold text-deep hover:text-brand">{{ $p->name }}</a>
                            @if ($onOffer)
                                <span class="badge badge-danger mt-0.5">Price drop −{{ round(($p->compare_at_price - $p->price) / $p->compare_at_price * 100) }}%</span>
                            @else
                                <span class="badge-warn badge mt-0.5">Only {{ $p->availableQuantity() }} left</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ── Buy again ───────────────────────────────────────────────── --}}
    @if ($buyAgain->isNotEmpty())
        <section>
            <h2 class="mb-4 flex items-center gap-2 text-xl"><x-lc-icon name="basket" class="size-6 text-brand" /> Buy again</h2>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                @foreach ($buyAgain as $product)<x-product-card :product="$product" />@endforeach
            </div>
        </section>
    @endif

    {{-- ── Picks for you ───────────────────────────────────────────── --}}
    @if ($picks->isNotEmpty())
        <section>
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 class="flex items-center gap-2 text-xl"><x-lc-icon name="sparkle" class="size-6 text-[#F5A400]" /> {{ $buyAgain->isNotEmpty() || $wishlistCount ? 'Picked for you' : 'Popular right now' }}</h2>
                <a href="{{ route('shop.catalogue') }}" class="text-sm font-semibold text-brand hover:underline">See all</a>
            </div>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                @foreach ($picks as $product)<x-product-card :product="$product" />@endforeach
            </div>
        </section>
    @endif

    {{-- ── Recent orders ───────────────────────────────────────────── --}}
    @if ($recentOrders->isNotEmpty())
        <section class="card overflow-hidden">
            <div class="flex items-center justify-between gap-4 p-5 pb-3">
                <h2 class="text-xl">Recent orders</h2>
                <a href="{{ route('account.orders.index') }}" class="link-arrow text-sm">View all <x-lc-icon name="arrow-right" class="size-4" /></a>
            </div>
            <div class="overflow-x-auto">
                <table class="lc-rtable min-w-full divide-y divide-line text-sm">
                    <thead class="bg-light text-left text-xs font-semibold uppercase tracking-wider text-muted">
                        <tr><th class="px-5 py-3">Order</th><th class="px-5 py-3">Date</th><th class="px-5 py-3">Status</th><th class="px-5 py-3 text-right">Total</th><th class="px-5 py-3"></th></tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @foreach ($recentOrders as $order)
                            <tr class="transition-colors hover:bg-brand-50/50">
                                <td class="px-5 py-3.5 font-semibold text-deep">#{{ $order->order_number }}<span class="block text-xs font-normal text-muted">{{ $order->items_count }} {{ Str::plural('item', $order->items_count) }}</span></td>
                                <td data-label="Date" class="px-5 py-3.5 text-deep">{{ $order->created_at->format('d M Y') }}</td>
                                <td data-label="Status" class="px-5 py-3.5"><span class="{{ $order->badgeClass() }}">{{ $order->statusLabel() }}</span></td>
                                <td data-label="Total" class="px-5 py-3.5 text-right font-semibold text-deep">{{ Money::format($order->total) }}</td>
                                <td class="lc-rtable__action px-5 py-3.5 text-right">
                                    @if ($order->paymentWindowOpen())
                                        <form method="POST" action="{{ route('account.orders.pay', $order) }}" class="inline">@csrf<button class="font-semibold text-red hover:underline">Pay now</button></form>
                                    @else
                                        <a href="{{ route('account.orders.show', $order) }}" class="font-semibold text-brand hover:underline">View</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    {{-- ── Shortcuts ──────────────────────────────────────────────── --}}
    <section class="grid gap-3 sm:grid-cols-3">
        <a href="{{ route('account.addresses') }}" class="card flex items-center gap-3 p-4 transition hover:-translate-y-0.5 hover:border-brand">
            <span class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand"><x-lc-icon name="map-pin" /></span>
            <span><span class="block font-semibold text-deep">Addresses</span><span class="text-sm text-muted">{{ $addressCount }} saved</span></span>
        </a>
        <a href="{{ route('account.wishlist') }}" class="card flex items-center gap-3 p-4 transition hover:-translate-y-0.5 hover:border-brand">
            <span class="flex size-11 items-center justify-center rounded-xl bg-red-50 text-red"><x-lc-icon name="heart" /></span>
            <span><span class="block font-semibold text-deep">Wishlist</span><span class="text-sm text-muted">{{ $wishlistCount }} saved</span></span>
        </a>
        <a href="{{ route('account.profile') }}" class="card flex items-center gap-3 p-4 transition hover:-translate-y-0.5 hover:border-brand">
            <span class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand"><x-lc-icon name="user" /></span>
            <span><span class="block font-semibold text-deep">Profile</span><span class="text-sm text-muted">Details &amp; password</span></span>
        </a>
    </section>
</div>

<script>
    // Payment-window countdowns (display only; the server enforces expiry).
    (function () {
        var els = document.querySelectorAll('[data-countdown]');
        if (!els.length) return;
        function tick() {
            els.forEach(function (el) {
                var ms = new Date(el.dataset.countdown) - new Date();
                if (ms <= 0) { el.textContent = 'expired — refresh the page'; return; }
                var m = Math.floor(ms / 60000), s = Math.floor(ms % 60000 / 1000);
                el.textContent = (m >= 60 ? Math.floor(m / 60) + 'h ' + (m % 60) + 'm' : m + 'm ' + (s < 10 ? '0' : '') + s + 's');
            });
        }
        tick(); setInterval(tick, 1000);
    })();
</script>
@endsection
