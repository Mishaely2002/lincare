@props(['product', 'searchTerm' => null, 'highlight' => null])
@php
    $available = $product->availableQuantity();
    $limit = $product->purchasableLimit();
    // Links from search results carry the search term, so clicks and add-to-carts are attributed to it.
    $url = route('shop.product', array_filter(['slug' => $product->slug, 'sq' => $searchTerm]));
@endphp
<article class="card group flex flex-col overflow-hidden transition hover:-translate-y-0.5 hover:shadow-[var(--shadow-float)]">
    <a href="{{ $url }}" class="relative block aspect-square bg-light">
        @if ($product->primary_image_url)
            <img src="{{ $product->primary_image_url }}" alt="{{ $product->images->first()?->alt ?: $product->name }}" loading="lazy" class="size-full object-contain p-4">
        @else
            <div class="flex size-full items-center justify-center text-brand/25"><x-lc-icon name="basket" class="size-16" /></div>
        @endif
        @if ($product->compare_at_price && $product->compare_at_price > $product->price)
            <span class="badge absolute left-3 top-3 bg-red text-white">-{{ round(100 - $product->price / $product->compare_at_price * 100) }}%</span>
        @endif
    </a>
    <div class="flex flex-1 flex-col gap-1 p-4">
        <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $product->category?->name }}</p>
        <h3 class="text-[15px] font-semibold leading-snug tracking-normal">
            {{-- $highlight is HTML-escaped by ProductSearch; only <mark> tags are added. --}}
            <a href="{{ $url }}" class="lc-hl hover:text-brand">@if ($highlight){!! $highlight !!}@else{{ $product->name }}@endif</a>
        </h3>
        @if ($product->name_sw && $product->name_sw !== $product->name)
            <p class="text-sm text-muted">{{ $product->name_sw }}</p>
        @endif
        <p class="text-sm text-muted">{{ $product->unit_label }}</p>
        <div class="lc-pc-foot mt-auto flex items-end justify-between gap-2 pt-3">
            <div>
                <p class="price text-lg">{{ $product->formatted_price }}</p>
                @if ($product->compare_at_price && $product->compare_at_price > $product->price)
                    <p class="text-sm text-muted line-through">{{ \App\Support\Money::format($product->compare_at_price) }}</p>
                @endif
            </div>
            @if ($limit > 0)
                <form method="POST" action="{{ route('cart.add') }}">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                    <input type="hidden" name="quantity" value="1">
                    @if ($searchTerm)<input type="hidden" name="sq" value="{{ $searchTerm }}">@endif
                    <button class="btn btn-primary btn-sm" aria-label="Add {{ $product->name }} to cart">
                        <x-lc-icon name="plus" class="size-4" /> Add
                    </button>
                </form>
            @else
                <span class="badge-out badge">Out of stock</span>
            @endif
        </div>
        @if ($available > 0 && $available <= ($product->inventory?->low_stock_threshold ?? 0))
            <p class="badge-warn badge mt-2 self-start">Only {{ $available }} left</p>
        @endif
    </div>
</article>
