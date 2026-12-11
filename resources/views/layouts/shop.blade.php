@extends('layouts.base', ['siteName' => 'LinCare Supermarket'])

@section('body')
@php
    $navItem = 'inline-flex items-center gap-2 whitespace-nowrap rounded-lg px-3.5 py-2 text-[15px] font-semibold text-white/90 transition hover:bg-white/10 hover:text-white';
    $navActive = 'bg-white/15 text-white ring-1 ring-white/20';
    $authUser = auth()->user();
    $unreadNotifications = $authUser ? $authUser->unreadNotifications()->count() : 0;
@endphp
@push('head')
    <link rel="stylesheet" href="{{ asset('css/lincare-notifications.css') }}?v={{ @filemtime(public_path('css/lincare-notifications.css')) }}">
@endpush
<header class="sticky top-0 z-40 bg-white shadow-[0_6px_20px_-14px_rgb(8_8_90/0.45)]">
    {{-- Logo · search · icons --}}
    <div class="container-site lc-shop-top flex items-center gap-3 py-3 sm:gap-6">
        <a href="{{ route('shop.home') }}" class="shrink-0" aria-label="LinCare Supermarket home">
            <img src="{{ asset('images/logo-wide.png') }}" alt="LinCare Supermarket" width="191" height="55" class="h-10 w-auto mix-blend-multiply sm:h-12">
        </a>

        <form action="{{ route('shop.catalogue') }}" method="GET" role="search" class="relative order-last min-w-0 basis-full sm:order-none sm:basis-auto sm:flex-1" data-autocomplete="{{ route('shop.suggest') }}">
            <label for="shop-search" class="sr-only">Search products</label>
            <x-lc-icon name="search" class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-brand" />
            <input id="shop-search" type="search" name="q" value="{{ request('q') }}" autocomplete="off"
                placeholder="Search products e.g. mchele, cooking oil, sukari…" maxlength="100"
                class="field rounded-full border-line bg-light py-2.5 pl-11 pr-24 focus:bg-white"
                role="combobox" aria-expanded="false" aria-controls="search-suggestions" aria-autocomplete="list">
            <button class="btn btn-primary btn-sm absolute right-1 top-1/2 -translate-y-1/2 rounded-full">Search</button>
            <ul id="search-suggestions" role="listbox" hidden class="card absolute inset-x-0 top-full z-50 mt-2 max-h-96 overflow-auto p-1.5"></ul>
        </form>

        <nav class="ml-auto flex shrink-0 items-center gap-1 sm:ml-0 sm:gap-2" aria-label="Account">
            @auth
                <a href="{{ route('account.wishlist') }}" class="hidden size-11 items-center justify-center rounded-full text-deep hover:bg-brand-50 hover:text-brand sm:flex" aria-label="Wishlist"><x-lc-icon name="heart" class="size-6" /></a>
            @endauth
            @auth
                <a href="{{ route('notifications.index') }}" class="relative flex size-11 items-center justify-center rounded-full text-deep hover:bg-brand-50 hover:text-brand" aria-label="Notifications, {{ $unreadNotifications }} unread">
                    <x-lc-icon name="bell" class="size-6" />
                    @if ($unreadNotifications)<span class="absolute right-0 top-0 flex min-w-5 items-center justify-center rounded-full bg-red px-1 text-[11px] font-bold leading-5 text-white ring-2 ring-white">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
                </a>
            @endauth
            <a href="{{ route('cart.show') }}" class="relative flex size-11 items-center justify-center rounded-full text-brand hover:bg-brand-50" aria-label="Cart, {{ $cartCount }} item(s)">
                <x-lc-icon name="cart" class="size-7" />
                <span class="absolute right-0 top-0 flex min-w-5 items-center justify-center rounded-full bg-red px-1 text-[11px] font-bold leading-5 text-white ring-2 ring-white" data-cart-count @if (! $cartCount) hidden @endif>{{ $cartCount }}</span>
            </a>
            <a href="{{ $authUser ? route('account.dashboard') : route('login') }}" class="flex items-center gap-2 rounded-full p-1 pr-1 text-deep hover:bg-brand-50 lg:pr-3" aria-label="{{ $authUser ? 'My account' : 'Sign in' }}">
                <span class="flex size-9 items-center justify-center rounded-full bg-deep text-white">
                    @if ($authUser)<span class="text-sm font-bold">{{ str($authUser->name)->substr(0, 1)->upper() }}</span>@else<x-lc-icon name="user" class="size-5" />@endif
                </span>
                <span class="hidden text-sm font-semibold lg:inline">{{ $authUser ? str($authUser->name)->before(' ') : 'Sign in' }}</span>
            </a>
        </nav>
    </div>

    {{-- Blue navigation bar --}}
    <nav class="bg-[#0A1AA8]" aria-label="Main">
        <div class="container-site lc-shopnav flex flex-wrap items-center gap-1 py-1.5">
            <a href="{{ route('shop.home') }}" @class([$navItem, $navActive => request()->routeIs('shop.home')])><x-lc-icon name="home" class="size-5" /> Home</a>

            @if ($navCategories->isNotEmpty())
                <details class="lc-dd-cat relative" data-dropdown>
                    <summary @class([$navItem, 'cursor-pointer list-none [&::-webkit-details-marker]:hidden', $navActive => request()->routeIs('shop.category', 'shop.catalogue')])>
                        <x-lc-icon name="menu" class="size-5" /> Categories <x-lc-icon name="chevron-down" class="size-4" />
                    </summary>
                    <div class="card absolute left-0 top-full z-50 mt-2 grid w-[min(92vw,560px)] grid-cols-2 gap-1 p-2 text-deep">
                        <a href="{{ route('shop.catalogue') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold hover:bg-brand-50 hover:text-brand"><x-category-icon code="ALL" class="size-7" /> All products</a>
                        @foreach ($navCategories as $nav)
                            <a href="{{ route('shop.category', $nav->slug) }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold hover:bg-brand-50 hover:text-brand"><x-category-icon :code="$nav->code" class="size-7" /> {{ $nav->name }}</a>
                        @endforeach
                        <a href="{{ route('shop.brands') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold hover:bg-brand-50 hover:text-brand"><x-lc-icon name="tag" class="size-7 text-brand" /> Brands</a>
                    </div>
                </details>
            @endif

            <a href="{{ route('shop.offers') }}" @class([$navItem, $navActive => request()->routeIs('shop.offers')])><x-lc-icon name="tag" class="size-5" /> Offers</a>
            <a href="{{ route('account.orders.index') }}" @class([$navItem, $navActive => request()->routeIs('account.orders.*')])><x-lc-icon name="truck" class="size-5" /> Track Order</a>

            <details class="lc-nav-account relative ml-auto" data-dropdown>
                <summary class="{{ $navItem }} cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                    <x-lc-icon name="user" class="size-5" /> My Account <x-lc-icon name="chevron-down" class="size-4" />
                </summary>
                <div class="card absolute right-0 top-full z-50 mt-2 w-60 p-2 text-sm font-semibold text-deep">
                    @auth
                        <p class="truncate px-3 py-2 text-xs font-medium text-muted">Signed in as {{ $authUser->email }}</p>
                        <a href="{{ route('account.dashboard') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">Dashboard</a>
                        <a href="{{ route('notifications.index') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">Notifications @if ($unreadNotifications)({{ $unreadNotifications }})@endif</a>
                        <a href="{{ route('account.orders.index') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">My orders</a>
                        <a href="{{ route('account.wishlist') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">Wishlist</a>
                        <a href="{{ route('account.addresses') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">Addresses</a>
                        <a href="{{ route('account.profile') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">Profile</a>
                        @if ($authUser->hasRole(\App\Support\Access::RIDER))
                            <a href="{{ route('rider.index') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">My deliveries</a>
                        @endif
                        @if ($authUser->isStaff())
                            <a href="{{ url('/admin') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">Admin panel</a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-line pt-1">@csrf
                            <button class="w-full rounded-lg px-3 py-2 text-left text-red hover:bg-red-50">Sign out</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">Sign in</a>
                        <a href="{{ route('register') }}" class="block rounded-lg px-3 py-2 hover:bg-brand-50 hover:text-brand">Create account</a>
                    @endauth
                    <a href="{{ route('home') }}" class="mt-1 block rounded-lg border-t border-line px-3 py-2 text-muted hover:text-brand">← Lin Care Home</a>
                </div>
            </details>
        </div>
    </nav>
</header>
<script>
// Close nav dropdowns when clicking elsewhere / opening another one.
document.addEventListener('click', e => {
    document.querySelectorAll('details[data-dropdown][open]').forEach(d => { if (!d.contains(e.target)) d.removeAttribute('open'); });
});
</script>

<main id="main" class="flex-1 bg-light/60">
    @if (session()->hasAny(['status', 'warning', 'error', 'issues']))
        <div class="container-site space-y-3 pt-4">@include('components.flash')</div>
    @endif
    @yield('content')
</main>

@include('partials.footer')
@endsection
