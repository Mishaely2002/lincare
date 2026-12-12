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
            <p class="mt-1 text-muted">We deliver within our listed areas. You pay the full amount online with ClickPesa before we prepare your order.</p>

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
                    <h2 class="text-xl tracking-tight mb-5">Delivery address</h2>

                    @if ($areas->isEmpty())
                        <div class="alert-warn alert"><x-lc-icon name="alert" class="size-5 shrink-0" /><p>Delivery is not available right now. Please contact us.</p></div>
                    @else
                        @php $selectedArea = old('delivery_area_id', $draft['delivery_area_id'] ?? null); $sel = $areas->firstWhere('id', (int) $selectedArea); @endphp
                        <div class="grid gap-4 sm:grid-cols-3" data-area-picker data-tree="{{ json_encode($areaTree) }}">
                            <div>
                                <label for="f_region" class="field-label">Region <span class="text-red">*</span></label>
                                <select id="f_region" class="field" data-region>
                                    @foreach (array_keys($areaTree) as $region)
                                        <option value="{{ $region }}" @selected(($sel?->region ?? array_key_first($areaTree)) === $region)>{{ $region }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="f_district" class="field-label">District <span class="text-red">*</span></label>
                                <select id="f_district" class="field" data-district data-selected="{{ $sel?->district }}"></select>
                            </div>
                            <div>
                                <label for="f_delivery_area_id" class="field-label">Ward / area <span class="text-red">*</span></label>
                                {{-- Works without JavaScript: grouped list of every ward. --}}
                                <select id="f_delivery_area_id" name="delivery_area_id" required data-ward data-selected="{{ $selectedArea }}"
                                    @class(['field', 'is-invalid' => $errors->has('delivery_area_id')])>
                                    <option value="">Choose…</option>
                                    @foreach ($areas->groupBy('district') as $district => $wards)
                                        <optgroup label="{{ $district }}">
                                            @foreach ($wards as $area)
                                                <option value="{{ $area->id }}" @selected((int) $selectedArea === $area->id)>{{ $area->ward }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            </div>
                            @error('delivery_area_id')<p class="field-error sm:col-span-3">{{ $message }}</p>@enderror
                        </div>
                        <p class="mt-2 text-xs text-muted">Can't find your area? We don't deliver there yet — contact us and we'll let you know when we do.</p>

                        <div class="mt-5 grid gap-4 sm:grid-cols-2">
                            <x-field name="street" label="Street / Mtaa" required :value="$draft['street'] ?? null" autocomplete="address-line1" />
                            <x-field name="house_number" label="House / building number" :value="$draft['house_number'] ?? null" autocomplete="address-line2" />
                            <x-field name="landmark" label="Nearby landmark" :value="$draft['landmark'] ?? null" class="sm:col-span-2" hint="e.g. opposite the mosque, near Total petrol station" />
                            <x-field name="delivery_instructions" label="Delivery instructions" type="textarea" :value="$draft['delivery_instructions'] ?? null" class="sm:col-span-2" maxlength="500" placeholder="e.g. Call when you reach the gate" />
                        </div>

                        {{-- Optional GPS pin: the browser is asked only when the customer presses the button. --}}
                        @php
                            $gpsLat = old('gps_latitude', $draft['gps_latitude'] ?? null);
                            $gpsLng = old('gps_longitude', $draft['gps_longitude'] ?? null);
                            $gpsAcc = old('gps_accuracy', $draft['gps_accuracy'] ?? null);
                            $savedPin = $savedPin ?? null; $fromSaved = ! is_numeric($gpsLat) && ! old('_token') && $savedPin;
                            if ($fromSaved) { $gpsLat = $savedPin->latitude; $gpsLng = $savedPin->longitude; }
                        @endphp
                        <div class="mt-5 rounded-xl border border-line bg-light/60 p-4" data-gps-share data-mode="form"
                             @if (is_numeric($gpsLat) && is_numeric($gpsLng)) data-existing="{{ json_encode(['lat' => (float) $gpsLat, 'lng' => (float) $gpsLng, 'accuracy' => is_numeric($gpsAcc) ? (float) $gpsAcc : null]) }}" @endif>
                            <p class="flex items-center gap-2 font-semibold text-deep"><x-lc-icon name="map-pin" class="size-5 text-red" /> Share your exact location <span class="text-xs font-normal text-muted">(optional)</span></p>
                            <p class="mt-1 text-sm text-muted">Helps our rider find you quickly. Your browser asks for permission first; only Customer Care and your assigned rider can see it.</p>
                            <div class="lc-gps-actions mt-3">
                                <button type="button" class="btn btn-outline" data-share-btn>{{ is_numeric($gpsLat) ? 'Update my location' : 'Share my location' }}</button>
                                @if (is_numeric($gpsLat))<button type="button" class="text-sm font-semibold text-muted hover:text-red" data-share-clear>Remove location</button>@endif
                            </div>
                            @if ($fromSaved)<p class="mt-2 text-sm text-muted" data-share-saved-note>Pin from your saved address <strong>{{ $savedPin->label }}</strong>. If this order goes somewhere else, tap <em>Update my location</em> there or remove the pin.</p>@endif
                            <p class="lc-gps-status" data-share-status hidden role="status" aria-live="polite"></p>
                            <div class="mt-3" data-share-preview @unless (is_numeric($gpsLat)) hidden @endunless>
                                <div class="lc-map" data-share-map aria-label="Map preview of your location"></div>
                                <p class="lc-gps-meta mt-1" data-share-accuracy>@if (is_numeric($gpsAcc)) Accuracy about {{ number_format((float) $gpsAcc) }} m @endif</p>
                            </div>
                            <input type="hidden" name="gps_latitude" value="{{ $gpsLat }}">
                            <input type="hidden" name="gps_longitude" value="{{ $gpsLng }}">
                            <input type="hidden" name="gps_accuracy" value="{{ $gpsAcc }}">
                            <input type="hidden" name="gps_captured_at" value="{{ old('gps_captured_at', $draft['gps_captured_at'] ?? null) }}">
                            @error('gps_latitude')<p class="field-error mt-2">{{ $message }}</p>@enderror
                        </div>
                    @endif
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

                <button class="btn btn-primary w-full py-4 text-lg" @disabled($areas->isEmpty())>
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

<script>
(() => {
    const root = document.querySelector('[data-area-picker]');
    if (!root) return;
    const tree = JSON.parse(root.dataset.tree);
    const region = root.querySelector('[data-region]');
    const district = root.querySelector('[data-district]');
    const ward = root.querySelector('[data-ward]');
    const opt = (v, t, s) => { const o = document.createElement('option'); o.value = v; o.textContent = t; if (s) o.selected = true; return o; };

    function fillDistricts(keep) {
        const ds = Object.keys(tree[region.value] || {});
        district.replaceChildren(opt('', 'Choose…'), ...ds.map(d => opt(d, d, d === keep)));
    }
    function fillWards(keep) {
        const ws = (tree[region.value] || {})[district.value] || [];
        ward.replaceChildren(opt('', district.value ? 'Choose…' : 'Choose a district first'), ...ws.map(w => opt(w.id, w.ward, String(w.id) === String(keep))));
    }
    fillDistricts(district.dataset.selected);
    fillWards(ward.dataset.selected);
    region.addEventListener('change', () => { fillDistricts(); fillWards(); });
    district.addEventListener('change', () => fillWards());
})();
</script>
@endsection
