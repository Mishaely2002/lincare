@extends('layouts.shop')

@section('title', 'Brands')

@section('content')
<div class="container-site py-8">
    <h1 class="text-3xl sm:text-4xl">Shop by brand</h1>
    @if ($brands->isEmpty())
        <div class="card mt-6 p-10 text-center text-muted">No brands yet.</div>
    @else
        <ul class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($brands as $b)
                <li>
                    <a href="{{ route('shop.catalogue', ['brand' => $b->brand]) }}" class="card flex h-full items-center justify-between gap-3 p-4 transition hover:border-brand">
                        <span class="flex items-center gap-3">
                            <span class="flex size-10 items-center justify-center rounded-lg bg-brand-50 font-bold text-brand">{{ mb_strtoupper(mb_substr($b->brand, 0, 1)) }}</span>
                            <span class="font-semibold text-deep">{{ $b->brand }}</span>
                        </span>
                        <span class="badge-brand badge">{{ $b->products }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
