@extends('layouts.shop')
@php use App\Support\Money; use App\Support\Contact; @endphp

@section('title', 'LinCare Supermarket — Fresh Products, Better Life')

@push('head')
    <link rel="preload" as="image" href="{{ asset('images/hero-canned-basket-1920.webp') }}" imagesrcset="{{ asset('images/hero-canned-basket-1100.webp') }} 1100w, {{ asset('images/hero-canned-basket-1920.webp') }} 1920w" imagesizes="100vw">
@endpush

@section('content')
{{-- ── Hero carousel: brand slide + admin promotions ─────────────── --}}
<section class="container-site pt-5" aria-roledescription="carousel" aria-label="Featured" data-carousel>
    <div class="relative overflow-hidden rounded-3xl bg-light shadow-[var(--shadow-card)]">
        <div class="flex transition-transform duration-500 ease-out" data-track>
            {{-- Slide 1: brand hero --}}
            <div class="relative min-h-[300px] w-full shrink-0 sm:min-h-[380px] lg:min-h-[420px]" role="group" aria-roledescription="slide" aria-label="1 of {{ 1 + $promotions->count() }}">
                <picture>
                    <source type="image/webp" srcset="{{ asset('images/hero-canned-basket-1100.webp') }} 1100w, {{ asset('images/hero-canned-basket-1920.webp') }} 1920w" sizes="100vw">
                    <img src="{{ asset('images/hero-canned-basket-1920.jpg') }}" alt="A red shopping basket full of canned goods in a LinCare supermarket aisle"
                        class="absolute inset-0 size-full object-cover object-[70%_center]" width="1920" height="656" fetchpriority="high">
                </picture>
                <span class="absolute inset-0 bg-gradient-to-r from-white via-white/85 to-white/0 sm:via-white/70 sm:to-transparent" aria-hidden="true"></span>
                <div class="relative flex h-full min-h-[inherit] max-w-xl flex-col justify-center px-6 py-10 sm:px-12">
                    <p class="text-sm font-bold text-deep sm:text-base">Lin Care Supermarket</p>
                    <h1 class="mt-2 text-4xl leading-[1.05] sm:text-6xl">
                        <span class="block text-[#0A1AA8]">Fresh Products</span>
                        <span class="block text-red">Better Life!</span>
                    </h1>
                    <p class="mt-3 text-lg font-bold text-deep sm:text-2xl">Shop Smart <span class="text-red">•</span> Save More</p>
                    <a href="{{ route('shop.catalogue') }}" class="btn btn-red mt-6 self-start rounded-full px-7 shadow-lg shadow-red/30">Shop Now <x-lc-icon name="arrow-right" class="size-4" /></a>
                </div>
                @if ($maxDiscount >= 5)
                    <a href="{{ route('shop.offers') }}" class="lc-hero-badge absolute bottom-5 right-5 flex size-28 flex-col items-center justify-center rounded-full bg-red text-center leading-none text-white shadow-xl ring-4 ring-white sm:bottom-8 sm:right-10 sm:size-36" aria-label="Offers up to {{ $maxDiscount }}% off">
                        <span class="text-xs font-bold sm:text-sm">Up to</span>
                        <span class="text-3xl font-extrabold sm:text-5xl">{{ $maxDiscount }}%</span>
                        <span class="text-sm font-extrabold sm:text-lg">OFF</span>
                    </a>
                @endif
            </div>

            {{-- Admin-managed promotions --}}
            @foreach ($promotions as $i => $promo)
                <a href="{{ $promo->link_url ?: route('shop.catalogue') }}" class="relative flex min-h-[300px] w-full shrink-0 items-center overflow-hidden bg-gradient-to-br from-brand to-deep text-white sm:min-h-[380px] lg:min-h-[420px]"
                   role="group" aria-roledescription="slide" aria-label="{{ $i + 2 }} of {{ 1 + $promotions->count() }}">
                    @if ($promo->image_url)
                        <img src="{{ $promo->image_url }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover">
                        <span class="absolute inset-0 bg-gradient-to-r from-deep/85 via-deep/50 to-transparent" aria-hidden="true"></span>
                    @endif
                    <div class="relative max-w-xl px-6 sm:px-12">
                        <h2 class="text-3xl text-white sm:text-5xl">{{ $promo->title }}</h2>
                        @if ($promo->subtitle)<p class="mt-3 text-lg text-white/85">{{ $promo->subtitle }}</p>@endif
                        <span class="btn btn-red mt-6 rounded-full px-7">{{ $promo->link_label ?: 'Shop now' }} <x-lc-icon name="arrow-right" class="size-4" /></span>
                    </div>
                </a>
            @endforeach
        </div>

        @if ($promotions->isNotEmpty())
            <button type="button" class="absolute left-3 top-1/2 flex size-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-deep shadow hover:bg-white" data-prev aria-label="Previous slide"><x-lc-icon name="chevron-left" /></button>
            <button type="button" class="absolute right-3 top-1/2 flex size-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-deep shadow hover:bg-white" data-next aria-label="Next slide"><x-lc-icon name="chevron-right" /></button>
        @endif
    </div>
    @if ($promotions->isNotEmpty())
        <div class="mt-3 flex justify-center gap-2" data-dots>
            @for ($i = 0; $i <= $promotions->count(); $i++)
                <button type="button" class="h-2.5 rounded-full bg-brand/25 transition-all" data-dot="{{ $i }}" aria-label="Go to slide {{ $i + 1 }}"></button>
            @endfor
        </div>
    @endif
