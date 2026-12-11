@php
    $user = auth()->user();
    $alerts = 0;
    $alertUrl = null;
    if ($user?->can('orders.view')) {
        $alerts += \App\Models\Order::where('status', 'awaiting_customer_care_confirmation')->count()
            + \App\Models\Order::whereNotNull('flagged_at')->whereNotIn('status', ['completed', 'cancelled'])->count();
        $alertUrl = \App\Filament\Resources\Orders\OrderResource::getUrl('index');
    }
    if ($user?->can('inventory.view')) {
        $low = \App\Models\Inventory::whereRaw('quantity_on_hand - quantity_reserved <= low_stock_threshold')
            ->whereHas('product', fn ($query) => $query->where('status', 'published'))->count();
        $alerts += $low;
        $alertUrl ??= \App\Filament\Resources\Inventories\InventoryResource::getUrl('index');
    }
    $role = $user ? (\App\Support\Access::roleLabels()[$user->getRoleNames()->first()] ?? 'Staff') : null;
@endphp
@if ($user)
    <div style="display:flex;align-items:center;gap:.5rem">
        @if ($alertUrl)
            <a href="{{ $alertUrl }}" class="lc-topbar-bell" title="Needs attention: {{ $alerts }} item(s) (orders to confirm, flagged orders and low stock)" aria-label="Needs attention: {{ $alerts }} item(s)">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" />
                @if ($alerts)<span>{{ $alerts > 99 ? '99+' : $alerts }}</span>@endif
            </a>
        @endif
        <div class="lc-topbar-user"><strong>{{ str($user->name)->limit(22) }}</strong><small>{{ $role }}</small></div>
    </div>
@endif