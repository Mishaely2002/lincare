@extends('account.layout')

@section('title', $address->exists ? 'Edit address' : 'Add address')

@push('head')
    @include('partials.gps-assets')
@endpush

@section('account')
<section class="card p-5 sm:p-6">
    <h2 class="text-xl">{{ $address->exists ? 'Edit address' : 'Add an address' }}</h2>
    <form method="POST" action="{{ $address->exists ? route('account.addresses.update', $address) : route('account.addresses.store') }}" class="mt-5 space-y-6" novalidate>
        @csrf
        @if ($address->exists) @method('PUT') @endif
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="label" label="Address name" required :value="$address->label" hint="e.g. Home, Work" />
            <x-field name="recipient_name" label="Recipient name" required :value="$address->recipient_name ?? auth()->user()->name" autocomplete="name" />
            <x-field name="phone" label="Phone number" type="tel" required :value="$address->phone ?? auth()->user()->phone" autocomplete="tel" />
            <x-field name="district" label="District" required :value="$address->district" />
            <x-field name="ward" label="Area / ward" required :value="$address->ward" />
            <x-field name="street" label="Street and house number" :value="$address->street" autocomplete="street-address" />
            <x-field name="landmark" label="Nearby landmark" :value="$address->landmark" class="sm:col-span-2" />
            @php
                $pinLat = old('latitude', $address->latitude);
                $pinLng = old('longitude', $address->longitude);
                $hasPin = is_numeric($pinLat) && is_numeric($pinLng);
            @endphp
            <div class="rounded-xl border border-line bg-light/60 p-4 sm:col-span-2" data-gps-share data-mode="form" data-prefix="" data-done="press Save address." @unless ($hasPin) data-auto @endunless
                 @if ($hasPin) data-existing="{{ json_encode(['lat' => (float) $pinLat, 'lng' => (float) $pinLng]) }}" @endif>
                <p class="flex items-center gap-2 font-semibold text-deep"><x-lc-icon name="map-pin" class="size-5 text-red" /> Location on the map <span class="text-xs font-normal text-muted">(recommended)</span></p>
                <p class="mt-1 text-sm text-muted">Stand at this address and tap the button. Your phone will ask you to allow location access; tap <strong>Allow</strong>. Only Customer Care and the rider delivering your order can see it.</p>
                <div class="lc-gps-actions mt-3">
                    <button type="button" class="btn {{ $hasPin ? 'btn-outline' : 'btn-primary' }}" data-share-btn>{{ $hasPin ? 'Update my location' : 'Share my location' }}</button>
                    @if ($hasPin)<button type="button" class="text-sm font-semibold text-muted hover:text-red" data-share-clear>Remove location</button>@endif
                </div>
                <p class="lc-gps-status" data-share-status hidden role="status" aria-live="polite"></p>
                <div class="mt-3" data-share-preview @unless ($hasPin) hidden @endunless>
                    <div class="lc-map" data-share-map aria-label="Map preview of this address"></div>
                    <p class="lc-gps-meta mt-1" data-share-accuracy></p>
                </div>
                <input type="hidden" name="latitude" value="{{ $pinLat }}">
                <input type="hidden" name="longitude" value="{{ $pinLng }}">
                @error('latitude')<p class="field-error mt-2">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm font-medium sm:col-span-2">
                <input type="checkbox" name="is_default" value="1" class="size-4 accent-[#0500FE]" @checked(old('is_default', $address->is_default))> Use as my default address
            </label>
        </div>
        <div class="flex flex-wrap gap-3">
            <button class="btn btn-primary">Save address</button>
            <a href="{{ route('account.addresses') }}" class="btn btn-outline">Cancel</a>
        </div>
    </form>
</section>
@endsection
