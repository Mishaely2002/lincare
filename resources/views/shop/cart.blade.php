@extends('layouts.shop')

@section('title', 'Your cart')

@section('content')
<div class="container-site py-8">
    <h1 class="text-3xl sm:text-4xl">Your cart</h1>

    @if ($issuesNow && ! session('issues'))
        <div class="alert-warn alert mt-5" role="status">
            <x-lc-icon name="info" class="size-5 shrink-0" />
            <div><p class="font-semibold">We updated your cart to match current prices and stock:</p>
                <ul class="mt-1 list-disc pl-5">@foreach ($issuesNow as $issue)<li>{{ $issue }}</li>@endforeach</ul></div>
        </div>
    @endif

    @if ($items->isEmpty())
        <div class="card mt-6 flex flex-col items-center px-6 py-16 text-center">
            <span class="flex size-16 items-center justify-center rounded-full bg-brand-50 text-brand"><x-lc-icon name="cart" class="size-8" /></span>
            <h2 class="mt-5 text-2xl">Your cart is empty</h2>
            <p class="mt-2 text-muted">Find everyday essentials and add them here.</p>
            <a href="{{ route('shop.catalogue') }}" class="btn btn-primary mt-6">Start shopping</a>
        </div>
    @else
        <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_360px]">
            <ul class="card divide-y divide-line" aria-label="Cart items">
                @foreach ($items as $item)
                    @php $product = $item->product; $limit = $product->purchasableLimit(); @endphp
                    <li class="flex gap-4 p-4 sm:p-5">
                        <a href="{{ route('shop.product', $product->slug) }}" class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-light sm:size-24">
                            @if ($product->primary_image_url)<img src="{{ $product->primary_image_url }}" alt="" class="size-full object-contain p-1.5">@else<x-lc-icon name="basket" class="size-8 text-brand/25" />@endif
                        </a>
                        <div class="flex min-w-0 flex-1 flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <a href="{{ route('shop.product', $product->slug) }}" class="font-semibold text-deep hover:text-brand">{{ $product->name }}</a>
                                <p class="text-sm text-muted">{{ $product->unit_label }} · {{ $product->formatted_price }} each</p>
                                @if ($limit <= ($product->inventory?->low_stock_threshold ?? 0))
                                    <p class="badge-warn badge mt-1">Only {{ $product->availableQuantity() }} left</p>
                                @endif
                            </div>
                            <div class="lc-cart-actions flex items-center justify-between gap-4 sm:flex-col sm:items-end">
                                <form method="POST" action="{{ route('cart.update', $item) }}" class="flex items-center gap-2">
                                    @csrf @method('PATCH')
                                    <label for="qty-{{ $item->id }}" class="sr-only">Quantity of {{ $product->name }}</label>
                                    <div class="flex items-center rounded-lg border border-line bg-white" data-stepper data-autosubmit-stepper>
                                        <button type="button" class="px-2.5 py-2 hover:text-brand" data-step="-1" aria-label="Decrease"><x-lc-icon name="minus" class="size-4" /></button>
                                        <input id="qty-{{ $item->id }}" type="number" name="quantity" value="{{ $item->quantity }}" min="0" max="{{ $limit }}" inputmode="numeric" class="w-12 border-0 text-center font-semibold focus:ring-0">
                                        <button type="button" class="px-2.5 py-2 hover:text-brand" data-step="1" aria-label="Increase"><x-lc-icon name="plus" class="size-4" /></button>
                                    </div>
                                    <noscript><button class="btn btn-outline btn-sm">Update</button></noscript>
                                </form>
                                <p class="price">{{ \App\Support\Money::format($item->unit_price * $item->quantity) }}</p>
                                <form method="POST" action="{{ route('cart.remove', $item) }}">
                                    @csrf @method('DELETE')
                                    <button class="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-red"><x-lc-icon name="trash" class="size-4" /> Remove</button>
                                </form>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            <aside class="card h-fit space-y-4 p-5 lg:sticky lg:top-44" aria-label="Cart summary">
                <h2 class="text-xl">Summary</h2>
                <dl class="space-y-2 text-[15px]">
                    <div class="flex justify-between"><dt class="text-muted">Items ({{ $items->sum('quantity') }})</dt><dd class="price">{{ \App\Support\Money::format($subtotal) }}</dd></div>
                </dl>
                <div class="flex justify-between border-t border-line pt-4 text-lg"><span class="font-bold">Subtotal</span><span class="price">{{ \App\Support\Money::format($subtotal) }}</span></div>

                {{-- Free-delivery progress (Dar es Salaam, threshold from Store settings) --}}
                @include('shop.partials.delivery-progress', ['delivery' => $delivery])

                <a href="{{ route('cart.continue') }}" class="btn btn-red w-full" data-testid="cart-checkout">
                    @auth Proceed to checkout @else Sign in to checkout @endauth <x-lc-icon name="arrow-right" class="size-4" />
                </a>
                @guest
                    <p class="text-center text-xs text-muted">New here? <a href="{{ route('register') }}" class="font-semibold text-brand hover:underline">Create a free account</a> — your cart is kept.</p>
                @endguest
                <a href="{{ route('shop.catalogue') }}" class="btn btn-outline w-full">Continue shopping</a>
                <p class="text-xs text-muted">Prices and stock are re-checked whenever you open your cart. You pay securely with ClickPesa after confirming your delivery details.</p>
            </aside>
        </div>
    @endif
</div>
@endsection
