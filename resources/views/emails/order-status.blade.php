@php
    use App\Support\Contact;
    use App\Support\Money;
    $refund = $order->refunds->first();
@endphp
@extends('emails.layout', ['title' => $heading, 'preheader' => $heading.' — order #'.$order->order_number.', total '.Money::format($order->total).'.'])

@section('content')
    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">Order #{{ $order->order_number }}</p>
    <h1 style="margin:0 0 14px;font-size:24px;line-height:1.25;color:#08085A;">{{ $heading }}</h1>
    <p style="margin:0 0 18px;">Hello {{ str($order->customer_name)->before(' ') }}, {{ $body }}</p>

    @if ($otp)
        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 18px;">
            <tr><td style="background:#EEF0FF;border:2px dashed #0500FE;border-radius:12px;padding:14px 22px;text-align:center;">
                <span style="display:block;font-size:12px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#5B5F77;">Delivery code</span>
                <span style="display:block;font-size:30px;font-weight:800;letter-spacing:.3em;color:#08085A;">{{ $otp }}</span>
            </td></tr>
        </table>
        <p style="margin:0 0 18px;font-size:13px;color:#5B5F77;">Do not share this code before you have your items. Our riders never ask for money — your order is already paid.</p>
    @endif

    @if (in_array($event, ['refund_recorded', 'refund_completed'], true) && $refund)
        <p style="margin:0 0 18px;font-size:14px;"><strong>Refund amount:</strong> {{ Money::format($refund->amount) }}
            @if ($refund->provider_reference)<br><strong>Reference:</strong> {{ $refund->provider_reference }}@endif</p>
    @endif

    @if ($event === 'cancelled' && $order->cancel_reason)
        <p style="margin:0 0 18px;font-size:14px;"><strong>Reason:</strong> {{ $order->cancel_reason }}</p>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #E6E8F0;font-size:14px;">
        @foreach ($order->items as $item)
            <tr>
                <td style="padding:8px 0;border-bottom:1px solid #F0F1F6;">{{ $item->quantity }} × {{ $item->display_name }}<br><span style="color:#8A8EA6;">{{ Money::format($item->unit_price) }} each</span></td>
                <td align="right" style="padding:8px 0;border-bottom:1px solid #F0F1F6;white-space:nowrap;">{{ Money::format($item->line_total) }}</td>
            </tr>
        @endforeach
        <tr><td style="padding:8px 0 2px;color:#5B5F77;">Products</td><td align="right" style="padding:8px 0 2px;">{{ Money::format($order->subtotal) }}</td></tr>
        <tr><td style="padding:2px 0;color:#5B5F77;">Delivery</td><td align="right" style="padding:2px 0;">{{ $order->delivery_fee ? Money::format($order->delivery_fee) : 'Free' }}</td></tr>
        <tr><td style="padding:10px 0;font-weight:800;font-size:16px;">Total</td><td align="right" style="padding:10px 0;font-weight:800;font-size:16px;">{{ Money::format($order->total) }}</td></tr>
    </table>

    <p style="margin:14px 0 0;font-size:14px;color:#5B5F77;">
        <strong style="color:#08085A;">Payment:</strong> ClickPesa · {{ $order->paymentLabel() }}<br>
        @if ($order->addressLines())<strong style="color:#08085A;">Deliver to:</strong> {{ implode(' · ', $order->addressLines()) }}<br>@endif
        <strong style="color:#08085A;">Placed:</strong> {{ $order->created_at->format('d M Y, H:i') }}
    </p>

    @if ($order->user_id)
        @include('emails.partials.button', [
            'url' => route('account.orders.show', $order),
            'label' => in_array($event, ['payment_pending', 'payment_failed'], true) ? 'Pay now' : (in_array($event, ['delivered'], true) ? 'Confirm receipt' : 'View your order'),
            'color' => '#0500FE',
        ])
    @endif

    <p style="margin:18px 0 0;font-size:13px;color:#5B5F77;">
        Questions? Quote order <strong>#{{ $order->order_number }}</strong>.
        @if (Contact::phone()) Call <a href="{{ Contact::tel(Contact::phone()) }}" style="color:#0500FE;">{{ Contact::display(Contact::phone()) }}</a>@endif
        @if (Contact::email()) · <a href="mailto:{{ Contact::email() }}" style="color:#0500FE;">{{ Contact::email() }}</a>@endif
    </p>
@endsection
