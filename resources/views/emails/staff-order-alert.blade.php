@php use App\Support\Money; $tel = \App\Support\Phone::tel($order->customer_phone); $phoneLink = fn () => $tel ? '<a href="'.e($tel).'" style="color:#0B2FC9;font-weight:700;text-decoration:none;">'.e($order->customer_phone).'</a>' : e($order->customer_phone); @endphp
@extends('emails.layout', ['title' => $title, 'preheader' => $title.' — #'.$order->order_number])

@section('content')
    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">Internal · Order #{{ $order->order_number }}</p>
    <h1 style="margin:0 0 14px;font-size:22px;line-height:1.25;color:#08085A;">{{ $title }}</h1>

    @if ($event === 'paid_order_needs_confirmation')
        <p style="margin:0 0 14px;">Hello Customer Care Team,</p>
        <p style="margin:0 0 18px;">A customer has paid for an order. ClickPesa has <strong>already verified</strong> this payment with our merchant account. Please review the order and confirm it in the admin dashboard.</p>

        <p style="margin:0 0 6px;font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#0500FE;">Payment details</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;line-height:1.7;margin-bottom:18px;">
            <tr><td style="color:#5B5F77;width:170px;">Customer name</td><td>{{ $order->customer_name }}</td></tr>
            <tr><td style="color:#5B5F77;">Customer phone</td><td>{!! $phoneLink() !!}</td></tr>
            @if ($order->customer_email)<tr><td style="color:#5B5F77;">Customer email</td><td><a href="mailto:{{ $order->customer_email }}" style="color:#0B2FC9;text-decoration:none;">{{ $order->customer_email }}</a></td></tr>@endif
            <tr><td style="color:#5B5F77;">Order number</td><td><strong>{{ $order->order_number }}</strong></td></tr>
            <tr><td style="color:#5B5F77;">Amount paid</td><td><strong>TZS {{ number_format((int) ($payment?->collected_amount ?? $payment?->amount ?? $order->total)) }}</strong></td></tr>
            <tr><td style="color:#5B5F77;">Payment method</td><td>ClickPesa{{ $payment?->channel ? ' · '.$payment->channel : '' }}</td></tr>
            <tr><td style="color:#5B5F77;">Transaction reference</td><td>{{ $payment?->reference ?? '—' }}@if ($payment?->provider_payment_id) <span style="color:#5B5F77;">(ClickPesa ID {{ $payment->provider_payment_id }})</span>@endif</td></tr>
            @php $at = $payment?->verified_at ?? $order->paid_at; @endphp
            <tr><td style="color:#5B5F77;">Payment date</td><td>{{ $at?->timezone(config('notifications.report_timezone'))->format('d M Y') ?? '—' }}</td></tr>
            <tr><td style="color:#5B5F77;">Payment time</td><td>{{ $at?->timezone(config('notifications.report_timezone'))->format('H:i') ?? '—' }} (EAT)</td></tr>
        </table>
        <p style="margin:0 0 18px;padding:12px 14px;border-radius:10px;background:#EEF0FF;font-size:14px;">
            <strong>Payment status:</strong> Verified by ClickPesa<br>
            <strong>Order status:</strong> {{ $order->statusLabel() }} — waiting for Customer Care confirmation
        </p>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;line-height:1.6;">
        @if ($event !== 'paid_order_needs_confirmation')
            <tr><td style="color:#5B5F77;width:140px;">Status</td><td>{{ $order->statusLabel() }} · payment {{ $order->paymentLabel() }}</td></tr>
            <tr><td style="color:#5B5F77;">Customer</td><td>{{ $order->customer_name }} · {!! $phoneLink() !!}</td></tr>
        @endif
        <tr><td style="color:#5B5F77;width:140px;">Deliver to</td><td>{{ implode(' · ', $order->addressLines()) ?: '—' }}</td></tr>
        <tr><td style="color:#5B5F77;">Location</td><td>{{ $order->locationConfirmation?->statusLabel() ?? 'Awaiting Location Confirmation' }}</td></tr>
        @if ($order->delivery_instructions)<tr><td style="color:#5B5F77;">Instructions</td><td>{{ $order->delivery_instructions }}</td></tr>@endif
        <tr><td style="color:#5B5F77;">Order total</td><td><strong>{{ Money::format($order->total) }}</strong> ({{ $order->items->sum('quantity') }} items)</td></tr>
        @if ($order->flag_reason)<tr><td style="color:#5B5F77;">Issue</td><td style="color:#E80909;">{{ $order->flag_reason }}</td></tr>@endif
        @if ($order->cancel_reason)<tr><td style="color:#5B5F77;">Cancel reason</td><td>{{ $order->cancel_reason }}</td></tr>@endif
        @if ($order->rider)<tr><td style="color:#5B5F77;">Rider</td><td>{{ $order->rider->name }}</td></tr>@endif
    </table>

    @include('emails.partials.call', ['tel' => $tel, 'label' => $order->locationConfirmed() ? 'CALL CUSTOMER' : 'CALL CUSTOMER TO CONFIRM LOCATION', 'display' => $order->customer_phone])
    @include('emails.partials.button', ['url' => $url, 'label' => $event === 'paid_order_needs_confirmation' ? 'Review order in admin' : 'Open order', 'color' => '#0B2FC9'])
    <p style="margin:14px 0 0;font-size:12px;color:#5B5F77;">The link opens the LinCare admin dashboard and requires a staff sign-in. Thank you — Lin Care Supermarket System.</p>
@endsection
