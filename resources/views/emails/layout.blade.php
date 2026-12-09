{{--
    Branded LinCare email layout. Table-based with inline styles for Gmail/Outlook.
    The logo is embedded (CID) so it shows even when the site is not publicly reachable.
--}}
@php
    $logoSrc = isset($message) ? $message->embed(public_path(config('brand.logo'))) : asset(config('brand.logo'));
    $blue = '#0500FE'; $red = '#E80909'; $deep = '#08085A'; $light = '#F4F5FB'; $muted = '#5B5F77';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light only">
    <title>{{ $title ?? config('brand.shop_name') }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $light }};font-family:'DM Sans',Segoe UI,Helvetica,Arial,sans-serif;color:{{ $deep }};">
    @isset($preheader)
        <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preheader }}</div>
    @endisset
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $light }};">
        <tr>
            <td align="center" style="padding:28px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:{{ $width ?? 580 }}px;">
                    {{-- Header with logo --}}
                    <tr>
                        <td align="center" style="padding:8px 0 20px;">
                            <a href="{{ route('shop.home') }}" style="text-decoration:none;">
                                <img src="{{ $logoSrc }}" width="96" height="96" alt="LinCare Supermarket" style="display:block;border:0;width:96px;height:96px;border-radius:14px;background:#fff;">
                            </a>
                        </td>
                    </tr>
                    {{-- Card --}}
                    <tr>
                        <td style="background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 8px 24px -12px rgba(8,8,90,.18);">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr><td style="height:6px;background:{{ $blue }};font-size:0;line-height:0;">&nbsp;</td></tr>
                                <tr>
                                    <td style="padding:36px 36px 30px;font-size:16px;line-height:1.6;color:{{ $deep }};">
                                        @yield('content')
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    {{-- Footer --}}
                    <tr>
                        <td align="center" style="padding:24px 16px 8px;font-size:13px;line-height:1.6;color:{{ $muted }};">
                            <strong style="color:{{ $deep }};">{{ config('brand.shop_name') }}</strong> · {{ config('brand.company') }}<br>
                            @foreach (config('brand.branches') as $branch)
                                {{ $branch['name'] }}: {{ $branch['address'] }} · {{ $branch['phone'] }}<br>
                            @endforeach
                            <a href="{{ route('shop.home') }}" style="color:{{ $blue }};text-decoration:none;font-weight:600;">Visit the supermarket</a>
                            &nbsp;·&nbsp;
                            <a href="{{ route('service-request.create') }}" style="color:{{ $blue }};text-decoration:none;font-weight:600;">Contact us</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
