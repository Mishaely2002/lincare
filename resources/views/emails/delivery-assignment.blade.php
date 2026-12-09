@php $title = $kind === 'removed' ? 'Delivery assignment updated' : 'New delivery assignment'; @endphp
@extends('emails.layout', ['title' => $title, 'preheader' => $title.' — #'.$order->order_number])

@section('content')
    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">Delivery · Order #{{ $order->order_number }}</p>
    <h1 style="margin:0 0 14px;font-size:22px;line-height:1.25;color:#08085A;">{{ $title }}</h1>
    <p style="margin:0 0 14px;">Hello {{ $riderName }},</p>

    @if ($kind === 'removed')
        <p style="margin:0 0 18px;">Order <strong>#{{ $order->order_number }}</strong> has been <strong>reassigned to another rider</strong>. You no longer need to deliver it, and it has been removed from your delivery dashboard.</p>
        <p style="margin:0 0 18px;">If you already collected the items, please return them to the store and speak to the dispatch team.</p>
        @include('emails.partials.button', ['url' => $url, 'label' => 'Open my deliveries', 'color' => '#0500FE'])
    @else
        <p style="margin:0 0 18px;">{{ $reassigned ? 'An order has been reassigned to you.' : 'A new delivery order has been assigned to you.' }}</p>

        <p style="margin:0 0 6px;font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#0500FE;">Order information</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;line-height:1.7;">
            <tr><td style="color:#5B5F77;width:160px;">Order number</td><td><strong>{{ $order->order_number }}</strong></td></tr>
            <tr><td style="color:#5B5F77;">Customer name</td><td>{{ $order->customer_name }}</td></tr>
            <tr><td style="color:#5B5F77;">Customer phone</td><td>{{ $order->customer_phone }}</td></tr>
            <tr><td style="color:#5B5F77;">Delivery address</td><td>{{ implode(', ', array_filter([$order->house_number, $order->street, $order->ward])) ?: '—' }}@if ($order->landmark)<br><span style="color:#5B5F77;">Landmark: {{ $order->landmark }}</span>@endif</td></tr>
            <tr><td style="color:#5B5F77;">Delivery district</td><td>{{ $order->district ?: '—' }}{{ $order->region ? ', '.$order->region : '' }}</td></tr>
            <tr><td style="color:#5B5F77;">Number of items</td><td>{{ $order->items->sum('quantity') }}</td></tr>
            <tr><td style="color:#5B5F77;">Assigned</td><td>{{ $assignedAt->format('d M Y, H:i') }} (EAT)</td></tr>
            <tr><td style="color:#5B5F77;">Delivery instructions</td><td>{{ $order->delivery_instructions ?: '—' }}</td></tr>
        </table>

        @include('emails.partials.button', ['url' => $orderUrl, 'label' => 'Open delivery', 'color' => '#0500FE'])
        <p style="margin:14px 0 0;font-size:12px;color:#5B5F77;">Sign in to your LinCare rider dashboard to see the order. Ask the customer for their delivery code only when you hand over the items.</p>
    @endif
    <p style="margin:18px 0 0;">Thank you,<br><strong>Lin Care Supermarket</strong></p>
@endsection
