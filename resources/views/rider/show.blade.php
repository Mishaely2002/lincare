@extends('layouts.shop')
@php
    use App\Models\DeliveryCommunication;
    use App\Support\Phone;
    $loc = $order->locationConfirmation;
    $tel = Phone::tel($order->customer_phone);
    $altTel = Phone::tel($loc?->alternative_contact_number);
    $active = in_array($order->status, ['confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery'], true);
    $statusTone = match ($order->rider_status) {
        'location_confirmed', 'delivered' => 'lc-pill-status--ok',
        'contact_pending', 'failed' => 'lc-pill-status--bad',
        'returned' => 'lc-pill-status--warn',
        default => '',
    };
@endphp

@section('title', 'Delivery #'.$order->order_number)

@if ($active)
    @push('head')
        @include('partials.gps-assets')
    @endpush
@endif

@section('content')
<div class="container-site max-w-3xl py-8">
    <a href="{{ route('rider.index') }}" class="text-sm text-muted hover:text-brand">&larr; My deliveries</a>
    <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-3xl">#{{ $order->order_number }}</h1>
        <div class="flex flex-wrap gap-2">
            @if ($order->riderStatusLabel())<span class="lc-pill-status {{ $statusTone }}">{{ $order->riderStatusLabel() }}</span>@endif
            <span class="badge {{ $order->badgeClass() }}">{{ $order->statusLabel() }}</span>
        </div>
    </div>

    {{-- Customer + call --}}
    <div class="mt-6 card p-5">
        <h2 class="text-lg font-semibold">Customer</h2>
        <p class="mt-2 text-xl font-semibold text-deep">{{ $order->customer_name }}</p>
        @if ($tel && $active)
            <a href="{{ $tel }}" class="lc-call lc-call--block mt-3"><x-lc-icon name="phone" /> CALL CUSTOMER · {{ $order->customer_phone }}</a>
        @else
            <p class="mt-1 text-deep">{{ $order->customer_phone }}</p>
        @endif
        @if ($loc?->alternative_contact_number)
            <p class="mt-3 text-sm text-deep">Alternative number:
                @if ($altTel && $active)<a href="{{ $altTel }}" class="font-semibold text-brand">{{ $loc->alternative_contact_number }}</a>@else{{ $loc->alternative_contact_number }}@endif
            </p>
        @endif
        <p class="mt-3 text-sm font-semibold text-[#0F7A3D]">Paid online — do not collect any money.</p>
    </div>

    {{-- Delivery location --}}
    <div class="mt-6 card p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-semibold">Delivery location</h2>
            <span @class(['lc-pill-status', 'lc-pill-status--ok' => $loc?->isConfirmed(), 'lc-pill-status--warn' => ! $loc?->isConfirmed()])>{{ $loc?->statusLabel() ?? 'Awaiting Location Confirmation' }}</span>
        </div>
        <dl class="lc-kv">
            <dt>District</dt><dd>{{ ($loc?->district ?: $order->district) ?: '—' }}</dd>
            <dt>Ward</dt><dd>{{ ($loc?->ward ?: $order->ward) ?: '—' }}</dd>
            <dt>Street / area</dt><dd>{{ ($loc?->confirmed_address ?: trim(implode(', ', array_filter([$order->house_number, $order->street])))) ?: '—' }}</dd>
            <dt>Landmark</dt><dd>{{ ($loc?->landmark ?: $order->landmark) ?: '—' }}</dd>
            <dt>Directions</dt><dd>{{ $loc?->additional_directions ?: '—' }}</dd>
            <dt>Customer instructions</dt><dd>{{ $order->delivery_instructions ?: '—' }}</dd>
            @if ($loc?->contact_notes)<dt>Customer Care notes</dt><dd>{{ $loc->contact_notes }}</dd>@endif
        </dl>

        {{-- Customer GPS pin + live position (this rider only, while the delivery is active) --}}
        @if ($active)
            <div class="mt-5 border-t border-line pt-4" data-live-map
                 data-feed="{{ route('rider.location', $order) }}" data-channel="orders.{{ $order->id }}.location">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold text-deep">Customer location on the map</h3>
                    <span class="lc-live-badge" data-live-info>Live sharing: off</span>
                </div>
                <div class="lc-map lc-map--tall mt-3" data-map aria-label="Map with the customer's delivery location"></div>
                <p class="lc-map-info" data-pin-info>Loading the customer's location…</p>
                <p class="lc-map-empty" data-map-empty hidden>No GPS location yet — follow the address and directions above and call the customer.</p>
                <div class="lc-nav" data-nav hidden>
                    <a href="#" class="btn btn-primary" data-nav-primary><x-lc-icon name="map-pin" class="size-5" /> Open navigation</a>
                    <a href="#" class="btn btn-outline" data-nav-osm target="_blank" rel="noopener noreferrer">OpenStreetMap directions</a>
                </div>
            </div>
        @endif
    </div>

    <div class="mt-6 card p-5">
        <h2 class="text-lg font-semibold">Items to deliver</h2>
        <ul class="mt-3 divide-y divide-line">
            @foreach ($order->items as $item)
                <li class="flex justify-between py-2 text-deep"><span>{{ $item->display_name }}</span><span class="font-semibold">× {{ $item->quantity }}</span></li>
            @endforeach
        </ul>
    </div>

    {{-- Contact outcome --}}
    @if ($active)
        <div class="mt-6 card p-5">
            <h2 class="text-lg font-semibold">After calling the customer</h2>
            <p class="mt-1 text-sm text-muted">Record what happened. Problems are sent to Customer Care straight away.</p>
            <form method="POST" action="{{ route('rider.contact', $order) }}" class="mt-2 space-y-4">
                @csrf
                <div class="lc-outcomes">
                    @foreach ([
                        'reached' => ['Customer reached', 'Spoke to the customer'],
                        'location_confirmed' => ['Location confirmed', 'I know exactly where to deliver'],
                        'unreachable' => ['Could not reach customer', 'No answer / phone off — Customer Care is told'],
                        'location_unclear' => ['Location is unclear', 'Customer Care is told'],
                        'address_changed' => ['Address has changed', 'Customer Care is told'],
                    ] as $value => [$label, $hint])
                        <label><input type="radio" name="outcome" value="{{ $value }}" @checked(old('outcome') === $value) required>
                            <span>{{ $label }}<small>{{ $hint }}</small></span></label>
                    @endforeach
                </div>
                @error('outcome')<p class="text-sm text-red">{{ $message }}</p>@enderror
                <x-field name="directions" label="Extra directions from the customer (optional)" type="textarea" maxlength="500" />
                <x-field name="notes" label="Notes (required for a problem)" type="textarea" maxlength="500" />
                <button class="btn btn-primary w-full py-3">Save</button>
            </form>
            @if ($communications->isNotEmpty())
                <ul class="lc-history">
                    @foreach ($communications as $c)
                        <li><strong>{{ $c->outcomeLabel() }}</strong> · {{ $c->created_at->timezone('Africa/Dar_es_Salaam')->format('d M H:i') }}@if ($c->notes)<br>{{ $c->notes }}@endif</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    {{-- Delivery steps --}}
    @if ($order->status === 'ready_for_dispatch' && $order->rider_status === 'failed')
        <div class="mt-6 card p-5">
            <h2 class="text-lg font-semibold">Delivery failed</h2>
            <p class="mt-1 text-sm text-muted">Bring the items back to the store, then confirm here. Customer Care will arrange a new delivery.</p>
            <form method="POST" action="{{ route('rider.returned', $order) }}" class="mt-3 space-y-3">
                @csrf
                <x-field name="notes" label="Note (optional)" maxlength="250" />
                <button class="btn btn-outline w-full">Items returned to store</button>
            </form>
        </div>
    @elseif ($order->status === 'ready_for_dispatch')
        <form method="POST" action="{{ route('rider.start', $order) }}" class="mt-6">@csrf
            <button class="btn btn-primary w-full py-4 text-lg">I have collected the items — start delivery</button>
        </form>
    @elseif (in_array($order->status, ['confirmed', 'processing'], true))
        <div class="mt-6 alert-info alert"><x-lc-icon name="clock" class="size-5 shrink-0" /><p>The store is still preparing this order. Call the customer now to confirm the location; you can start once it is ready for dispatch.</p></div>
    @elseif ($order->status === 'out_for_delivery')
        <div class="mt-6 card p-5">
            <h2 class="text-lg font-semibold">Confirm delivery</h2>
            <p class="mt-1 text-sm text-muted">Ask the customer for the 6-digit delivery code from their email or My Orders page.</p>
            <form method="POST" action="{{ route('rider.deliver', $order) }}" class="mt-4 space-y-4">
                @csrf
                <x-field name="otp" label="Delivery code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                <x-field name="note" label="Note (required if the customer has no code)" type="textarea" maxlength="250" />
                <button class="btn btn-primary w-full py-3">Mark as delivered</button>
            </form>
        </div>
        <details class="mt-4 card p-5">
            <summary class="cursor-pointer font-semibold text-deep">Could not deliver?</summary>
            <form method="POST" action="{{ route('rider.failed', $order) }}" class="mt-3 space-y-3">
                @csrf
                <x-field name="note" label="What happened?" required maxlength="250" />
                <button class="btn btn-outline">Report failed delivery to Customer Care</button>
            </form>
        </details>
    @endif
</div>
@endsection
