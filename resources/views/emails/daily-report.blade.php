@php
    $tz = fn ($n) => 'TZS '.number_format((int) $n);
    $s = $r['summary']; $sales = $r['sales']; $d = $r['delivery'];
    $h2 = 'margin:30px 0 10px;font-size:16px;font-weight:800;color:#08085A;border-left:4px solid #E80909;padding-left:10px;';
    $th = 'padding:8px 10px;background:#0A1AA8;color:#ffffff;font-size:12px;font-weight:700;text-align:left;';
    $thr = $th.'text-align:right;';
    $td = 'padding:8px 10px;border-bottom:1px solid #E6E8F0;font-size:13px;color:#08085A;';
    $tdr = $td.'text-align:right;white-space:nowrap;';
    $empty = 'padding:10px;font-size:13px;color:#5B5F77;';
    $cards = [
        ['Verified revenue', $tz($s['verified_revenue']), '#0A1AA8'],
        ['Orders received', number_format($s['orders_received']), '#08085A'],
        ['Customers who ordered', number_format($s['customers']), '#08085A'],
        ['Payments verified', number_format($s['payments_verified']).' of '.number_format($s['payments_submitted']), '#0F7A3D'],
        ['Awaiting payment', $tz($s['outstanding_amount']).' ('.$s['outstanding_orders'].')', '#9A5B00'],
        ['Needs attention', number_format($s['needs_confirmation'] + $s['flagged'] + $d['awaiting_rider']), '#E80909'],
    ];
@endphp
@extends('emails.layout', ['title' => 'Daily Business Report', 'preheader' => 'Verified revenue '.$tz($s['verified_revenue']).' · '.$s['orders_received'].' orders · '.$dateLabel, 'width' => 680])

