@php
    $supportPhone = \App\Support\Contact::phone();
    $supportEmail = \App\Support\Contact::email();
    $telOf = fn ($p) => 'tel:+255'.ltrim(preg_replace('/\D/', '', $p), '0');
@endphp
@push('head')
    <link rel="stylesheet" href="{{ asset('css/lincare-footer.css') }}?v={{ @filemtime(public_path('css/lincare-footer.css')) }}">
@endpush
<footer id="contact" class="relative isolate overflow-hidden bg-gradient-to-b from-[#EAF0FF] via-[#F7F9FF] to-white">
    {{-- Soft top waves --}}
    <svg class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-28 w-full" viewBox="0 0 1440 120" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 0h1440v38c-180 34-360 52-560 30S480 8 300 22 80 70 0 58z" fill="#DCE6FF" opacity=".7"/>
        <path d="M0 0h1440v18c-220 40-420 46-640 20S420 18 260 40 60 60 0 44z" fill="#fff" opacity=".65"/>
    </svg>

    <div class="container-site lc-foot">
        {{-- Brand --}}
        <div class="lc-foot__col">
            <a href="{{ route('home') }}" class="lc-foot__brand" aria-label="LinCare Home — home">
                <span class="lc-foot__logo"><img src="{{ asset('images/logo-wide.png') }}" alt="LinCare" width="191" height="55" loading="lazy"></span>
                <span>
                    <span class="lc-foot__name">LinCare Home</span>
                    <span class="lc-foot__tag" style="display:block">Shop • Care • Live Better</span>
                </span>
            </a>
            <p class="lc-foot__about">Car wash and barber bookings, everyday supermarket essentials and real estate — practical services in one place.</p>
            <x-social-links class="mt-6" />
        </div>

        {{-- Explore --}}
        <nav class="lc-foot__col" aria-labelledby="foot-explore">
            <div class="lc-foot__head">
                <span class="lc-foot__head-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.6"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.6"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.6"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.6"/></svg></span>
                <h2 id="foot-explore" class="lc-foot__title">Explore</h2>
            </div>
            <ul class="lc-foot__links">
                @foreach ([
                    ['Our services', route('home').'#services'],
                    ['About LinCare', route('home').'#about'],
                    ['LinCare Supermarket', route('shop.home')],
                    ['Offers', route('shop.offers')],
                    ['Make a request', route('service-request.create')],
                ] as [$label, $url])
                    <li><a href="{{ $url }}"><x-lc-icon name="chevron-right" />{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>

        {{-- Our stores --}}
        <div class="lc-foot__col lc-foot__col--stores">
            <div class="lc-foot__head">
                <span class="lc-foot__head-icon"><x-lc-icon name="map-pin" /></span>
                <h2 class="lc-foot__title">Our Stores</h2>
            </div>
            <ul class="lc-foot__stores">
                @foreach (config('brand.branches') as $branch)
                    <li class="lc-store">
                        <p class="lc-store__name"><span class="lc-store__pin"><x-lc-icon name="map-pin" /></span>{{ $branch['name'] }}</p>
                        <p class="lc-store__addr">{{ $branch['address'] }}</p>
                        <p class="lc-store__phone">
                            <a href="{{ $telOf($branch['phone']) }}"><x-lc-icon name="phone" />{{ \App\Support\Contact::display($branch['phone']) }}</a>
                            @if (! empty($branch['phone_label']))<span class="lc-store__label">{{ $branch['phone_label'] }}</span>@endif
                        </p>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    {{-- Support / delivery strip --}}
    <div class="bg-[#EEF2FB]/90">
        <div class="container-site flex flex-col gap-4 py-5 text-[15px] text-deep lg:gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-y-3 lg:flex-nowrap lg:whitespace-nowrap">
                {{-- Customer support (Admin → Store settings, falling back to .env). --}}
                @if ($supportPhone)
                    <p class="flex items-center gap-3 sm:border-r sm:border-deep/20 sm:pr-6">
                        <x-lc-icon name="headset" class="size-7 text-brand" />
                        <span>Customer support: <a href="{{ \App\Support\Contact::tel($supportPhone) }}" class="font-bold hover:text-brand">{{ \App\Support\Contact::display($supportPhone) }}</a></span>
                    </p>
                @endif
                @if ($supportEmail)
                    <p class="flex items-center gap-3 sm:border-r sm:border-deep/20 sm:px-6">
                        <x-lc-icon name="mail" class="size-6 text-brand" />
                        <a href="mailto:{{ $supportEmail }}" class="font-semibold hover:text-brand">{{ $supportEmail }}</a>
                    </p>
                @endif
                <p class="flex items-center gap-3 {{ $supportPhone || $supportEmail ? 'sm:pl-6' : '' }}">
                    <x-lc-icon name="truck" class="size-7 text-brand" />
                    <span>Delivery in Dar es Salaam · pay securely online with <strong class="text-brand">ClickPesa</strong></span>
                </p>
            </div>
            <a href="{{ route('service-request.create', ['service' => 'general']) }}"
               class="inline-flex items-center justify-center gap-2.5 shrink-0 self-start rounded-full bg-red px-6 py-3.5 font-bold text-white shadow-[0_12px_24px_-12px_rgba(232,9,9,.8)] transition hover:bg-red-600 lg:self-auto">
                <x-lc-icon name="mail" class="size-5" />Send us a message<x-lc-icon name="chevron-right" class="size-4" />
            </a>
        </div>
    </div>

    {{-- Navy base with red swoosh --}}
    <div class="relative">
        <svg class="block h-10 w-full sm:h-14" viewBox="0 0 1440 60" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 0c240 34 520 46 760 40S1240 16 1440 0v60H0z" fill="#E80909"/>
            <path d="M0 14c260 34 540 42 780 36s440-22 660-36v46H0z" fill="#fff"/>
            <path d="M0 26c260 30 540 34 780 30s440-18 660-30v34H0z" fill="#0A1A8C"/>
        </svg>
        <div class="bg-[#0A1A8C] text-white">
            <div class="container-site grid items-center gap-5 pb-7 pt-2 text-center md:grid-cols-[1fr_auto_1fr] md:text-left">
                <p class="text-[15px] lg:whitespace-nowrap md:border-r md:border-white/25 md:pr-8">&copy; {{ now()->year }} <span class="font-semibold text-[#FF3B3B]">{{ config('brand.company') }}</span>. All rights reserved.</p>
                <p class="mx-auto md:px-8">
                    <span class="block text-xl font-semibold italic tracking-tight">Shop Smart. Live Better.</span>
                    <svg viewBox="0 0 220 12" class="mx-auto mt-1 h-2.5 w-44" aria-hidden="true"><path d="M4 9C60 2 150 1 216 5" stroke="#E80909" stroke-width="4" fill="none" stroke-linecap="round"/></svg>
                </p>
                @if (array_filter(config('brand.social', [])) || \App\Support\Contact::whatsappNumber())
                    <div class="flex flex-wrap items-center justify-center gap-4 md:justify-end md:border-l md:border-white/25 md:pl-8">
                        <span class="font-bold">Follow Us:</span>
                        <x-social-links size="size-10" :ring="true" />
                    </div>
                @else
                    <span class="hidden md:block"></span>
                @endif
            </div>
        </div>
    </div>
</footer>
