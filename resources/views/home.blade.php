@extends('layouts.site')

@section('title', 'Your One-Stop Convenience Hub')
@section('description', 'Book a car wash or barber, shop at LinCare Supermarket and find property with LinCare Real Estate — all in one place.')

@php
    $img = fn (string $name) => asset("images/home/{$name}");

    $services = [
        ['Car Wash Booking', 'Book your car wash easily and keep your vehicle sparkling clean.', '01_car_wash.png', 'car', 'Book a Car Wash', route('service-request.create', ['service' => 'car_wash'])],
        ['Barber Shop Booking', 'Find a professional barber and book your appointment.', '02_barber_shop.png', 'scissors', 'Book a Barber', route('service-request.create', ['service' => 'barber'])],
        ['LinCare Supermarket', 'Browse and buy quality products at great prices.', '03_supermarket.png', 'cart', 'Shop Now', route('shop.home')],
        ['LinCare Real Estate', 'Find your dream property for home or investment.', '04_real_estate.png', 'home', 'View Properties', route('service-request.create', ['service' => 'general'])],
    ];

    // TODO: replace with real customer reviews (sample text from the design mock-up).
    $reviews = [
        ['LinCare makes my life easier. I can wash my car, book a barber and even shop—all in one platform. Excellent service!', 'John Mumba', 'Happy Customer', 5],
    ];

    $phone = \App\Support\Contact::phone();
    $email = \App\Support\Contact::email();
    $address = config('brand.address');
@endphp

@section('content')
<div class="lc-home">

{{-- ── Hero ─────────────────────────────────────────────── --}}
<section class="lc-hero">
    <div class="container-site lc-hero__grid">
        <div>
            <p class="lc-eyebrow lc-eyebrow--trail">LinCare Services</p>
            <h1>Your One-Stop <span>Convenience Hub</span></h1>
            <p class="lc-hero__lead">Book a car wash, get professional barber services, shop quality products at LinCare Supermarket, and find your dream property with LinCare Real Estate — all in one place!</p>
            <div class="lc-hero__ctas">
                <a href="{{ route('service-request.create') }}" class="lc-pill lc-pill--red lc-pill--lg">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M8 14h2M14 14h2M8 17h2"/></svg>
                    Book Now <x-lc-icon name="arrow-right" />
                </a>
                <a href="#services" class="lc-pill lc-pill--outline lc-pill--lg">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="currentColor"/><path d="M10 8.5v7l5.5-3.5z" fill="#fff"/></svg>
                    Explore Services
                </a>
            </div>
            <ul class="lc-ticks">
                @foreach (['Safe & Secure', 'Fast & Reliable', '24/7 Support'] as $tick)
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 12.5 4 4 8-9"/></svg>{{ $tick }}</li>
                @endforeach
            </ul>
        </div>

        <div class="lc-collage" aria-hidden="true">
            <svg class="lc-collage__swoosh" viewBox="0 0 560 500" preserveAspectRatio="none">
                <path d="M120 0 C 70 120, 30 300, 0 500 L 14 500 C 46 300, 88 130, 140 0 Z" fill="#E80909"/>
                <path d="M146 0 C 100 120, 62 300, 34 500 L 44 500 C 74 300, 112 130, 156 0 Z" fill="#0B1585"/>
                <path d="M300 500 C 400 470, 490 430, 560 380 L 560 500 Z" fill="#0B1585"/>
                <path d="M330 500 C 420 476, 500 440, 560 402 L 560 412 C 500 452, 420 486, 350 500 Z" fill="#E80909"/>
            </svg>
            <div class="lc-collage__tile lc-collage__tile--car"><img src="{{ $img('01_car_wash.png') }}" alt="" width="266" height="147" fetchpriority="high"></div>
            <div class="lc-collage__tile lc-collage__tile--barber"><img src="{{ $img('02_barber_shop.png') }}" alt="" width="277" height="154"></div>
            <div class="lc-collage__tile lc-collage__tile--shop"><img src="{{ $img('03_supermarket.png') }}" alt="" width="295" height="256"></div>
            <div class="lc-collage__tile lc-collage__tile--home"><img src="{{ $img('04_real_estate.png') }}" alt="" width="315" height="215"></div>
        </div>
    </div>