@section('content')
    <p style="margin:0 0 4px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">Management · Daily report</p>
    <h1 style="margin:0;font-size:24px;line-height:1.25;color:#08085A;">Daily Business Report</h1>
    <p style="margin:4px 0 0;font-size:14px;color:#5B5F77;">{{ $dateLabel }} · business day in East Africa Time ({{ $r['timezone'] }})</p>

    {{-- Summary cards (2 per row works on mobile and desktop) --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px;">
        @foreach (array_chunk($cards, 2) as $row)
            <tr>
                @foreach ($row as [$label, $value, $color])
                    <td width="50%" style="padding:5px;">
                        <div style="border:1px solid #E6E8F0;border-radius:12px;padding:12px 14px;background:#ffffff;">
                            <div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#5B5F77;">{{ $label }}</div>
                            <div style="margin-top:4px;font-size:19px;font-weight:800;color:{{ $color }};">{{ $value }}</div>
                        </div>
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>

    {{-- Insights --}}
    <div style="margin-top:18px;padding:14px 16px;border-radius:12px;background:#EEF0FF;">
        <div style="font-size:13px;font-weight:800;color:#0A1AA8;margin-bottom:6px;">Daily business insights</div>
        <ul style="margin:0;padding-left:18px;font-size:13px;line-height:1.7;color:#08085A;">
            @foreach ($r['insights'] as $line)<li>{{ $line }}</li>@endforeach
        </ul>
    </div>

    {{-- A. Business performance --}}
    <h2 style="{{ $h2 }}">Business performance</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        @foreach ([
            ['Orders received (placed today)', number_format($s['orders_received']).' · value '.$tz($s['orders_value'])],
            ['Orders confirmed by Customer Care', number_format($s['orders_confirmed'])],
            ['Orders delivered', number_format($s['orders_delivered'])],
            ['Orders completed', number_format($s['orders_completed'])],
            ['Orders cancelled', number_format($s['orders_cancelled'])],
            ['Open orders (all days, at report time)', number_format($s['orders_open_now'])],
            ['Customers who ordered', number_format($s['customers'])],
            ['Payment attempts started', number_format($s['payments_submitted']).' · '.$tz($s['payments_submitted_amount'])],
            ['Payments verified by ClickPesa', number_format($s['payments_verified']).' · '.$tz($s['verified_revenue'])],
            ['Payments failed / rejected', number_format($s['payments_failed']).' · '.$tz($s['payments_failed_amount'])],
            ['Payments still pending at ClickPesa', number_format($s['payments_pending']).' · '.$tz($s['payments_pending_amount'])],
            ['Outstanding (orders awaiting payment)', number_format($s['outstanding_orders']).' · '.$tz($s['outstanding_amount'])],
        ] as [$k, $v])
            <tr><td style="{{ $td }}color:#5B5F77;">{{ $k }}</td><td style="{{ $tdr }}font-weight:700;">{{ $v }}</td></tr>
        @endforeach
    </table>

    {{-- B. Sales --}}
    <h2 style="{{ $h2 }}">Sales performance</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><td style="{{ $td }}color:#5B5F77;">Gross order value (all orders placed, paid or not)</td><td style="{{ $tdr }}">{{ $tz($sales['gross_order_value']) }}</td></tr>
        <tr><td style="{{ $td }}color:#5B5F77;">Verified sales (ClickPesa-confirmed payments)</td><td style="{{ $tdr }}font-weight:700;">{{ $tz($sales['verified_sales']) }}</td></tr>
        <tr><td style="{{ $td }}color:#5B5F77;">&nbsp;&nbsp;of which products</td><td style="{{ $tdr }}">{{ $tz($sales['verified_product_sales']) }}</td></tr>
        <tr><td style="{{ $td }}color:#5B5F77;">&nbsp;&nbsp;of which delivery fees collected</td><td style="{{ $tdr }}">{{ $tz($sales['delivery_fees']) }}</td></tr>
        <tr><td style="{{ $td }}color:#5B5F77;">Discounts</td><td style="{{ $tdr }}color:#5B5F77;">Not tracked</td></tr>
        <tr><td style="{{ $td }}color:#5B5F77;">Refunds completed ({{ $sales['refund_count'] }})</td><td style="{{ $tdr }}color:#E80909;">− {{ $tz($sales['refunds']) }}</td></tr>
        <tr><td style="{{ $td }}font-weight:800;">Net revenue</td><td style="{{ $tdr }}font-weight:800;color:#0A1AA8;">{{ $tz($sales['net_revenue']) }}</td></tr>
    </table>
    <p style="margin:6px 0 0;font-size:11px;color:#5B5F77;">Verified revenue counts only payments ClickPesa confirmed today. Pending and failed payments are never included.</p>

    {{-- C. Payments --}}
    <h2 style="{{ $h2 }}">Payment summary</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-radius:8px;overflow:hidden;">
        <tr><th style="{{ $th }}">Method</th><th style="{{ $thr }}">Txns</th><th style="{{ $thr }}">Started</th><th style="{{ $thr }}">Verified</th><th style="{{ $thr }}">Failed</th><th style="{{ $thr }}">Pending</th></tr>
        @forelse ($r['payment_methods'] as $m)
            <tr><td style="{{ $td }}">{{ $m['method'] }}</td><td style="{{ $tdr }}">{{ $m['transactions'] }}</td><td style="{{ $tdr }}">{{ number_format($m['submitted']) }}</td>
                <td style="{{ $tdr }}color:#0F7A3D;font-weight:700;">{{ number_format($m['verified']) }}</td><td style="{{ $tdr }}color:#E80909;">{{ number_format($m['rejected']) }}</td><td style="{{ $tdr }}">{{ number_format($m['pending']) }}</td></tr>
        @empty
            <tr><td colspan="6" style="{{ $empty }}">No payment activity today.</td></tr>
        @endforelse
    </table>

    {{-- D. Orders --}}
    <h2 style="{{ $h2 }}">Order status breakdown <span style="font-weight:500;font-size:12px;color:#5B5F77;">(today's orders, current status)</span></h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        @foreach ($r['order_statuses'] as $st)
            <tr><td style="{{ $td }}">{{ $st['label'] }}</td><td style="{{ $tdr }}font-weight:700;">{{ $st['count'] }}</td></tr>
        @endforeach
    </table>

    {{-- E. Delivery --}}
    <h2 style="{{ $h2 }}">Delivery performance</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><td style="{{ $td }}color:#5B5F77;">Orders assigned to riders today</td><td style="{{ $tdr }}">{{ $d['assigned'] }}</td></tr>
        <tr><td style="{{ $td }}color:#5B5F77;">Deliveries completed today</td><td style="{{ $tdr }}">{{ $d['delivered'] }}</td></tr>
        <tr><td style="{{ $td }}color:#5B5F77;">Deliveries pending (assigned, not delivered)</td><td style="{{ $tdr }}">{{ $d['pending'] }}</td></tr>
        <tr><td style="{{ $td }}color:#5B5F77;">Failed delivery attempts (returned to store)</td><td style="{{ $tdr }}">{{ $d['failed_attempts'] }}</td></tr>
        <tr><td style="{{ $td }}color:#5B5F77;">Confirmed orders awaiting a rider</td><td style="{{ $tdr }}{{ $d['awaiting_rider'] ? 'color:#E80909;font-weight:700;' : '' }}">{{ $d['awaiting_rider'] }}</td></tr>
    </table>
    @if ($d['riders'])
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;">
            <tr><th style="{{ $th }}">Rider</th><th style="{{ $thr }}">Assigned today</th><th style="{{ $thr }}">Delivered today</th><th style="{{ $thr }}">Open now</th></tr>
            @foreach ($d['riders'] as $rd)
                <tr><td style="{{ $td }}">{{ $rd['rider'] }}</td><td style="{{ $tdr }}">{{ $rd['assigned'] }}</td><td style="{{ $tdr }}">{{ $rd['delivered'] }}</td><td style="{{ $tdr }}">{{ $rd['open'] }}</td></tr>
            @endforeach
        </table>
    @endif

    {{-- F. Top products --}}
    <h2 style="{{ $h2 }}">Top-selling products</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><th style="{{ $th }}">#</th><th style="{{ $th }}">Product</th><th style="{{ $thr }}">Qty sold</th><th style="{{ $thr }}">Sales value</th></tr>
        @forelse ($r['top_products'] as $i => $p)
            <tr><td style="{{ $td }}color:#5B5F77;">{{ $i + 1 }}</td><td style="{{ $td }}">{{ $p['name'] }}</td><td style="{{ $tdr }}">{{ $p['qty'] }}</td><td style="{{ $tdr }}">{{ $tz($p['value']) }}</td></tr>
        @empty
            <tr><td colspan="4" style="{{ $empty }}">No verified sales today.</td></tr>
        @endforelse
    </table>

    {{-- G. Categories --}}
    <h2 style="{{ $h2 }}">Top-performing categories</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><th style="{{ $th }}">Category</th><th style="{{ $thr }}">Items sold</th><th style="{{ $thr }}">Sales value</th><th style="{{ $thr }}">Share</th></tr>
        @forelse ($r['top_categories'] as $c)
            <tr><td style="{{ $td }}">{{ $c['name'] }}</td><td style="{{ $tdr }}">{{ $c['qty'] }}</td><td style="{{ $tdr }}">{{ $tz($c['value']) }}</td><td style="{{ $tdr }}font-weight:700;">{{ $c['share'] }}%</td></tr>
        @empty
            <tr><td colspan="4" style="{{ $empty }}">No verified sales today.</td></tr>
        @endforelse
    </table>

    {{-- H. Low stock --}}
    <h2 style="{{ $h2 }}">Inventory alerts</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><th style="{{ $th }}">Product</th><th style="{{ $thr }}">Available</th><th style="{{ $thr }}">Alert level</th><th style="{{ $thr }}">Status</th></tr>
        @forelse ($r['low_stock'] as $l)
            <tr><td style="{{ $td }}">{{ $l['name'] }}</td><td style="{{ $tdr }}">{{ $l['available'] }}</td><td style="{{ $tdr }}">{{ $l['threshold'] }}</td>
                <td style="{{ $tdr }}font-weight:700;color:{{ $l['available'] <= 0 ? '#E80909' : '#9A5B00' }};">{{ $l['state'] }}</td></tr>
        @empty
            <tr><td colspan="4" style="{{ $empty }}">No products are at or below their low-stock level.</td></tr>
        @endforelse
    </table>

    @include('emails.partials.button', ['url' => $adminUrl, 'label' => 'Open admin dashboard', 'color' => '#0500FE'])
    <p style="margin:0;font-size:11px;color:#5B5F77;">Generated automatically from Lin Care records at {{ \Carbon\CarbonImmutable::parse($r['generated_at'])->format('d M Y H:i') }} EAT. The dashboard link requires a staff sign-in.</p>
@endsection
