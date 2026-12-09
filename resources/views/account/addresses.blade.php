@extends('account.layout')

@section('title', 'Addresses')

@section('account')
<div class="flex items-center justify-between gap-4">
    <h2 class="text-2xl">Saved addresses</h2>
    <a href="{{ route('account.addresses.create') }}" class="btn btn-primary btn-sm"><x-lc-icon name="plus" class="size-4" /> Add address</a>
</div>

@if ($addresses->isEmpty())
    <div class="card mt-4 flex flex-col items-center px-6 py-12 text-center">
        <span class="flex size-14 items-center justify-center rounded-full bg-brand-50 text-brand"><x-lc-icon name="map-pin" class="size-7" /></span>
        <p class="mt-4 font-semibold text-deep">No saved addresses yet</p>
        <p class="mt-1 text-sm text-muted">Add an address for your account.</p>
    </div>
@else
    <ul class="mt-4 grid gap-4 sm:grid-cols-2">
        @foreach ($addresses as $address)
            <li class="card flex flex-col p-5">
                <p class="font-semibold text-deep">{{ $address->label }} @if ($address->is_default)<span class="badge-brand badge ml-1">Default</span>@endif</p>
                <p class="mt-2 text-sm text-muted">{{ $address->recipient_name }} · {{ $address->phone }}</p>
                <p class="text-sm text-muted">{{ $address->summary }}</p>
                <div class="mt-4 flex gap-4 text-sm font-semibold">
                    <a href="{{ route('account.addresses.edit', $address) }}" class="text-brand hover:underline">Edit</a>
                    <form method="POST" action="{{ route('account.addresses.destroy', $address) }}" data-confirm="Remove this address?">
                        @csrf @method('DELETE')
                        <button class="text-muted hover:text-red">Remove</button>
                    </form>
                </div>
            </li>
        @endforeach
    </ul>
@endif
@endsection
