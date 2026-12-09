@extends('emails.layout', ['title' => 'Test email', 'preheader' => 'Lin Care email notifications are working'])

@section('content')
    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">Email notifications</p>
    <h1 style="margin:0 0 14px;font-size:22px;line-height:1.25;color:#08085A;">Your email setup works</h1>
    <p style="margin:0 0 12px;">This test was requested by {{ $requestedBy }} from the Lin Care admin dashboard and was delivered through the queue at {{ $sentAt->format('d M Y, H:i') }} (EAT).</p>
    <p style="margin:0;">If you received it, the mail server and the queue worker are running correctly.</p>
@endsection
