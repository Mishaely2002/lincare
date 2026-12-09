@extends('layouts.shop')

@section('title', $product->name)
@section('description', $product->short_description ?: $product->name.' — '.$product->formatted_price.' at LinCare Supermarket.')

@php
    use App\Support\Contact;
    use App\Support\Money;
    $available = $product->availableQuantity();
    $limit = $product->purchasableLimit();
    $onOffer = $product->compare_at_price && $product->compare_at_price > $product->price;
    $discount = $onOffer ? (int) round(100 - $product->price / $product->compare_at_price * 100) : 0;
    $galleryImages = $product->images->map(fn ($img) => ['src' => $img->url, 'alt' => $img->alt ?: $product->name])->values();
    $branches = Contact::branches();
    $waLink = Contact::whatsapp(Contact::productMessage($product));
    $mailLink = Contact::mailto('Question about '.$product->name.' ('.$product->sku.')', Contact::productMessage($product));
    $specs = collect([
        ['tag', 'Brand', $product->brand],
        ['box', 'Category', $product->category->full_name],
        ['scale', 'Pack size', $product->pack_size],
        ['basket', 'Sold per', $product->unit?->name],
        ['info', 'Product code', $product->sku],
        ['info', 'Barcode', $product->barcode],
    ])->filter(fn ($s) => filled($s[2]));
    $attributes = collect($product->attributes ?? [])->filter(fn ($v, $k) => filled($k) && filled($v));
@endphp

@if ($galleryImages->isNotEmpty())
    @push('head')<script src="{{ asset('js/gallery.js') }}?v={{ @filemtime(public_path('js/gallery.js')) }}" defer></script>@endpush
@endif

@section('content')
<div class="border-b border-line bg-white">
    <nav class="container-site flex flex-wrap items-center gap-1.5 py-3 text-sm" aria-label="Breadcrumb">
        <a href="{{ route('shop.home') }}" class="text-muted hover:text-brand" aria-label="Supermarket home"><x-lc-icon name="basket" class="size-4" /></a>
        @if ($product->category?->parent)
            <x-lc-icon name="arrow-right" class="size-3 text-muted" />
            <a href="{{ route('shop.category', $product->category->parent->slug) }}" class="font-medium text-brand hover:underline">{{ $product->category->parent->name }}</a>
        @endif
        <x-lc-icon name="arrow-right" class="size-3 text-muted" />
        <a href="{{ route('shop.category', $product->category->slug) }}" class="font-medium text-brand hover:underline">{{ $product->category->name }}</a>
        <x-lc-icon name="arrow-right" class="size-3 text-muted" />
        <span class="truncate text-deep">{{ $product->name }}</span>
    </nav>
</div>

