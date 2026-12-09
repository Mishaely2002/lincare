@extends('account.layout')

@section('title', $address->exists ? 'Edit address' : 'Add address')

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
