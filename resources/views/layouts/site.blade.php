@extends('layouts.base')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/lincare-home.css') }}?v={{ @filemtime(public_path('css/lincare-home.css')) }}">
@endpush

@section('body')
@php
    $navServices = [
        ['Car Wash Booking', route('service-request.create', ['service' => 'car_wash']), 'car'],
        ['Barber Shop Booking', route('service-request.create', ['service' => 'barber']), 'scissors'],
        ['LinCare Supermarket', route('shop.home'), 'cart'],
        ['LinCare Real Estate', route('service-request.create', ['service' => 'general']), 'home'],
    ];
    $onHome = request()->routeIs('home');
@endphp
<header class="lc-header">
    <div class="container-site lc-header__bar">
        <a href="{{ route('home') }}" class="lc-brand" aria-label="LinCare — home">
            <img src="{{ asset(config('brand.logo')) }}" alt="" width="54" height="54">
            <span>
                <span class="lc-brand__name">Lin<span>Care</span></span>
                <span class="lc-brand__tag">Shop • Care • Live Better</span>
            </span>
        </a>

        <nav class="lc-nav" aria-label="Main">
            <a href="{{ route('home') }}" @class(['is-active' => $onHome]) @if ($onHome) aria-current="page" @endif>Home</a>
            <details class="lc-dropdown">
                <summary>Services <x-lc-icon name="chevron-down" class="size-4" /></summary>
                <div class="lc-dropdown__menu">
                    @foreach ($navServices as [$label, $url, $icon])
                        <a href="{{ $url }}"><x-lc-icon :name="$icon" />{{ $label }}</a>
                    @endforeach
                </div>
            </details>
            <a href="{{ route('home') }}#about">About</a>
            <a href="{{ route('shop.offers') }}">Offers</a>
            <a href="{{ route('home') }}#contact">Contact</a>
        </nav>

        <div class="lc-header__actions">
            @auth
                <a href="{{ route('account.dashboard') }}" class="lc-pill lc-pill--outline lc-header__login"><x-lc-icon name="user" />My Account</a>
                <form method="POST" action="{{ route('logout') }}" class="lc-header__register">
                    @csrf
                    <button class="lc-pill lc-pill--red"><x-lc-icon name="logout" />Logout</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="lc-pill lc-pill--outline lc-header__login"><x-lc-icon name="user" />Login</a>
                <a href="{{ route('register') }}" class="lc-pill lc-pill--red lc-header__register"><x-lc-icon name="user" />Register</a>
            @endauth
            <button type="button" class="lc-menu-btn" data-toggle="#site-menu" aria-controls="site-menu" aria-expanded="false" aria-label="Open menu">
                <x-lc-icon name="menu" />
            </button>
        </div>
    </div>

    <nav id="site-menu" hidden class="lc-mobile-nav" aria-label="Mobile">
        <div class="container-site lc-mobile-nav__inner">
            <a href="{{ route('home') }}">Home</a>
            @foreach ($navServices as [$label, $url])
                <a href="{{ $url }}" class="lc-mobile-nav__sub">{{ $label }}</a>
            @endforeach
            <a href="{{ route('home') }}#about">About</a>
            <a href="{{ route('shop.offers') }}">Offers</a>
            <a href="{{ route('home') }}#contact">Contact</a>
            <div class="lc-mobile-nav__btns">
                @auth
                    <a href="{{ route('account.dashboard') }}" class="lc-pill lc-pill--outline">My Account</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="lc-pill lc-pill--red" style="width:100%">Logout</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="lc-pill lc-pill--outline">Login</a>
                    <a href="{{ route('register') }}" class="lc-pill lc-pill--red">Register</a>
                @endauth
            </div>
        </div>
    </nav>
</header>

<main id="main" class="flex-1">
    @yield('content')
</main>

@include('partials.footer')
@endsection
