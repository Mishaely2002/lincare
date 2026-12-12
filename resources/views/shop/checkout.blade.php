@extends('layouts.shop')
@php use App\Support\Money; @endphp

@section('title', 'Checkout — delivery details')
@section('description', 'Enter your delivery details to complete your LinCare Supermarket order.')

@push('head')
    @include('partials.gps-assets')
@endpush

@section('content')
<div class="container-site py-8">
    @include('shop.partials.checkout-steps', ['step' => 1])

    @if (! empty($issues))
        <div class="alert-warn alert mb-6" role="status">
            <x-lc-icon name="info" class="size-5 shrink-0" />
            <div>
                <p class="font-semibold">We updated your cart to match current prices and stock:</p>
                <ul class="mt-1 list-disc pl-5">@foreach ($issues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
            </div>
        </div>
    @endif

    <div class="grid gap-8 lg:grid-cols-[1fr_360px]">
        <section>
            <h1 class="text-3xl sm:text-4xl">Delivery details</h1>
            <p class="mt-1 text-muted">Share your location, then pay the full amount online with ClickPesa before we prepare your order.</p>

            <form method="POST" action="{{ route('checkout.store') }}" class="mt-6 space-y-6" novalidate>
                @csrf

                <div class="card p-5 sm:p-6">
                    <h2 class="text-xl tracking-tight mb-5">Contact</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-field name="customer_name" label="Full name" required :value="$draft['customer_name'] ?? $user->name" autocomplete="name" />
                        <x-field name="customer_phone" label="Phone number" type="tel" required :value="$draft['customer_phone'] ?? $user->phone" autocomplete="tel" hint="The rider will call this number." />
                        <x-field name="customer_email" label="Email" type="email" required :value="$draft['customer_email'] ?? $user->email" autocomplete="email" class="sm:col-span-2" hint="Order and payment updates are sent here." />
                    </div>
                </div>

                <div class="card p-5 sm:p-6">
                    <h2 class="text-xl tracking-tight mb-2">Delivery location</h2>
                    <p class="text-sm text-muted">Share where you are and our rider comes straight to you. No need to type an address.</p>

                    {{-- The customer's GPS pin is the delivery address. The browser asks permission first. --}}
                    @php
                        $gpsLat = old('gps_latitude', $draft['gps_latitude'] ?? null);
                        $gpsLng = old('gps_longitude', $draft['gps_longitude'] ?? null);
                        $gpsAcc = old('gps_accuracy', $draft['gps_accuracy'] ?? null);
                        $savedPin = $savedPin ?? null; $fromSaved = ! is_numeric($gpsLat) && ! old('_token') && $savedPin;
                        if ($fromSaved) { $gpsLat = $savedPin->latitude; $gpsLng = $savedPin->longitude; }
                        $hasPin = is_numeric($gpsLat) && is_numeric($gpsLng);
                    @endphp
                    <div @class(['mt-4 rounded-xl border bg-light/60 p-4', 'border-line' => ! $errors->has('gps_latitude'), 'border-red/30' => $errors->has('gps_latitude')])
                         data-gps-share data-mode="form" data-done="continue." @unless ($hasPin) data-auto @endunless
                         @if ($hasPin) data-existing="{{ json_encode(['lat' => (float) $gpsLat, 'lng' => (float) $gpsLng, 'accuracy' => is_numeric($gpsAcc) ? (float) $gpsAcc : null]) }}" @endif>
                        <p class="flex items-center gap-2 font-semibold text-deep"><x-lc-icon name="map-pin" class="size-5 text-red" /> Your location <span class="text-red">*</span></p>
                        <p class="mt-1 text-sm text-muted">Your phone will ask to allow location access; tap <strong>Allow</strong>. Only Customer Care and the rider delivering your order can see it.</p>
                        <div class="lc-gps-actions mt-3">
                            <button type="button" class="btn {{ $hasPin ? 'btn-outline' : 'btn-primary' }}" data-share-btn>{{ $hasPin ? 'Update my location' : 'Share my location' }}</button>
                            @if ($hasPin)<button type="button" class="text-sm font-semibold text-muted hover:text-red" data-share-clear>Remove location</button>@endif
                        </div>
                        @if ($fromSaved)<p class="mt-2 text-sm text-muted" data-share-saved-note>Pin from your saved address <strong>{{ $savedPin->label }}</strong>. If this order goes somewhere else, tap <em>Update my location</em> there.</p>@endif
                        <p class="lc-gps-status" data-share-status hidden role="status" aria-live="polite"></p>
                        <div class="mt-3" data-share-preview @unless ($hasPin) hidden @endunless>
                            <div class="lc-map" data-share-map aria-label="Map preview of your location"></div>
                            <p class="lc-gps-meta mt-1" data-share-accuracy>@if (is_numeric($gpsAcc)) Accuracy about {{ number_format((float) $gpsAcc) }} m @endif</p>
                        </div>
                        <input type="hidden" name="gps_latitude" value="{{ $gpsLat }}">
                        <input type="hidden" name="gps_longitude" value="{{ $gpsLng }}">
                        <input type="hidden" name="gps_accuracy" value="{{ $gpsAcc }}">
                        <input type="hidden" name="gps_captured_at" value="{{ old('gps_captured_at', $draft['gps_captured_at'] ?? null) }}">
                        @error('gps_latitude')<p class="field-error mt-2">{{ $message }}</p>@enderror
                    </div>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <x-field name="house_number" label="House / building (optional)" :value="$draft['house_number'] ?? null" autocomplete="address-line2" placeholder="e.g. House 12, blue gate" />
                        <x-field name="landmark" label="Nearby landmark" :value="$draft['landmark'] ?? null" hint="Required only if you can't share your location." placeholder="e.g. opposite the mosque" />
                        <x-field name="delivery_instructions" label="Delivery instructions (optional)" type="textarea" :value="$draft['delivery_instructions'] ?? null" class="sm:col-span-2" maxlength="500" placeholder="e.g. Call when you reach the gate" />
                    </div>
                </div>

                @if ($deliveryInstructions || $deliveryHours)
                    <div class="alert-info alert">
                        <x-lc-icon name="truck" class="size-5 shrink-0" />
                        <div class="text-sm">
                            @if ($deliveryHours)<p><strong>Delivery hours:</strong> {{ $deliveryHours }}</p>@endif
                            @if ($deliveryInstructions)<p class="mt-1">{{ $deliveryInstructions }}</p>@endif
                        </div>
                    </div>
                @endif

                <button class="btn btn-primary w-full py-4 text-lg">
                    Continue to review <x-lc-icon name="arrow-right" class="size-5" />
                </button>
            </form>
        </section>

        <aside class="space-y-6 lg:sticky lg:top-24 self-start">
            <div class="card p-5">
                <h2 class="text-xl tracking-tight mb-4">Your cart</h2>
                <ul class="space-y-3 text-[15px]">
                    @foreach ($items as $item)
                        <li class="flex justify-between gap-3 border-b border-line pb-2">
                            <span class="min-w-0"><span class="block truncate text-deep/80">{{ $item->product->name }}</span>
                                <span class="text-xs text-muted">{{ $item->quantity }} × {{ Money::format($item->unit_price) }}</span></span>
                            <span class="font-semibold text-deep whitespace-nowrap">{{ Money::format($item->unit_price * $item->quantity) }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4 flex justify-between font-bold"><span>Products</span><span>{{ Money::format($subtotal) }}</span></div>
                <p class="mt-2 text-sm text-muted">Delivery is calculated on the next step.
                    @if ($subtotal >= $threshold) <span class="font-semibold text-[#0F7A3D]">Your order qualifies for free delivery in Dar es Salaam.</span>
                    @else Free delivery in Dar es Salaam on orders of {{ Money::format($threshold) }} or more. @endif</p>
                <a href="{{ route('cart.show') }}" class="mt-4 inline-block text-sm font-semibold text-brand hover:underline">Edit cart</a>
            </div>
            @include('shop.partials.support-card')
        </aside>
    </div>
</div>

@endsection