<div class="container-site py-6">
    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)_320px]">

        {{-- ── Gallery ─────────────────────────────────────── --}}
        <div data-zoom-gallery data-images="{{ $galleryImages->toJson() }}">
            <div class="card relative flex aspect-[4/3] items-center justify-center overflow-hidden bg-white">
                @if ($onOffer)
                    <span class="absolute left-0 top-4 z-10 rounded-r-md bg-red px-3 py-1.5 text-sm font-bold uppercase tracking-wide text-white">Offer −{{ $discount }}%</span>
                @endif
                @if ($galleryImages->isNotEmpty())
                    <div class="relative size-full cursor-zoom-in touch-pan-y" data-stage>
                        <img src="{{ $galleryImages[0]['src'] }}" alt="{{ $galleryImages[0]['alt'] }}" class="size-full select-none object-contain p-4" data-main draggable="false" fetchpriority="high">
                        <div class="pointer-events-none absolute size-40 rounded-full border-2 border-white bg-no-repeat shadow-[0_0_0_1px_rgba(8,8,90,.15),0_10px_30px_rgba(8,8,90,.25)] lg:block" data-lens></div>
                    </div>
                    <button type="button" data-open class="absolute right-3 top-3 rounded-full bg-white/95 p-2.5 text-deep shadow hover:text-brand" aria-label="View image full screen">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
                    </button>
                    @if ($galleryImages->count() > 1)
                        <button type="button" data-prev class="absolute left-3 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/95 text-deep shadow-md hover:text-brand" aria-label="Previous image"><x-lc-icon name="arrow-left" class="size-5" /></button>
                        <button type="button" data-next class="absolute right-3 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/95 text-deep shadow-md hover:text-brand" aria-label="Next image"><x-lc-icon name="arrow-right" class="size-5" /></button>
                    @endif
                    <p class="absolute bottom-3 right-3 inline-flex items-center gap-1.5 rounded-full bg-deep/75 px-3 py-1 text-sm font-semibold text-white">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 8h3l2-3h8l2 3h3v11H3z"/><circle cx="12" cy="13" r="3.5"/></svg>
                        <span data-counter>1 / {{ $galleryImages->count() }}</span>
                    </p>
                @else
                    <div class="flex flex-col items-center gap-2 text-brand/25"><x-lc-icon name="basket" class="size-24" /><span class="text-sm text-muted">No photo yet</span></div>
                @endif
            </div>
            @if ($galleryImages->count() > 1)
                <ul class="mt-3 grid grid-cols-5 gap-2 sm:grid-cols-6" aria-label="Product images">
                    @foreach ($galleryImages as $i => $image)
                        <li>
                            <button type="button" data-thumb="{{ $i }}" class="block aspect-[4/3] w-full overflow-hidden rounded-lg border-2 border-line bg-white p-0.5 hover:border-brand/50 aria-[current=true]:border-brand"
                                aria-current="{{ $i === 0 ? 'true' : 'false' }}" aria-label="Show image {{ $i + 1 }}">
                                <img src="{{ $image['src'] }}" alt="" class="size-full object-cover" loading="lazy">
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($galleryImages->isNotEmpty())
                <p class="mt-2 hidden text-xs text-muted lg:block">Hover over the photo to zoom · click for full screen</p>
            @endif
        </div>

        {{-- ── Product info ────────────────────────────────── --}}
        <div>
            <h1 class="text-2xl leading-tight sm:text-[1.9rem]">{{ $product->name }}</h1>
            @if ($product->name_sw && $product->name_sw !== $product->name)<p class="mt-1 text-muted">{{ $product->name_sw }}</p>@endif

            <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                <span class="inline-flex items-center gap-1.5"><x-lc-icon name="map-pin" class="size-4" /> Dar es Salaam · {{ collect($branches)->pluck('name')->implode(' & ') }}</span>
                <span class="hidden h-4 w-px bg-line sm:block" aria-hidden="true"></span>
                <span>{{ $product->unit_label }}</span>
            </p>

            <div class="mt-4 flex flex-wrap items-end gap-3">
                <p class="text-4xl font-extrabold tracking-tight text-brand">{{ $product->formatted_price }}</p>
                @if ($onOffer)
                    <p class="pb-1 text-lg text-muted line-through">{{ Money::format($product->compare_at_price) }}</p>
                @endif
            </div>

            <div class="mt-3 flex flex-wrap gap-2">
                @if ($available === 0)
                    <span class="badge-out badge px-3 py-1.5 text-sm">Out of stock</span>
                @elseif ($available <= ($product->inventory?->low_stock_threshold ?? 0))
                    <span class="badge-warn badge px-3 py-1.5 text-sm">Only {{ $available }} left in stock</span>
                @else
                    <span class="badge-ok badge px-3 py-1.5 text-sm"><x-lc-icon name="check-circle" class="size-4" /> In stock</span>
                @endif
                @if ($onOffer)<span class="badge bg-red-50 px-3 py-1.5 text-sm text-red"><x-lc-icon name="sparkle" class="size-4" /> Save {{ Money::format($product->compare_at_price - $product->price) }}</span>@endif
                @if ($product->is_featured)<span class="badge-brand badge px-3 py-1.5 text-sm">Featured</span>@endif
            </div>

            @if ($product->short_description)
                <p class="mt-4 leading-relaxed text-muted">{{ $product->short_description }}</p>
            @endif

            {{-- Key specifications --}}
            <ul class="mt-5 space-y-2.5 border-t border-line pt-5 text-[15px]">
                @foreach ($specs as [$icon, $label, $value])
                    <li class="flex items-start gap-3"><x-lc-icon :name="$icon" class="mt-0.5 size-5 shrink-0 text-deep" /><span><span class="text-muted">{{ $label }}:</span> <span class="font-medium text-deep">{{ $value }}</span></span></li>
                @endforeach
                @foreach ($attributes->take(6) as $label => $value)
                    <li class="flex items-start gap-3"><x-lc-icon name="check-circle" class="mt-0.5 size-5 shrink-0 text-deep" /><span><span class="text-muted">{{ $label }}:</span> <span class="font-medium text-deep">{{ $value }}</span></span></li>
                @endforeach
            </ul>

            {{-- Quantity + actions --}}
            @if ($limit > 0)
                <form method="POST" action="{{ route('cart.add') }}" class="mt-6 space-y-3">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                    @if ($searchTerm)<input type="hidden" name="sq" value="{{ $searchTerm }}">@endif
                    <div class="flex flex-wrap items-end gap-3">
                        <div>
                            <label for="qty" class="field-label">Quantity</label>
                            <div class="flex items-center rounded-lg border border-line bg-white" data-stepper>
                                <button type="button" class="px-3 py-3 text-deep hover:text-brand" data-step="-1" aria-label="Decrease quantity"><x-lc-icon name="minus" class="size-4" /></button>
                                <input id="qty" type="number" name="quantity" value="1" min="1" max="{{ $limit }}" inputmode="numeric" class="w-14 border-0 text-center font-semibold focus:ring-0">
                                <button type="button" class="px-3 py-3 text-deep hover:text-brand" data-step="1" aria-label="Increase quantity"><x-lc-icon name="plus" class="size-4" /></button>
                            </div>
                        </div>
                        <p class="pb-3 text-sm text-muted">{{ $product->max_per_order ? 'Max '.$product->max_per_order.' per cart' : $available.' available' }}</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <button class="btn btn-primary py-3.5 text-base"><x-lc-icon name="cart" /> Add to cart</button>
                        <button name="buy_now" value="1" class="btn btn-red py-3.5 text-base"><x-lc-icon name="arrow-right" /> Buy now</button>
                    </div>
                </form>
            @else
                <div class="alert-warn alert mt-6"><x-lc-icon name="info" class="size-5 shrink-0" /><p>This product is currently out of stock. Contact us and we’ll tell you when it’s back.@if ($alternatives->isNotEmpty()) <a href="#alternatives" class="font-semibold underline">See in-stock alternatives</a>.@endif</p></div>
            @endif

            {{-- Product inquiry / contact seller --}}
            <div class="mt-6 card p-5 sm:p-6">
                <h3 class="text-base font-semibold mb-3">Have a question about this product?</h3>
                <p class="text-sm text-muted mb-4">Send us a message and we’ll get back to you with details about availability, pricing, or specifications.</p>
                <form method="POST" action="{{ route('product.inquiry', $product) }}" class="space-y-3" novalidate>
                    @csrf
                    <x-field name="name" label="Your name" required :value="auth()->user()?->name ?? null" autocomplete="name" />
                    <x-field name="phone" label="Phone number" type="tel" required :value="auth()->user()?->phone ?? null" autocomplete="tel" placeholder="07XX XXX XXX" />
                    <x-field name="email" label="Email (optional)" type="email" :value="auth()->user()?->email ?? null" autocomplete="email" />
                    <x-field name="message" label="Your message" type="textarea" required rows="3" placeholder="e.g. Is this available? What is the delivery time to Tegeta?" />
                    <button class="btn btn-primary w-full sm:w-auto">Send message <x-lc-icon name="arrow-up-right" class="size-4" /></button>
                </form>
                <div class="mt-4 flex gap-3">
                    @if ($waLink)
                        <a href="{{ $waLink }}" target="_blank" rel="noopener" class="btn flex-1 bg-[#1FA855] py-3 text-base text-white hover:bg-[#178a45]">
                            <svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2c0 1.3.9 2.6 1.1 2.8.1.2 1.8 2.8 4.4 3.9 1.7.7 2.3.8 3.1.7.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.2-.3-.2-.5-.3z"/></svg>
                            Chat on WhatsApp
                        </a>
                    @endif
                    @if ($mailLink)
                        <a href="{{ $mailLink }}" class="btn flex-1 btn-outline py-3 text-base">
                            <x-lc-icon name="mail" /> Email us
                        </a>
                    @endif
                </div>
            </div>

            @auth
                <form method="POST" action="{{ route('account.wishlist.toggle', $product) }}" class="mt-4">
                    @csrf
                    <button class="link-arrow text-sm">
                        <x-lc-icon name="heart" class="size-4 {{ $inWishlist ? 'fill-red text-red' : '' }}" />
                        {{ $inWishlist ? 'Saved to wishlist' : 'Save to wishlist' }}
                    </button>
                </form>
            @endauth
        </div>

        {{-- ── Store / contact sidebar ─────────────────────── --}}
        <aside class="space-y-4 md:col-span-2 xl:col-span-1" aria-label="Store and contact">
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <span class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-full border border-line bg-white"><x-logo class="h-14 w-14" /></span>
                    <div>
                        <p class="flex items-center gap-1.5 text-lg font-bold text-brand">{{ config('brand.shop_name') }}
                            <svg class="size-5 text-brand" viewBox="0 0 24 24" fill="currentColor" aria-label="Official store"><path d="M12 2l2.4 2.1 3.2-.4.9 3.1 2.8 1.6-1.2 3 1.2 3-2.8 1.6-.9 3.1-3.2-.4L12 22l-2.4-2.1-3.2.4-.9-3.1L2.7 15.6l1.2-3-1.2-3 2.8-1.6.9-3.1 3.2.4z"/><path d="M8.5 12.5l2.3 2.3 4.7-5" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </p>
                        <p class="text-sm text-muted">Official store · {{ config('brand.company') }}</p>
                    </div>
                </div>

                <div class="mt-5 space-y-3">
                    @if (Contact::phone())
                        <button type="button" data-reveal-contact class="btn btn-primary w-full py-3 text-base">
                            <x-lc-icon name="phone" /> <span data-reveal-label>Show contact</span>
                        </button>
                        <a href="{{ Contact::tel(Contact::phone()) }}" data-revealed-contact hidden class="btn btn-primary w-full py-3 text-base">
                            <x-lc-icon name="phone" /> Call {{ Contact::display(Contact::phone()) }}
                        </a>
                        <noscript><a href="{{ Contact::tel(Contact::phone()) }}" class="btn btn-primary w-full py-3 text-base">Call {{ Contact::display(Contact::phone()) }}</a></noscript>
                    @endif
                    @if ($waLink)
                        <a href="{{ $waLink }}" target="_blank" rel="noopener" class="btn w-full bg-[#1FA855] py-3 text-base text-white hover:bg-[#178a45]">
                            <svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2c0 1.3.9 2.6 1.1 2.8.1.2 1.8 2.8 4.4 3.9 1.7.7 2.3.8 3.1.7.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.2-.3-.2-.5-.3z"/></svg>
                            Chat on WhatsApp
                        </a>
                    @endif
                    @if ($mailLink)
                        <a href="{{ $mailLink }}" class="btn btn-outline w-full py-3 text-base"><x-lc-icon name="mail" /> Email us</a>
                    @endif
                </div>

                <ul class="mt-5 space-y-3 border-t border-line pt-4 text-sm">
                    @foreach ($branches as $branch)
                        <li class="flex items-start justify-between gap-3">
                            <span><span class="block font-semibold text-deep">{{ $branch['name'] }}</span><span class="text-muted">{{ $branch['address'] }}</span></span>
                            <a href="{{ Contact::tel($branch['phone']) }}" class="shrink-0 font-semibold text-brand hover:underline">{{ Contact::display($branch['phone']) }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="card p-5">
                <p class="flex items-center gap-2 font-bold text-deep"><x-lc-icon name="check-circle" class="size-5 text-ok" /> Shopping with LinCare</p>
                <ul class="mt-3 space-y-2.5 text-sm text-ink">
                    <li class="flex gap-2"><x-lc-icon name="basket" class="mt-0.5 size-4 shrink-0 text-brand" /> Browse clear categories and current prices</li>
                    <li class="flex gap-2"><x-lc-icon name="info" class="mt-0.5 size-4 shrink-0 text-brand" /> Check your items when you receive them</li>
                </ul>
            </div>
        </aside>
    </div>

    {{-- ── Description & specifications ───────────────────── --}}
    @if ($product->description || $attributes->isNotEmpty())
        <div class="mt-10 grid gap-6 border-t border-line pt-8 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <section>
                <h2 class="text-2xl">Description</h2>
                <div class="mt-3 space-y-3 leading-relaxed text-ink">{!! nl2br(e($product->description ?: $product->short_description)) !!}</div>
            </section>
            @if ($attributes->isNotEmpty() || $specs->isNotEmpty())
                <section>
                    <h2 class="text-2xl">Specifications</h2>
                    <dl class="card mt-3 divide-y divide-line text-sm">
                        @foreach ($specs as [, $label, $value])
                            <div class="grid grid-cols-2 gap-3 px-4 py-2.5"><dt class="text-muted">{{ $label }}</dt><dd class="font-medium text-deep">{{ $value }}</dd></div>
                        @endforeach
                        @foreach ($attributes as $label => $value)
                            <div class="grid grid-cols-2 gap-3 px-4 py-2.5"><dt class="text-muted">{{ $label }}</dt><dd class="font-medium text-deep">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endif
        </div>
    @endif

    @if ($alternatives->isNotEmpty())
        <section id="alternatives" class="mt-12 scroll-mt-40">
            <h2 class="text-2xl">In-stock alternatives</h2>
            <p class="mt-1 text-sm text-muted">Similar products you can order today.</p>
            <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-4">
                @foreach ($alternatives as $item)<x-product-card :product="$item" />@endforeach
            </div>
        </section>
    @endif

    @if ($related->isNotEmpty())
        <section class="mt-12">
            <div class="flex items-end justify-between gap-3">
                <h2 class="text-2xl">Similar products</h2>
                <a href="{{ route('shop.category', $product->category->slug) }}" class="link-arrow text-sm">More in {{ $product->category->name }} <x-lc-icon name="arrow-right" class="size-4" /></a>
            </div>
            <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-4">
                @foreach ($related as $item)<x-product-card :product="$item" />@endforeach
            </div>
        </section>
    @endif
</div>

{{-- Sticky buy bar on phones --}}
@if ($limit > 0)
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white/95 p-3 backdrop-blur md:hidden">
        <form method="POST" action="{{ route('cart.add') }}" class="flex items-center gap-2">
            @csrf
            <input type="hidden" name="product_id" value="{{ $product->id }}">
            <input type="hidden" name="quantity" value="1">
            @if ($searchTerm)<input type="hidden" name="sq" value="{{ $searchTerm }}">@endif
            <p class="mr-auto font-extrabold text-brand">{{ $product->formatted_price }}</p>
            <button class="btn btn-outline btn-sm py-2.5" aria-label="Add to cart"><x-lc-icon name="cart" class="size-5" /></button>
            <button name="buy_now" value="1" class="btn btn-red btn-sm py-2.5">Buy now</button>
        </form>
    </div>
    <div class="h-16 md:hidden" aria-hidden="true"></div>
@endif

<script>
    // "Show contact": reveal the store phone number (works without JS via the hidden link's fallback).
    document.querySelector('[data-reveal-contact]')?.addEventListener('click', (e) => {
        e.currentTarget.hidden = true;
        document.querySelector('[data-revealed-contact]').hidden = false;
    });
</script>
@endsection
