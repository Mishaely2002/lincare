@extends('account.layout')

@section('title', 'Wishlist')

@section('account')
<h2 class="text-2xl">Wishlist</h2>
@if ($items->isEmpty())
    <div class="card mt-4 flex flex-col items-center px-6 py-12 text-center">
        <span class="flex size-14 items-center justify-center rounded-full bg-brand-50 text-brand"><x-lc-icon name="heart" class="size-7" /></span>
        <p class="mt-4 font-semibold text-deep">Nothing saved yet</p>
        <p class="mt-1 text-sm text-muted">Tap “Save to wishlist” on any product to keep it here.</p>
    </div>
@else
    <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3">
        @foreach ($items as $item)
            <div class="relative">
                <x-product-card :product="$item->product" />
                <form method="POST" action="{{ route('account.wishlist.toggle', $item->product) }}" class="absolute right-3 top-3">
                    @csrf
                    <button class="flex size-9 items-center justify-center rounded-full bg-white text-red shadow" aria-label="Remove {{ $item->product->name }} from wishlist"><x-lc-icon name="heart" class="size-5 fill-red" /></button>
                </form>
            </div>
        @endforeach
    </div>
@endif
@endsection
