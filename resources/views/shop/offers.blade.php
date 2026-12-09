@extends('layouts.shop')

@section('title', 'Special offers')

@section('content')
<div class="container-site py-8">
    <p class="eyebrow">Special offers</p>
    <h1 class="mt-3 text-3xl sm:text-4xl">Today’s offers</h1>
    <p class="mt-1 text-sm text-muted">{{ number_format($products->total()) }} products with reduced prices.</p>
    @if ($products->isEmpty())
        <div class="card mt-6 flex flex-col items-center px-6 py-14 text-center">
            <span class="flex size-16 items-center justify-center rounded-full bg-red-50 text-red"><x-lc-icon name="sparkle" class="size-8" /></span>
            <h2 class="mt-5 text-2xl">No offers right now</h2>
            <p class="mt-2 text-muted">Check back soon — new offers are added regularly.</p>
            <a href="{{ route('shop.catalogue') }}" class="btn btn-outline mt-6">Browse all products</a>
        </div>
    @else
        <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 lg:grid-cols-4">
            @foreach ($products as $product)<x-product-card :product="$product" />@endforeach
        </div>
        <div class="mt-8">{{ $products->links() }}</div>
    @endif
</div>
@endsection
