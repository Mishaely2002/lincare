@extends('layouts.shop')
@php use App\Support\Money; @endphp

@section('title', 'Checkout — review and pay')

@section('content')
<div class="container-site py-8">
    @include('shop.partials.checkout-steps', ['step' => 2])

    @if (! empty($issues))
        <div class="alert-warn alert mb-6" role="status">
            <x-lc-icon name="info" class="size-5 shrink-0" />
            <div>
                <p class="font-semibold">We updated your cart to match current prices and stock:</p>
                <ul class="mt-1 list-disc pl-5">@foreach ($issues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
            </div>
        </div>
    @endif

    <div class="grid gap-8 lg:grid-cols-[1fr_380px]">
        <section class="space-y-6">
            <h1 class="text-3xl sm:text-4xl">Review your order</h1>

            <div class="card p-5 sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <h2 class="text-xl tracking-tight">Deliver to</h2>
                    <a href="{{ route('checkout') }}" class="text-sm font-semibold text-brand hover:underline">Change</a>
                </div>
                <dl class="mt-4 grid gap-3 text-[15px] sm:grid-cols-2">
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-muted">Name</dt><dd class="text-deep">{{ $draft['customer_name'] }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase tracking-wider text-muted">Phone</dt><dd class="text-deep">{{ $draft['customer_phone'] }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs font-bold uppercase tracking-wider text-muted">Email</dt><dd class="text-deep break-all">{{ $draft['customer_email'] }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs font-bold uppercase tracking-wider text-muted">Address</dt>
                        <dd class="text-deep">{{ collect([$draft['house_number'] ?? null, $draft['street']])->filter()->implode(', ') }}<br>{{ $area->ward }}, {{ $area->district }}, {{ $area->region }}
                            @if (! empty($draft['landmark']))<br><span class="text-muted">Landmark:</span> {{ $draft['landmark'] }}@endif
                            @if (! empty($draft['gps_latitude']))<br><span class="font-semibold text-[#0F7A3D]">GPS location shared{{ ! empty($draft['gps_accuracy']) ? ' (about '.number_format((float) $draft['gps_accuracy']).' m)' : '' }}</span>@endif</dd></div>
                    @if (! empty($draft['delivery_instructions']))
                        <div class="sm:col-span-2"><dt class="text-xs font-bold uppercase tracking-wider text-muted">Instructions</dt><dd class="text-deep">{{ $draft['delivery_instructions'] }}</dd></div>
                    @endif
                </dl>
            </div>

            <div class="card p-5 sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <h2 class="text-xl tracking-tight">Items</h2>
                    <a href="{{ route('cart.show') }}" class="text-sm font-semibold text-brand hover:underline">Edit cart</a>
                </div>
                <ul class="mt-4 divide-y divide-line">
                    @foreach ($items as $item)
                        <li class="flex gap-4 py-3">
                            <div class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-light">
                                @if ($item->product->primary_image_url)
                                    <img src="{{ $item->product->primary_image_url }}" alt="" class="size-full object-cover">
                                @else
                                    <x-lc-icon name="basket" class="size-6 text-brand/25" />
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-deep">{{ $item->product->name }}</p>
                                <p class="text-sm text-muted">{{ $item->quantity }} × {{ Money::format($item->unit_price) }}</p>
                            </div>
                            <span class="font-semibold text-deep whitespace-nowrap">{{ Money::format($item->unit_price * $item->quantity) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        <aside class="space-y-6 lg:sticky lg:top-24 self-start">
            <div class="card p-5">
                <h2 class="text-xl tracking-tight mb-4">Payment summary</h2>
                <dl class="space-y-2 text-[15px]">
                    <div class="flex justify-between"><dt class="text-muted">Products</dt><dd class="font-semibold text-deep">{{ Money::format($quote['subtotal']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">Delivery ({{ $area->ward }})</dt>
                        <dd class="font-semibold {{ $quote['free_delivery'] ? 'text-[#0F7A3D]' : 'text-deep' }}">{{ $quote['free_delivery'] ? 'FREE' : Money::format($quote['delivery_fee']) }}</dd></div>
                    @if ($quote['amount_to_free'] > 0)
                        <p class="text-xs text-muted">Add {{ Money::format($quote['amount_to_free']) }} more in products for free delivery (Dar es Salaam orders of {{ Money::format($quote['threshold']) }} or more).</p>
                    @endif
                    <div class="mt-3 flex justify-between border-t border-line pt-3 text-lg font-bold"><dt>Total to pay</dt><dd>{{ Money::format($quote['total']) }}</dd></div>
                </dl>

                @if ($paymentsAvailable)
                    <form method="POST" action="{{ route('checkout.place') }}" class="mt-5" data-once>
                        @csrf
                        <button class="btn btn-red w-full py-4 text-lg">
                            Pay {{ Money::format($quote['total']) }} with ClickPesa <x-lc-icon name="arrow-right" class="size-5" />
                        </button>
                    </form>
                    <ul class="mt-4 space-y-1 text-xs text-muted">
                        <li>• You'll be taken to ClickPesa's secure page to pay by mobile money or card.</li>
                        <li>• Full payment is required. We do not accept cash on delivery.</li>
                        <li>• Your items are held for {{ $paymentWindow }} minutes while you pay.</li>
                        <li>• After payment is verified, Customer Care confirms your order.</li>
                    </ul>
                @else
                    <div class="alert-warn alert mt-5" role="status">
                        <x-lc-icon name="alert" class="size-5 shrink-0" />
                        <p class="text-sm">Online payment is not available yet, so orders cannot be placed right now. Please contact us.</p>
                    </div>
                @endif
            </div>
            @include('shop.partials.support-card')
        </aside>
    </div>
</div>
<script>
document.querySelectorAll('form[data-once]').forEach(f => f.addEventListener('submit', () => {
    const b = f.querySelector('button'); b.disabled = true; b.textContent = 'Opening ClickPesa…';
}));
</script>
@endsection
