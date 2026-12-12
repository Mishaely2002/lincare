@extends('layouts.shop')
@php use App\Support\Contact; @endphp

@section('title', 'My deliveries')

@section('content')
<div class="container-site max-w-3xl py-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-red">Rider</p>
            <h1 class="text-3xl">My deliveries</h1>
            <p class="text-sm text-muted">Hello {{ str($rider->name)->before(' ') }} — orders assigned to you.</p>
        </div>
        <a href="{{ route('rider.history') }}" class="btn btn-outline btn-sm">Delivery history</a>
    </div>

    @if ($active->isEmpty())
        <div class="card mt-8 px-6 py-14 text-center">
            <x-lc-icon name="truck" class="mx-auto size-10 text-brand/40" />
            <p class="mt-3 font-semibold text-deep">No deliveries assigned right now</p>
        </div>
    @else
        <ul class="mt-6 space-y-4">
            @foreach ($active as $order)
                <li class="card p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold text-deep">#{{ $order->order_number }} · {{ $order->items_count }} item(s)</p>
                            <p class="text-sm text-muted">{{ collect([$order->ward, $order->district])->filter()->implode(', ') ?: ($order->landmark ?: 'GPS location') }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if ($order->riderStatusLabel())<span class="lc-pill-status">{{ $order->riderStatusLabel() }}</span>@endif
                            <span class="badge {{ $order->badgeClass() }}">{{ $order->statusLabel() }}</span>
                        </div>
                    </div>
                    <p class="mt-2 text-sm text-deep">{{ $order->customer_name }} · {{ $order->customer_phone }}</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if (Contact::tel($order->customer_phone))<a href="{{ Contact::tel($order->customer_phone) }}" class="lc-call lc-call--sm"><x-lc-icon name="phone" /> Call customer</a>@endif
                        <a href="{{ route('rider.show', $order) }}" class="btn btn-primary btn-sm">Open</a>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