</section>

{{-- ── Services ─────────────────────────────────────────── --}}
<section id="services" class="lc-section" style="scroll-margin-top:6rem">
    <div class="container-site">
        <div class="lc-center">
            <p class="lc-eyebrow lc-eyebrow--center">Our Services</p>
            <h2 class="lc-h2">Choose What You Need</h2>
            <p class="lc-sub">Fast. Reliable. Affordable.</p>
        </div>
        <div class="lc-services">
            @foreach ($services as [$title, $text, $photo, $icon, $cta, $url])
                <article class="lc-service">
                    <div class="lc-service__media">
                        <div><img src="{{ $img($photo) }}" alt="" loading="lazy"></div>
                        <span class="lc-service__icon"><x-lc-icon :name="$icon" /></span>
                    </div>
                    <div class="lc-service__body">
                        <h3>{{ $title }}</h3>
                        <p>{{ $text }}</p>
                        <a href="{{ $url }}" class="lc-pill lc-pill--red lc-pill--sm">{{ $cta }} <x-lc-icon name="arrow-right" /></a>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- ── About ────────────────────────────────────────────── --}}
<section id="about" class="lc-about" style="scroll-margin-top:6rem">
    <div class="container-site lc-about__grid">
        <div class="lc-about__text">
            <p class="lc-eyebrow lc-eyebrow--trail">About LinCare</p>
            <h2 class="lc-h2">Smart Services.<br>Better Living.</h2>
            <p>LinCare brings together essential services — car wash, barber shop, supermarket and real estate — to save your time and make life easier.</p>
            <a href="{{ route('service-request.create', ['service' => 'general']) }}" class="lc-pill lc-pill--red lc-pill--lg">Learn More <x-lc-icon name="arrow-right" /></a>
        </div>

        <div class="lc-about__photo">
            <img src="{{ $img('05_lincare_team_member.png') }}" alt="A smiling LinCare team member holding a phone showing the LinCare app" width="336" height="277" loading="lazy">
        </div>

        <ul class="lc-features">
            <li class="lc-feature">
                <span class="lc-feature__icon"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13.5 2 5 13.5h6L9.5 22 19 9.5h-6.2z"/></svg></span>
                <div><h3>Easy Booking</h3><p>Book services in just a few clicks.</p></div>
            </li>
            <li class="lc-feature">
                <span class="lc-feature__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 4 5v6.5c0 5 3.4 9.3 8 10.5 4.6-1.2 8-5.5 8-10.5V5z" fill="currentColor"/><path d="m8.5 12 2.5 2.5 4.5-5" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                <div><h3>Trusted &amp; Secure</h3><p>Your safety is our priority.</p></div>
            </li>
            <li class="lc-feature">
                <span class="lc-feature__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="currentColor"/><circle cx="8.8" cy="10" r="1.3" fill="#fff"/><circle cx="15.2" cy="10" r="1.3" fill="#fff"/><path d="M8 14.2c1 1.6 2.4 2.4 4 2.4s3-.8 4-2.4" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg></span>
                <div><h3>Affordable Prices</h3><p>Get the best services at fair prices.</p></div>
            </li>
        </ul>
    </div>
</section>

