@extends('emails.layout', ['title' => 'Activate your account', 'preheader' => 'One click to activate your LinCare account. The link works for '.$hours.' hours.'])

@section('content')
    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">Activate your account</p>
    <h1 style="margin:0 0 18px;font-size:26px;line-height:1.2;color:#08085A;">Karibu, {{ $name }}!</h1>
    <p style="margin:0 0 12px;">Thank you for creating your <strong>LinCare Supermarket</strong> account (<strong>{{ $email }}</strong>).</p>
    <p style="margin:0;">Please confirm this is your email address to activate the account. You can sign in as soon as it is activated.</p>

    @include('emails.partials.button', ['url' => $url, 'label' => 'Activate my account', 'color' => '#0500FE'])

    <p style="margin:0 0 12px;font-size:14px;color:#5B5F77;">This link works for <strong>{{ $hours }} hours</strong>. If it expires, simply try to sign in and we will send you a new one.</p>
    <p style="margin:0 0 20px;font-size:14px;color:#5B5F77;">Didn’t create this account? You can ignore this email — the account stays inactive.</p>

    <p style="margin:0;font-size:12px;line-height:1.5;color:#8A8EA6;word-break:break-all;">Button not working? Copy this link into your browser:<br>
        <a href="{{ $url }}" style="color:#0500FE;">{{ $url }}</a></p>
@endsection
