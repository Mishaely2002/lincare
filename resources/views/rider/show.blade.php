@extends('layouts.shop')
@php use App\Support\Contact; @endphp

@section('title', 'Delivery #'.$order->order_number)

@section('content')
<div class="container-site max-w-3xl py-8">
    <a href="{{ route('rider.index') }}" class="text-sm text-muted hover:text-brand">&larr; My deliveries</a>
    <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-3xl">#{{ $order->order_number }}</h1>
        <span class="badge {{ $order->badgeClass() }}">{{ $order->statusLabel() }}</span>
    </div>

    <div class="mt-6 card p-5">
        <h2 class="text-lg font-semibold">Customer</h2>
        <p class="mt-2 text-deep">{{ $order->customer_name }}</p>
        <a href="{{ Contact::tel($order->customer_phone) }}" class="btn btn-outline btn-sm mt-2"><x-lc-icon name="phone" class="size-4" /> Call {{ $order->customer_phone }}</a>
        <h2 class="mt-5 text-lg font-semibold">Address</h2>
        <p class="mt-1 text-deep">{!! implode('<br>', array_map('e', $order->addressLines())) !!}</p>
        @if ($order->delivery_instructions)<p class="mt-2 text-sm"><span class="text-muted">Instructions:</span> {{ $order->delivery_instructions }}</p>@endif
        <p class="mt-3 text-sm font-semibold text-[#0F7A3D]">Paid online — do not collect any money.</p>
    </div>

    <div class="mt-6 card p-5">
        <h2 class="text-lg font-semibold">Items to deliver</h2>
        <ul class="mt-3 divide-y divide-line">
            @foreach ($order->items as $item)
                <li class="flex justify-between py-2 text-deep"><span>{{ $item->display_name }}</span><span class="font-semibold">× {{ $item->quantity }}</span></li>
            @endforeach
        </ul>
    </div>

    @if ($order->status === 'ready_for_dispatch')
        <form method="POST" action="{{ route('rider.start', $order) }}" class="mt-6">@csrf
            <button class="btn btn-primary w-full py-4 text-lg">I have collected the items — start delivery</button>
        </form>
    @elseif (in_array($order->status, ['confirmed', 'processing'], true))
        <div class="mt-6 alert-info alert"><x-lc-icon name="clock" class="size-5 shrink-0" /><p>The store is still preparing this order. You can start once it is ready for dispatch.</p></div>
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
                <button class="btn btn-outline">Return order to store</button>
            </form>
        </details>
    @endif
</div>
@endsection
