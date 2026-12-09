@extends('auth.layout')

@section('title', 'Choose a new password')
@section('heading', 'Choose a new password')

@section('form')
<form method="POST" action="{{ route('password.update') }}" class="space-y-4" novalidate>
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-field name="email" label="Email" type="email" required autocomplete="email" :value="$email" />
    <x-field name="password" label="New password" type="password" required autocomplete="new-password" hint="At least 8 characters, with letters and numbers." />
    <x-field name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" />
    <button class="btn btn-primary w-full">Reset password</button>
</form>
@endsection
