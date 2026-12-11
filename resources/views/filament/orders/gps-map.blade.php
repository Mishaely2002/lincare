@php
    /** @var \App\Models\Order $order */
    $order = $getRecord();
@endphp
<div wire:ignore>
    <div data-live-map data-feed="{{ route('staff.orders.location', $order) }}" data-channel="orders.{{ $order->id }}.location">
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem">
            <span class="lc-live-badge" data-live-info>Live sharing: off</span>
            <span class="lc-gps-meta">Blue circle = GPS accuracy · red pin = shared location · blue dot = live position</span>
        </div>
        <div class="lc-map lc-map--tall" style="margin-top:.75rem" data-map aria-label="Customer delivery location map"></div>
        <p class="lc-map-info" data-pin-info>Loading…</p>
        <p class="lc-map-empty" data-map-empty hidden>No GPS location shared. Call the customer and record the location, or ask them to press "Share my location" on their order page.</p>
        <div class="lc-nav" data-nav hidden>
            <a href="#" class="fi-btn" data-nav-osm target="_blank" rel="noopener noreferrer" style="padding:.45rem .9rem;border:1px solid #DDE3F5;border-radius:.6rem;font-weight:600">Open in OpenStreetMap</a>
            <a href="#" data-nav-primary hidden></a>
        </div>
    </div>
</div>
