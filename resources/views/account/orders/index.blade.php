@extends('account.layout')

@section('title', 'My orders')

@section('account')
<h2 class="text-2xl tracking-tight mb-1">My orders</h2>
<p class="mt-1 text-sm text-muted">Track your purchases and order history.</p>

@if ($orders->isEmpty())
    <div class="card mt-8 flex flex-col items-center px-6 py-16 text-center">
        <span class="flex size-16 items-center justify-center rounded-full bg-brand-50 text-brand"><x-lc-icon name="basket" class="size-8" /></span>
        <p class="mt-4 font-semibold text-deep">No orders yet</p>
        <p class="mt-1 text-sm text-muted">Your order history will appear here.</p>
        <a href="{{ route('shop.catalogue') }}" class="btn btn-primary mt-6">Start shopping</a>
    </div>
@else
    <div class="mt-6">
        <div class="overflow-x-auto">
            <table class="lc-rtable min-w-full divide-y divide-line">
                <thead>
                    <tr class="bg-light">
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">Order</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">Date</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">Payment</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Total</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-white">
                    @foreach ($orders as $order)
                        <tr class="group hover:bg-brand-50/50 transition-colors">
                            <td class="px-4 py-4">
                                <div class="flex items-center gap-3">
                                    <span class="font-semibold text-deep">#{{ $order->order_number }}</span>
                                    @if ($order->items->count() > 1)
                                        <span class="text-xs text-muted">+{{ $order->items->count() - 1 }} more item(s)</span>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-muted">{{ $order->items->first()?->display_name ?? 'Items' }}</p>
                            </td>
                            <td data-label="Date" class="px-4 py-4 text-sm text-deep">{{ $order->created_at->format('d M Y') }}</td>
                            <td data-label="Status" class="px-4 py-4">
                                <span class="badge {{ $order->badgeClass() }}">{{ $order->statusLabel() }}</span>
                            </td>
                            <td data-label="Payment" class="px-4 py-4 text-sm"><span class="badge {{ $order->paymentBadgeClass() }}">{{ $order->paymentLabel() }}</span></td>
                            <td data-label="Total" class="px-4 py-4 text-right font-semibold text-deep">{{ \App\Support\Money::format($order->total) }}</td>
                            <td class="lc-rtable__action px-4 py-4 text-right">
                                <a href="{{ route('account.orders.show', $order) }}" class="text-brand font-semibold text-sm hover:underline">{{ $order->paymentWindowOpen() ? 'Pay now' : 'View' }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    </div>
@endif
@endsection