</section>

{{-- ── Shop by categories ─────────────────────────────────────────── --}}
<section class="container-site pt-10">
    <div class="flex items-center justify-between gap-4">
        <h2 class="flex items-center gap-2 text-2xl"><x-lc-icon name="cart" class="size-7 text-[#0A1AA8]" /> Shop by Categories</h2>
        <div class="flex items-center gap-2">
            <button type="button" data-cat-scroll="-1" aria-label="Scroll categories left" class="hidden size-9 items-center justify-center rounded-full border border-line bg-white text-deep shadow-sm transition hover:border-brand hover:text-brand sm:flex"><x-lc-icon name="chevron-left" class="size-4" /></button>
            <button type="button" data-cat-scroll="1" aria-label="Scroll categories right" class="hidden size-9 items-center justify-center rounded-full border border-line bg-white text-deep shadow-sm transition hover:border-brand hover:text-brand sm:flex"><x-lc-icon name="chevron-right" class="size-4" /></button>
            <a href="{{ route('shop.catalogue') }}" class="ml-1 inline-flex items-center gap-1.5 text-sm font-bold text-[#0A1AA8] hover:underline">View All <x-lc-icon name="arrow-right" class="size-4" /></a>
        </div>
    </div>
    @php
        $catRow = collect([
            ['label' => 'All Products', 'url' => route('shop.catalogue'), 'code' => 'ALL', 'img' => null],
            ['label' => 'Offers', 'url' => route('shop.offers'), 'code' => 'OFFERS', 'img' => null],
        ])->concat($categories->map(fn ($cat) => ['label' => $cat->name, 'url' => route('shop.category', $cat->slug), 'code' => $cat->code, 'img' => $cat->image_url]));
    @endphp
    <div class="relative mt-5 rounded-2xl border border-line bg-white px-2 py-4 shadow-sm">
        <ul id="cat-row" class="flex snap-x snap-mandatory gap-1 overflow-x-auto scroll-smooth [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach ($catRow as $item)
                <li class="shrink-0 snap-start">
                    <a href="{{ $item['url'] }}" class="group flex w-[6.5rem] flex-col items-center gap-2 rounded-xl px-1 py-2 text-center transition hover:bg-brand-50">
                        <span class="flex size-14 items-center justify-center rounded-full bg-[#F3F5FC] transition group-hover:scale-105 group-hover:bg-white group-hover:shadow-md">
                            @if ($item['img'])
                                <img src="{{ $item['img'] }}" alt="" loading="lazy" class="size-10 rounded-full object-cover">
                            @else
                                <x-category-icon :code="$item['code']" class="size-8" />
                            @endif
                        </span>
                        <span class="text-xs font-bold leading-tight text-deep group-hover:text-brand">{{ $item['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{-- fade hints at the scroll edges --}}
        <span class="pointer-events-none absolute inset-y-0 right-0 w-8 rounded-r-2xl bg-gradient-to-l from-white"></span>
    </div>
    <script>
        document.querySelectorAll('[data-cat-scroll]').forEach(function (b) {
            b.addEventListener('click', function () {
                var row = document.getElementById('cat-row');
                row.scrollBy({ left: Number(b.dataset.catScroll) * row.clientWidth * 0.8, behavior: 'smooth' });
            });
        });
    </script>
</section>

{{-- ── Special offers + cart summary ─────────────────────────────── --}}
@php $offerList = $offers->isNotEmpty() ? $offers : $featured->merge($newest)->unique('id')->take(4); @endphp
<section class="container-site pt-10">
    <div class="grid gap-5 lg:grid-cols-[1fr_380px]">
        <div class="rounded-3xl bg-brand-50/60 p-4 sm:p-5">
            <div class="flex items-center justify-between gap-4">
                <h2 class="flex items-center gap-2 text-2xl"><x-lc-icon name="flame" class="size-7 text-red" /> {{ $offers->isNotEmpty() ? 'Special Offers' : 'Popular Picks' }}</h2>
                <a href="{{ $offers->isNotEmpty() ? route('shop.offers') : route('shop.catalogue') }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-[#0A1AA8] hover:underline">View All <x-lc-icon name="arrow-right" class="size-4" /></a>
            </div>
            @if ($offerList->isEmpty())
                <p class="mt-6 rounded-2xl bg-white p-8 text-center text-muted">Our shelves are being stocked — offers will appear here soon.</p>
            @else
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                    @foreach ($offerList as $product)
                        @php $off = $product->compare_at_price > $product->price ? (int) round(100 - $product->price / $product->compare_at_price * 100) : 0; @endphp
                        <article class="card relative flex flex-col p-3 text-center">
                            @if ($off)<span class="absolute right-2 top-2 z-10 rounded-full bg-red px-2 py-0.5 text-xs font-bold text-white">-{{ $off }}%</span>@endif
                            <a href="{{ route('shop.product', $product->slug) }}" class="block aspect-square overflow-hidden rounded-xl bg-white">
                                @if ($product->primary_image_url)
                                    <img src="{{ $product->primary_image_url }}" alt="{{ $product->name }}" loading="lazy" class="size-full object-contain p-2 transition hover:scale-105">
                                @else
                                    <span class="flex size-full items-center justify-center"><x-category-icon :code="$product->category?->code" class="size-16 opacity-80" /></span>
                                @endif
                            </a>
                            <h3 class="mt-2 line-clamp-2 min-h-10 text-sm font-bold leading-tight tracking-normal">
                                <a href="{{ route('shop.product', $product->slug) }}" class="hover:text-brand">{{ $product->name }}</a>
                            </h3>
                            <p class="price mt-1">{{ $product->formatted_price }}</p>
                            <p class="min-h-5 text-xs text-muted line-through">@if ($off){{ Money::format($product->compare_at_price) }}@endif</p>
                            @if ($product->purchasableLimit() > 0)
                                <form method="POST" action="{{ route('cart.add') }}" class="mt-2">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                                    <input type="hidden" name="quantity" value="1">
                                    <button class="btn w-full bg-[#0A1AA8] py-2 text-sm text-white hover:bg-deep">Add to Cart</button>
                                </form>
                            @else
                                <span class="badge badge-out mt-2 justify-center py-2">Out of stock</span>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Cart summary --}}
        <aside class="card self-start p-5" aria-label="Your cart summary">
            <div class="flex items-center justify-between">
                <h2 class="flex items-center gap-2 text-lg"><x-lc-icon name="cart" class="size-6 text-deep" /> Your Cart Summary</h2>
                <span class="text-sm font-bold text-[#0A1AA8]">{{ $cartItems->sum('quantity') }} {{ Str::plural('item', $cartItems->sum('quantity')) }}</span>
            </div>
            @if ($cartItems->isEmpty())
                <div class="mt-6 flex flex-col items-center py-6 text-center">
                    <span class="flex size-14 items-center justify-center rounded-full bg-brand-50 text-brand"><x-lc-icon name="cart" class="size-7" /></span>
                    <p class="mt-3 font-semibold text-deep">Your cart is empty</p>
                    <p class="mt-1 text-sm text-muted">Add products to see them here.</p>
                </div>
            @else
                <ul class="mt-4 divide-y divide-line">
                    @foreach ($cartItems->take(4) as $item)
                        <li class="flex items-center gap-3 py-2.5 text-sm">
                            <span class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-light">
                                @if ($item->product->primary_image_url)<img src="{{ $item->product->primary_image_url }}" alt="" class="size-full object-contain">@else<x-lc-icon name="basket" class="size-5 text-brand/40" />@endif
                            </span>
                            <span class="min-w-0 flex-1 truncate font-semibold text-deep">{{ $item->product->name }}</span>
                            <span class="whitespace-nowrap text-deep">{{ Money::format($item->unit_price) }}</span>
                            <span class="text-muted">×{{ $item->quantity }}</span>
                            <form method="POST" action="{{ route('cart.remove', $item) }}">@csrf @method('DELETE')
                                <button class="text-red hover:text-red-600" aria-label="Remove {{ $item->product->name }}"><x-lc-icon name="trash" class="size-4" /></button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                @if ($cartItems->count() > 4)<a href="{{ route('cart.show') }}" class="text-xs font-semibold text-brand">+ {{ $cartItems->count() - 4 }} more in cart</a>@endif
                <dl class="mt-3 space-y-1.5 border-t border-line pt-3 text-sm">
                    <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="font-semibold text-deep">{{ Money::format($cartSubtotal) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">Delivery Fee</dt>
                        <dd class="font-semibold {{ $cartSubtotal >= $freeThreshold ? 'text-ok' : 'text-deep' }}">{{ $cartSubtotal >= $freeThreshold ? 'FREE (Dar es Salaam)' : 'From '.Money::format($defaultFee) }}</dd></div>
                    <div class="flex justify-between border-t border-line pt-2 text-lg font-extrabold text-deep"><dt>Total</dt><dd>{{ Money::format($cartSubtotal + ($cartSubtotal >= $freeThreshold ? 0 : $defaultFee)) }}</dd></div>
                </dl>
                @if ($cartSubtotal < $freeThreshold)
                    <p class="mt-2 text-xs text-muted">Add {{ Money::format($freeThreshold - $cartSubtotal) }} more for FREE delivery in Dar es Salaam (orders of {{ Money::format($freeThreshold) }} or more). Exact fee depends on your area.</p>
                @endif
                <a href="{{ route('cart.continue') }}" class="btn btn-red mt-4 w-full">Proceed to Checkout <x-lc-icon name="arrow-right" class="size-4" /></a>
            @endif
        </aside>
    </div>
</section>

{{-- ── Featured / recently added (kept from the previous home page) ── --}}
@if ($featured->isNotEmpty())
<section class="container-site pt-12">
    <div class="flex items-center justify-between gap-4">
        <h2 class="text-2xl">Featured products</h2>
        <a href="{{ route('shop.catalogue') }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-[#0A1AA8] hover:underline">View All <x-lc-icon name="arrow-right" class="size-4" /></a>
    </div>
    <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 lg:grid-cols-4">
        @foreach ($featured as $product)<x-product-card :product="$product" />@endforeach
    </div>
</section>
@endif

@if ($newest->isNotEmpty())
<section class="container-site pt-12">
    <div class="flex items-center justify-between gap-4">
        <h2 class="text-2xl">Recently added</h2>
        <a href="{{ route('shop.catalogue', ['sort' => 'newest']) }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-[#0A1AA8] hover:underline">See more <x-lc-icon name="arrow-right" class="size-4" /></a>
    </div>
    <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 lg:grid-cols-4">
        @foreach ($newest as $product)<x-product-card :product="$product" />@endforeach
    </div>
</section>
@endif

{{-- ── Service strip ─────────────────────────────────────────────── --}}
<section class="container-site py-10">
    <div class="grid gap-4 rounded-3xl bg-brand-50/70 px-5 py-5 sm:grid-cols-3 sm:px-8">
        <div class="flex items-center gap-3">
            <x-lc-icon name="truck" class="size-9 shrink-0 text-deep" />
            <div><p class="font-bold text-deep">Fast Delivery</p><p class="text-sm text-muted">Dar es Salaam</p></div>
        </div>
        <div class="flex items-center gap-3">
            <x-lc-icon name="shield" class="size-9 shrink-0 text-deep" />
            <div><p class="font-bold text-deep">Secure Payments</p><p class="text-sm text-muted">Pay online with ClickPesa</p></div>
        </div>
        <div class="flex items-center gap-3">
            <x-lc-icon name="headset" class="size-9 shrink-0 text-deep" />
            <div><p class="font-bold text-deep">Customer Support</p>
                <p class="text-sm text-muted">@if (Contact::phone())<a href="{{ Contact::tel(Contact::phone()) }}" class="hover:text-brand">Call {{ Contact::display(Contact::phone()) }}</a>@else We're here to help @endif</p></div>
        </div>
    </div>
</section>

@if ($promotions->isNotEmpty())
<script>
(() => {
    const root = document.querySelector('[data-carousel]');
    const track = root.querySelector('[data-track]');
    const dots = [...root.querySelectorAll('[data-dot]')];
    const n = track.children.length;
    let i = 0, timer;
    const go = k => {
        i = (k + n) % n;
        track.style.transform = `translateX(-${i * 100}%)`;
        dots.forEach((d, j) => { d.classList.toggle('w-7', j === i); d.classList.toggle('bg-brand', j === i); d.classList.toggle('w-2.5', j !== i); d.setAttribute('aria-current', j === i); });
    };
    const auto = () => { clearInterval(timer); if (!matchMedia('(prefers-reduced-motion: reduce)').matches) timer = setInterval(() => go(i + 1), 6000); };
    root.querySelector('[data-prev]').onclick = () => { go(i - 1); auto(); };
    root.querySelector('[data-next]').onclick = () => { go(i + 1); auto(); };
    dots.forEach((d, j) => d.onclick = () => { go(j); auto(); });
    root.addEventListener('mouseenter', () => clearInterval(timer));
    root.addEventListener('mouseleave', auto);
    go(0); auto();
})();
</script>
@endif
@endsection
