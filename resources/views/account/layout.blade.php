@extends('layouts.shop')

@section('content')
<div class="container-site py-8">
    <h1 class="text-3xl sm:text-4xl">My account</h1>
    <div class="mt-6 grid gap-6 lg:grid-cols-[220px_1fr]">
        <nav aria-label="Account" class="min-w-0">
            <ul class="lc-acct-tabs card flex gap-1 overflow-x-auto p-2 text-[15px] font-semibold lg:flex-col">
                @foreach ([
                    ['account.dashboard', 'user', 'Overview', 'account.dashboard'],
                    ['account.orders.index', 'shopping-bag', 'My orders', 'account.orders.*'],
                    ['account.addresses', 'map-pin', 'Addresses', 'account.addresses*'],
                    ['account.wishlist', 'heart', 'Wishlist', 'account.wishlist*'],
                    ['account.profile', 'user', 'Profile', 'account.profile*'],
                ] as [$route, $icon, $label, $pattern])
                    <li>
                        <a href="{{ route($route) }}" @class(['flex items-center gap-2.5 whitespace-nowrap rounded-lg px-3 py-2.5 hover:bg-brand-50 hover:text-brand',
                            'bg-brand-50 text-brand' => request()->routeIs($pattern), 'text-deep' => ! request()->routeIs($pattern)])
                            @if (request()->routeIs($pattern)) aria-current="page" @endif>
                            <x-lc-icon :name="$icon" class="size-[18px]" /> {{ $label }}
                        </a>
                    </li>
                @endforeach
                <li>
                    <form method="POST" action="{{ route('logout') }}">@csrf
                        <button class="flex w-full items-center gap-2.5 whitespace-nowrap rounded-lg px-3 py-2.5 text-deep hover:bg-red-50 hover:text-red"><x-lc-icon name="logout" class="size-[18px]" /> Sign out</button>
                    </form>
                </li>
            </ul>
        </nav>
        <div class="min-w-0">@yield('account')</div>
    </div>
</div>
@endsection
