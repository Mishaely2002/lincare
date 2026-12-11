@extends('auth.layout')

@section('title', 'Sign in')
@section('heading', 'Sign in')
@section('subheading', 'Welcome back to LinCare Supermarket.')

@section('form')
<form method="POST" action="{{ route('login') }}" class="space-y-4" novalidate>
    @csrf
    <x-field name="email" label="Email" type="email" required autocomplete="email" autofocus />
    <x-field name="password" label="Password" type="password" required autocomplete="current-password" />
    <div class="flex items-center justify-between text-sm">
        <label class="flex items-center gap-2"><input type="checkbox" name="remember" value="1" class="size-4 accent-[#0500FE]"> Keep me signed in</label>
        <a href="{{ route('password.request') }}" class="font-semibold text-brand hover:underline">Forgot password?</a>
    </div>
    <button class="btn btn-primary w-full">Sign in</button>
</form>
@if (session('activation_email'))
    <form method="POST" action="{{ route('verification.send') }}" class="mt-4 rounded-xl bg-brand-50 p-4 text-sm text-deep" novalidate>
        @csrf
        <input type="hidden" name="email" value="{{ session('activation_email') }}">
        <p>Didn’t get the activation email? Check your Spam folder, or get a new link.</p>
        <button class="btn btn-outline mt-3 w-full">Resend activation link</button>
    </form>
@endif
@endsection

@section('below')
<p class="mt-6 text-center text-sm text-muted">New to LinCare? <a href="{{ route('register') }}" class="font-semibold text-brand hover:underline">Create an account</a></p>
<p class="mt-2 text-center text-xs text-muted">Staff? Use the <a href="{{ url('/admin/login') }}" class="underline">admin sign-in</a>.</p>
@endsection
