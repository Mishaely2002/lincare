@extends('emails.layout', ['title' => 'Reset your password', 'preheader' => 'Use this link to choose a new password. It expires in '.$expires.' minutes.'])

@section('content')
    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">Password reset</p>
    <h1 style="margin:0 0 18px;font-size:26px;line-height:1.2;color:#08085A;">Habari {{ $name }},</h1>
    <p style="margin:0 0 12px;">We received a request to reset the password for your LinCare account (<strong>{{ $email }}</strong>).</p>
    <p style="margin:0;">Click the button below to choose a new password:</p>

    @include('emails.partials.button', ['url' => $url, 'label' => 'Reset my password', 'color' => '#0500FE'])

    <p style="margin:0 0 12px;font-size:14px;color:#5B5F77;">This link expires in <strong>{{ $expires }} minutes</strong> and can be used once.</p>
    <p style="margin:0 0 20px;font-size:14px;color:#5B5F77;">If you did not ask to reset your password, you can ignore this email — your password will not change.</p>

    <p style="margin:0;font-size:12px;line-height:1.5;color:#8A8EA6;word-break:break-all;">Button not working? Copy this link into your browser:<br>
        <a href="{{ $url }}" style="color:#0500FE;">{{ $url }}</a></p>
@endsection
