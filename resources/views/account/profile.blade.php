@extends('account.layout')

@section('title', 'My profile')

@section('account')
<div class="space-y-6">
    <section class="card p-5 sm:p-6">
        <h2 class="text-xl">Profile</h2>
        <form method="POST" action="{{ route('account.profile.update') }}" class="mt-4 grid gap-4 sm:grid-cols-2" novalidate>
            @csrf @method('PUT')
            <x-field name="name" label="Full name" required :value="$user->name" autocomplete="name" />
            <x-field name="phone" label="Phone number" type="tel" required :value="$user->phone" autocomplete="tel" />
            <x-field name="email" label="Email" type="email" required :value="$user->email" autocomplete="email" class="sm:col-span-2" />
            <div class="sm:col-span-2"><button class="btn btn-primary">Save profile</button></div>
        </form>
    </section>

    <section class="card p-5 sm:p-6">
        <h2 class="text-xl">Change password</h2>
        <form method="POST" action="{{ route('account.password.update') }}" class="mt-4 grid gap-4 sm:grid-cols-2" novalidate>
            @csrf @method('PUT')
            <x-field name="current_password" label="Current password" type="password" required autocomplete="current-password" class="sm:col-span-2" />
            <x-field name="password" label="New password" type="password" required autocomplete="new-password" />
            <x-field name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" />
            <div class="sm:col-span-2"><button class="btn btn-primary">Change password</button></div>
        </form>
    </section>

    @unless ($user->isStaff())
        <section class="card border-red/20 p-5 sm:p-6">
            <h2 class="text-xl">Delete account</h2>
            <p class="mt-2 text-sm text-muted">This permanently removes your profile, saved addresses, cart and wishlist.</p>
            <form method="POST" action="{{ route('account.destroy') }}" class="mt-4 flex flex-wrap items-end gap-3" data-confirm="Delete your account permanently? This cannot be undone.">
                @csrf @method('DELETE')
                <x-field name="password_delete" label="Confirm with your password" type="password" required autocomplete="current-password" class="min-w-60 flex-1" />
                <button class="btn btn-outline border-red/40 text-red hover:border-red hover:text-red">Delete my account</button>
            </form>
        </section>
    @endunless
</div>
@endsection
