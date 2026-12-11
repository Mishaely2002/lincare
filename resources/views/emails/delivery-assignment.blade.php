@php $title = $kind === 'removed' ? 'Delivery assignment updated' : 'New delivery assigned'; @endphp
@extends('emails.layout', ['title' => $title, 'preheader' => $title.' — #'.$order->order_number])

@section('content')
    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">Delivery · Order #{{ $order->order_number }}</p>
    <h1 style="margin:0 0 14px;font-size:23px;line-height:1.25;color:#08085A;">{{ $kind === 'removed' ? 'Delivery assignment updated' : 'NEW DELIVERY ASSIGNED' }}</h1>
    <p style="margin:0 0 14px;">Hello {{ $riderName }},</p>

    @if ($kind === 'removed')
        {{-- No customer details for a rider who no longer holds the order. --}}
        <p style="margin:0 0 18px;">Order <strong>#{{ $order->order_number }}</strong> has been <strong>reassigned to another rider</strong>. You no longer need to deliver it, and it has been removed from your delivery dashboard.</p>
        <p style="margin:0 0 18px;">If you already collected the items, please return them to the store and speak to the dispatch team.</p>
        @include('emails.partials.button', ['url' => $url, 'label' => 'Open my deliveries'])
    @else
        <p style="margin:0 0 4px;">{{ $reassigned ? 'An order has been reassigned to you.' : 'A new delivery has been assigned to you.' }} Please call the customer before you set off.</p>

        @include('emails.partials.call', ['tel' => $tel, 'label' => 'CALL CUSTOMER', 'display' => $order->customer_phone])

        @include('emails.partials.rows', ['heading' => 'Rider', 'rows' => [
            ['Rider name', $riderName],
            ['Assignment reference', $assignmentRef],
            ['Assigned', $assignedAt->format('d M Y, H:i').' (EAT)'],
        ]])

        @include('emails.partials.rows', ['heading' => 'Customer', 'rows' => array_values(array_filter([
            ['Full name', $order->customer_name],
            ['Telephone', $order->customer_phone, $tel],
            $location?->alternative_contact_number ? ['Alternative number', $location->alternative_contact_number, $altTel] : null,
            $order->customer_email ? ['Email', $order->customer_email, 'mailto:'.$order->customer_email] : null,
        ]))])

        @include('emails.partials.rows', ['heading' => 'Delivery', 'rows' => array_values(array_filter([
            ['Order reference', $order->order_number],
            ['District', ($location?->district ?: $order->district) ?: '—'],
            ['Ward', ($location?->ward ?: $order->ward) ?: '—'],
            ['Street / area', ($location?->confirmed_address ?: $order->street) ?: '—'],
            ['House / landmark', implode(' · ', array_filter([$order->house_number, $location?->landmark ?: $order->landmark])) ?: '—'],
            ['Confirmed directions', $location?->additional_directions ?: '—'],
            ['Customer instructions', $order->delivery_instructions ?: '—'],
            ['Location status', $location?->statusLabel() ?? 'Awaiting Location Confirmation'],
        ]))])

        @include('emails.partials.rows', ['heading' => 'Order', 'rows' => array_merge(
            $order->items->map(fn ($item) => [$item->display_name, '× '.$item->quantity])->all(),
            [['Delivery notes', $location?->contact_notes ?: '—']],
        )])

        @include('emails.partials.button', ['url' => $orderUrl, 'label' => 'Open my rider dashboard'])
        <p style="margin:10px 0 0;font-size:12px;color:#5B5F77;">The link requires your rider sign-in. Paid online — do not collect any money. Ask the customer for their delivery code only when you hand over the items.</p>
    @endif
    <p style="margin:18px 0 0;">Thank you,<br><strong>LinCare Supermarket</strong></p>
@endsection
