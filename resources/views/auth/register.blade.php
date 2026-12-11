@extends('auth.layout')

@section('title', 'Create an account')
@section('heading', 'Create your account')
@section('subheading', 'Save favourites and manage your account.')

@section('form')
<form method="POST" action="{{ route('register') }}" class="space-y-4" novalidate>
    @csrf
    <x-field name="name" label="Full name" required autocomplete="name" />
    <x-field name="email" label="Email" type="email" required autocomplete="email" />
    <x-field name="phone" label="Phone number" type="tel" required autocomplete="tel" placeholder="07XX XXX XXX" />
    <x-field name="password" label="Password" type="password" required autocomplete="new-password" hint="At least 8 characters, with letters and numbers." />
    <x-field name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />
    <button class="btn btn-primary w-full">Create account</button>
    <p class="text-xs text-muted">We will email you a link to activate your account. We collect only what we need to manage your account.</p>
</form>
@endsection

@section('below')
<p class="mt-6 text-center text-sm text-muted">Already have an account? <a href="{{ route('login') }}" class="font-semibold text-brand hover:underline">Sign in</a></p>
@endsection
