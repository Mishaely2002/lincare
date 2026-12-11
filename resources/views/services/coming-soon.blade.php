@extends('layouts.site')

@section('title', $service['title'].' — Coming Soon')
@section('description', $service['title'].' is under development. Something great is coming to LinCare — stay tuned!')

@push('head')
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="{{ asset('css/lincare-coming-soon.css') }}?v={{ @filemtime(public_path('css/lincare-coming-soon.css')) }}">
@endpush

@php
    $phone = \App\Support\Contact::phone();
@endphp

@section('content')
<section class="lc-cs" aria-labelledby="cs-title">
    {{-- Shared gear shape and colours for the illustrations below. --}}
    <svg class="lc-cs__defs" width="0" height="0" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="cs-blue" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#5B82FF" />
                <stop offset=".55" stop-color="#1A3DF0" />
                <stop offset="1" stop-color="#0B1585" />
            </linearGradient>
            <linearGradient id="cs-silver" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#FFFFFF" />
                <stop offset=".5" stop-color="#C9CFDC" />
                <stop offset="1" stop-color="#7D879C" />
            </linearGradient>
            <linearGradient id="cs-pale" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#9DB8FF" />
                <stop offset="1" stop-color="#4C7BFF" />
            </linearGradient>
            <symbol id="cs-gear" viewBox="-50 -50 100 100">
                <path fill-rule="evenodd" stroke="none" d="M36.63 -5.21L45.86 -3.61L45.86 3.61L36.63 5.21L34.33 13.8L41.52 19.8L37.91 26.05L29.12 22.83L22.83 29.12L26.05 37.91L19.8 41.52L13.8 34.33L5.21 36.63L3.61 45.86L-3.61 45.86L-5.21 36.63L-13.8 34.33L-19.8 41.52L-26.05 37.91L-22.83 29.12L-29.12 22.83L-37.91 26.05L-41.52 19.8L-34.33 13.8L-36.63 5.21L-45.86 3.61L-45.86 -3.61L-36.63 -5.21L-34.33 -13.8L-41.52 -19.8L-37.91 -26.05L-29.12 -22.83L-22.83 -29.12L-26.05 -37.91L-19.8 -41.52L-13.8 -34.33L-5.21 -36.63L-3.61 -45.86L3.61 -45.86L5.21 -36.63L13.8 -34.33L19.8 -41.52L26.05 -37.91L22.83 -29.12L29.12 -22.83L37.91 -26.05L41.52 -19.8L34.33 -13.8Z M17 0A17 17 0 1 0 -17 0A17 17 0 1 0 17 0Z" />
                <circle r="26" fill="none" stroke="#fff" stroke-opacity=".3" stroke-width="3" />
            </symbol>
        </defs>
    </svg>

    {{-- Decorative background --}}
    <div class="lc-cs__bg" aria-hidden="true">
        <svg class="lc-cs__bg-gear lc-cs__bg-gear--left" viewBox="-50 -50 100 100"><use href="#cs-gear" x="-50" y="-50" width="100" height="100" fill="url(#cs-pale)" /></svg>
        <svg class="lc-cs__bg-gear lc-cs__bg-gear--right" viewBox="-50 -50 100 100"><use href="#cs-gear" x="-50" y="-50" width="100" height="100" fill="url(#cs-pale)" /></svg>
        <svg class="lc-cs__waves" viewBox="0 0 1440 160" preserveAspectRatio="none">
            <path d="M0 70C320 150 620 150 900 105S1290 30 1440 60V160H0Z" fill="#0B1585" />
            <path d="M0 98C300 160 640 150 940 118S1300 70 1440 92V160H0Z" fill="#E80909" />
            <path d="M0 122C340 170 700 158 1000 134S1320 110 1440 124V160H0Z" fill="#fff" />
        </svg>
    </div>

    <div class="container-site lc-cs__inner">
        {{-- Brand --}}
        <div class="lc-cs__brand">
            <span class="lc-cs__rule" aria-hidden="true"></span>
            <div class="lc-cs__brand-mark">
                <img src="{{ asset(config('brand.logo')) }}" alt="" width="64" height="64">
                <span>
                    <span class="lc-cs__brand-name">Lin<span>Care</span></span>
                    <span class="lc-cs__brand-tag">Shop • Care • Live Better</span>
                </span>
            </div>
            <span class="lc-cs__rule" aria-hidden="true"></span>
        </div>

        {{-- Service --}}
        <p class="lc-cs__service">
            <span class="lc-cs__service-icon"><x-lc-icon :name="$service['icon']" /></span>
            {{ $service['title'] }}
        </p>

        {{-- Gears + headline --}}
        <div class="lc-cs__stage">
            <div class="lc-cs__gears" aria-hidden="true">
                <svg class="lc-cs__gear lc-cs__gear--a" viewBox="-50 -50 100 100"><use href="#cs-gear" x="-50" y="-50" width="100" height="100" fill="url(#cs-blue)" /></svg>
                <svg class="lc-cs__gear lc-cs__gear--b" viewBox="-50 -50 100 100"><use href="#cs-gear" x="-50" y="-50" width="100" height="100" fill="url(#cs-silver)" /></svg>
                <svg class="lc-cs__gear lc-cs__gear--c" viewBox="-50 -50 100 100"><use href="#cs-gear" x="-50" y="-50" width="100" height="100" fill="url(#cs-blue)" /></svg>
            </div>
            <h1 id="cs-title" class="lc-cs__badge">
                <span class="sr-only">{{ $service['title'] }}: </span>
                <span class="lc-cs__badge-a">Under</span>
                <span class="lc-cs__badge-b">Development</span>
            </h1>
        </div>

        <h2 class="lc-cs__headline">Something Great Is <span>Coming!</span></h2>

        <p class="lc-cs__lead">We’re working hard to bring {{ $service['title'] }} online and give you an amazing LinCare experience.</p>
        <p class="lc-cs__blurb">{{ $service['blurb'] }}</p>

        <p class="lc-cs__stay"><span aria-hidden="true"></span>Stay Tuned!<span aria-hidden="true"></span></p>

        <div class="lc-cs__actions">
            <a href="{{ route('home') }}" class="lc-cs__home">
                <x-lc-icon name="home" class="lc-cs__home-icon" />
                <span class="lc-cs__home-label">Back to Homepage</span>
                <x-lc-icon name="arrow-right" class="lc-cs__home-arrow" />
            </a>
            <a href="{{ route('shop.home') }}" class="lc-pill lc-pill--outline lc-pill--lg"><x-lc-icon name="cart" />Visit LinCare Supermarket</a>
        </div>

        @if ($phone)
            <p class="lc-cs__contact">
                Questions in the meantime? Call us on
                <a href="{{ \App\Support\Contact::tel($phone) }}"><x-lc-icon name="phone" class="size-4" />{{ \App\Support\Contact::display($phone) }}</a>
            </p>
        @endif
    </div>
</section>
@endsection
