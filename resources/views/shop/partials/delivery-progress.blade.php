{{-- Free-delivery progress bar. $delivery = DeliveryPricing::progress($subtotal) --}}
<div class="rounded-xl {{ $delivery['qualifies'] ? 'bg-[#E9F7EF]' : 'bg-brand-50' }} p-3.5" data-delivery-progress>
    <p class="flex items-start gap-2 text-sm font-semibold {{ $delivery['qualifies'] ? 'text-[#0F7A3D]' : 'text-deep' }}">
        <x-lc-icon name="truck" class="mt-0.5 size-4 shrink-0" />
        @if ($delivery['qualifies'])
            <span>You qualify for FREE delivery in {{ $delivery['region'] }}!</span>
        @else
            <span>Add <strong>{{ \App\Support\Money::format($delivery['remaining']) }}</strong> more for FREE delivery in {{ $delivery['region'] }}.</span>
        @endif
    </p>
    <div class="mt-2 h-2 overflow-hidden rounded-full bg-white" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $delivery['percent'] }}" aria-label="Progress to free delivery">
        <div class="h-full rounded-full {{ $delivery['qualifies'] ? 'bg-[#0F7A3D]' : 'bg-brand' }}" style="width: {{ $delivery['percent'] }}%"></div>
    </div>
    <p class="mt-1.5 text-xs text-muted">
        Free delivery: {{ $delivery['region'] }}, orders of {{ \App\Support\Money::format($delivery['threshold']) }} or more. Other orders pay the area's delivery fee.
    </p>
</div>
