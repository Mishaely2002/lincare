@extends('auth.layout')

@section('title', 'Activate your account')
@section('heading', 'Check your email')
@section('subheading', 'One last step: activate your account from the link we emailed you.')

@section('form')
<div class="space-y-4 text-[15px]">
    <div class="flex gap-3 rounded-xl bg-brand-50 p-4 text-deep">
        <x-lc-icon name="mail" class="mt-0.5 size-5 shrink-0 text-brand" />
        <div>
            @if ($email)
                <p>We sent an activation link to <strong style="overflow-wrap:anywhere">{{ $email }}</strong>.</p>
            @else
                <p>We sent an activation link to the email address you registered with.</p>
            @endif
            <p class="mt-1 text-sm text-muted">Open the email and press <strong>Activate my account</strong>, then sign in. The link works for {{ \App\Models\User::activationLinkHours() }} hours.</p>
        </div>
    </div>
    <p class="text-sm text-muted">Can’t find it? Check your Spam or Promotions folder, or send a new link:</p>
    <form method="POST" action="{{ route('verification.send') }}" class="space-y-3" novalidate>
        @csrf
        <x-field name="email" label="Email" type="email" required autocomplete="email" :value="old('email', $email)" />
        <button class="btn btn-outline w-full">Resend activation link</button>
    </form>
</div>
@endsection

@section('below')
<p class="mt-6 text-center text-sm text-muted">Already activated? <a href="{{ route('login') }}" class="font-semibold text-brand hover:underline">Sign in</a></p>
@endsection
