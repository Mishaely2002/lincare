@extends('layouts.shop')

@section('content')
<div class="container-site flex justify-center py-12 sm:py-16">
    <div class="w-full max-w-md">
        <div class="card p-6 sm:p-8">
            <div class="mb-6 text-center">
                <x-logo class="mx-auto h-20 w-20" />
                <h1 class="mt-3 text-2xl sm:text-3xl">@yield('heading')</h1>
                @hasSection('subheading')<p class="mt-2 text-muted">@yield('subheading')</p>@endif
            </div>
            @if (str_contains((string) session('url.intended'), '/cart/continue'))
                <div class="mb-5 flex gap-3 rounded-xl bg-brand-50 p-3.5 text-sm text-deep" role="status">
                    <x-lc-icon name="cart" class="mt-0.5 size-5 shrink-0 text-brand" />
                    <p><strong>Your cart is saved.</strong> Sign in or create a free account to confirm your order, request delivery and pay securely with ClickPesa.</p>
                </div>
            @endif
            @yield('form')
        </div>
        @yield('below')
    </div>
</div>
@endsection