{{-- ── Testimonials ─────────────────────────────────────── --}}
<section class="lc-reviews" aria-labelledby="reviews-title">
    <div class="container-site">
        <div class="lc-center">
            <p class="lc-eyebrow lc-eyebrow--center">What Our Clients Say</p>
            <h2 id="reviews-title" class="lc-h2">Trusted by thousands of satisfied customers</h2>
        </div>

        <div class="lc-carousel" data-carousel>
            @if (count($reviews) > 1)
                <button type="button" class="lc-carousel__arrow" data-prev aria-label="Previous review"><x-lc-icon name="chevron-left" /></button>
            @endif
            <div class="lc-carousel__track">
                @foreach ($reviews as $i => [$quote, $name, $role, $stars])
                    <figure class="lc-review" data-slide @if ($i > 0) hidden @endif>
                        <blockquote>
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 21v-7.5C3 8.6 5.4 5.2 10 4l1 2.2C8.4 7.2 7.3 9 7.2 11.5H11V21zm10 0v-7.5c0-4.9 2.4-8.3 7-9.5l1 2.2c-2.6 1-3.7 2.8-3.8 5.3H21V21z"/></svg>
                            <p>{{ $quote }}</p>
                        </blockquote>
                        <figcaption class="lc-review__who">
                            <span class="lc-review__avatar" aria-hidden="true">{{ collect(explode(' ', $name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}</span>
                            <span>
                                <span class="lc-review__name">{{ $name }}</span>
                                <span class="lc-review__role" style="display:block">{{ $role }}</span>
                                <span class="lc-stars" role="img" aria-label="{{ $stars }} out of 5 stars">
                                    @for ($s = 0; $s < $stars; $s++)
                                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m12 2.5 2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z"/></svg>
                                    @endfor
                                </span>
                            </span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
            @if (count($reviews) > 1)
                <button type="button" class="lc-carousel__arrow" data-next aria-label="Next review"><x-lc-icon name="chevron-right" /></button>
            @endif
        </div>
        @if (count($reviews) > 1)
            <div class="lc-dots" data-dots>
                @foreach ($reviews as $i => $r)
                    <button type="button" aria-label="Show review {{ $i + 1 }}" @if ($i === 0) aria-current="true" @endif></button>
                @endforeach
            </div>
        @endif
    </div>
</section>

{{-- ── CTA ──────────────────────────────────────────────── --}}
<section>
    <div class="container-site">
        <div class="lc-cta">
            <div class="lc-cta__text">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 2 9.5l7.5 3L22 2Zm0 0-6.5 20-6-9.5" fill="#fff" fill-opacity=".95" stroke="#fff"/><path d="m9.5 12.5 3 3" stroke="#0B1585"/></svg>
                <div>
                    <h2>Ready to experience LinCare?</h2>
                    <p>Book a service or shop with us today and enjoy the best experience.</p>
                </div>
            </div>
            <a href="{{ auth()->check() ? route('service-request.create') : route('register') }}" class="lc-pill lc-pill--red lc-pill--lg">Get Started Now <x-lc-icon name="arrow-right" /></a>
        </div>
    </div>

    {{-- Contact strip --}}
    <div class="lc-strip">
        <svg class="lc-strip__wave" viewBox="0 0 1440 60" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 6c300 40 700 44 1000 28S1300 8 1440 0v60H0z" fill="#E80909"/>
            <path d="M0 20c300 36 700 40 1000 26s300-22 440-30v44H0z" fill="#fff"/>
            <path d="M0 30c300 32 700 34 1000 22s300-18 440-26v34H0z" fill="#0B1585"/>
        </svg>
        <div class="lc-strip__bar">
            <div class="container-site lc-strip__items">
                @if ($phone)
                    <a href="{{ \App\Support\Contact::tel($phone) }}"><x-lc-icon name="phone" />{{ \App\Support\Contact::display($phone) }}</a>
                @endif
                @if ($email)
                    <a href="mailto:{{ $email }}"><x-lc-icon name="mail" />{{ $email }}</a>
                @endif
                @if ($address)
                    <p><x-lc-icon name="map-pin" />{{ $address }}</p>
                @endif
            </div>
        </div>
    </div>
</section>

</div>

@if (count($reviews) > 1)
@push('head')
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-carousel]').forEach((root) => {
        const slides = [...root.querySelectorAll('[data-slide]')];
        const dots = [...(root.nextElementSibling?.querySelectorAll('button') ?? [])];
        let i = 0, timer;
        const show = (n) => {
            i = (n + slides.length) % slides.length;
            slides.forEach((s, k) => { s.hidden = k !== i; });
            dots.forEach((d, k) => d.setAttribute('aria-current', String(k === i)));
        };
        const restart = () => { clearInterval(timer); if (!matchMedia('(prefers-reduced-motion: reduce)').matches) timer = setInterval(() => show(i + 1), 6000); };
        root.querySelector('[data-prev]')?.addEventListener('click', () => { show(i - 1); restart(); });
        root.querySelector('[data-next]')?.addEventListener('click', () => { show(i + 1); restart(); });
        dots.forEach((d, k) => d.addEventListener('click', () => { show(k); restart(); }));
        restart();
    });
});
</script>
@endpush
@endif
@endsection
