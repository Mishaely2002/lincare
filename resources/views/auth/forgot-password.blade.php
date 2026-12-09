@extends('auth.layout')

@section('title', 'Reset your password')
@section('heading', 'Forgot your password?')
@section('subheading', 'Enter your email and we’ll send you a reset link.')

@section('form')
<form method="POST" action="{{ route('password.email') }}" class="space-y-4" novalidate>
    @csrf
    <x-field name="email" label="Email" type="email" required autocomplete="email" autofocus />
    <button class="btn btn-primary w-full">Send reset link</button>
</form>
@endsection

@section('below')
<p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="font-semibold text-brand hover:underline">Back to sign in</a></p>
@endsection
