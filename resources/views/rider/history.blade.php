@extends('layouts.shop')

@section('title', 'Delivery history')

@section('content')
<div class="container-site max-w-3xl py-8">
    <a href="{{ route('rider.index') }}" class="text-sm text-muted hover:text-brand">&larr; My deliveries</a>
    <h1 class="mt-2 text-3xl">Delivery history</h1>

    @if ($orders->isEmpty())
        <p class="mt-6 text-muted">No completed deliveries yet.</p>
    @else
        <ul class="mt-6 divide-y divide-line card">
            @foreach ($orders as $order)
                <li class="flex flex-wrap items-center justify-between gap-3 p-4">
                    <div>
                        <p class="font-semibold text-deep">#{{ $order->order_number }}</p>
                        <p class="text-sm text-muted">{{ collect([$order->ward, $order->district])->filter()->implode(', ') ?: ($order->landmark ?: 'GPS location') }} · {{ ($order->delivered_at ?? $order->updated_at)->format('d M Y, H:i') }}</p>
                    </div>
                    <span class="badge {{ $order->badgeClass() }}">{{ $order->statusLabel() }}</span>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</div>
@endsection
