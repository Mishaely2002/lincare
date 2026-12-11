{{--
    Branded LinCare Supermarket email layout (all notification emails).
    Design: logo header with blue/red wave → blue bell bar → light-blue message
    panel → cart illustration → red/blue divider → blue wave footer with
    click-to-call / email / website icons.
    Table-based with inline styles for Gmail/Outlook. Every image is embedded
    (CID), so it shows even when the site is not publicly reachable; artwork is
    PNG because email clients do not display SVG.
--}}
@php
    $img = fn (string $file) => isset($message) ? $message->embed(public_path($file)) : asset($file);
    $art = fn (string $name) => $img('images/email/'.$name.'.png');
    // Padding-trimmed copy of the client logo (same artwork, not recoloured) — as in the admin panel.
    $logoSrc = $img('images/logo-wide.png');
    $blue = '#0B2FC9'; $red = '#E80909'; $deep = '#08085A'; $page = '#E9EEFB'; $panel = '#EEF3FF'; $muted = '#5B5F77';
    $w = $width ?? 600;
    $carePhone = \App\Support\Contact::phone();
    $careEmail = \App\Support\Contact::email();
    $careTel = \App\Support\Phone::tel($carePhone);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light only">
    <meta name="format-detection" content="telephone=no">
    <title>{{ $title ?? config('brand.shop_name') }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $page }};font-family:'DM Sans',Segoe UI,Helvetica,Arial,sans-serif;color:{{ $deep }};">
    @isset($preheader)
        <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preheader }}</div>
    @endisset
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $page }};">
        <tr>
            <td align="center" style="padding:24px 10px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:{{ $w }}px;background:#ffffff;border-radius:20px;overflow:hidden;box-shadow:0 12px 32px -16px rgba(8,8,90,.35);">
                    {{-- Header: logo + cart watermark --}}
                    <tr>
                        <td style="background:#F4F7FF;padding:20px 26px 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td valign="middle">
                                        <a href="{{ route('shop.home') }}" style="text-decoration:none;">
                                            <img src="{{ $logoSrc }}" width="191" height="55" alt="LinCare Supermarket" style="display:block;border:0;width:191px;height:55px;">
                                        </a>
                                    </td>
                                    <td align="right" valign="top">
                                        <img src="{{ $art('cart-corner') }}" width="120" height="80" alt="" style="display:block;border:0;width:120px;height:80px;">
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr><td style="font-size:0;line-height:0;"><img src="{{ $art('header-wave') }}" width="{{ $w }}" alt="" style="display:block;border:0;width:100%;height:auto;"></td></tr>

                    {{-- Blue bell bar --}}
                    <tr>
                        <td style="padding:6px 22px 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td align="center" bgcolor="{{ $blue }}" style="background:{{ $blue }};border-radius:16px;padding:14px 8px;font-size:0;line-height:0;">
                                        <img src="{{ $art('bell-bar') }}" width="520" alt="" style="display:block;border:0;width:100%;max-width:520px;height:auto;margin:0 auto;">
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Message panel --}}
                    <tr>
                        <td style="padding:16px 22px 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td bgcolor="{{ $panel }}" style="background:{{ $panel }};border-radius:16px;padding:28px 26px 24px;font-size:16px;line-height:1.6;color:{{ $deep }};">
                                        @yield('content')
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Illustration + divider --}}
                    <tr>
                        <td align="center" style="padding:14px 22px 0;font-size:0;line-height:0;">
                            <img src="{{ $art('cart') }}" width="190" height="88" alt="" style="display:block;border:0;width:190px;height:88px;margin:0 auto;">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:12px 22px 6px;font-size:0;line-height:0;">
                            <img src="{{ $art('divider') }}" width="556" alt="" style="display:block;border:0;width:100%;height:auto;">
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr><td style="font-size:0;line-height:0;"><img src="{{ $art('footer-wave') }}" width="{{ $w }}" alt="" style="display:block;border:0;width:100%;height:auto;"></td></tr>
                    <tr>
                        <td bgcolor="{{ $blue }}" style="background:{{ $blue }};padding:4px 26px 26px;color:#ffffff;">
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    @if ($careTel)
                                        <td style="padding-right:16px;">
                                            <a href="{{ $careTel }}" title="Call Customer Care" style="text-decoration:none;"><img src="{{ $art('icon-phone') }}" width="44" height="44" alt="Call" style="display:block;border:0;width:44px;height:44px;"></a>
                                        </td>
                                        <td style="padding-right:16px;"><div style="width:1px;height:34px;background:rgba(255,255,255,.55);"></div></td>
                                    @endif
                                    @if ($careEmail)
                                        <td style="padding-right:16px;">
                                            <a href="mailto:{{ $careEmail }}" title="Email Customer Care" style="text-decoration:none;"><img src="{{ $art('icon-mail') }}" width="44" height="44" alt="Email" style="display:block;border:0;width:44px;height:44px;"></a>
                                        </td>
                                        <td style="padding-right:16px;"><div style="width:1px;height:34px;background:rgba(255,255,255,.55);"></div></td>
                                    @endif
                                    <td>
                                        <a href="{{ route('shop.home') }}" title="LinCare Supermarket website" style="text-decoration:none;"><img src="{{ $art('icon-web') }}" width="44" height="44" alt="Website" style="display:block;border:0;width:44px;height:44px;"></a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:16px 0 0;font-size:13px;line-height:1.7;color:#ffffff;">
                                <strong>{{ config('brand.shop_name') }}</strong> · {{ config('brand.company') }}<br>
                                @if ($careTel)Customer Care: <a href="{{ $careTel }}" style="color:#ffffff;font-weight:700;text-decoration:none;">{{ \App\Support\Phone::display($carePhone) }}</a>@endif
                                @if ($careTel && $careEmail) · @endif
                                @if ($careEmail)<a href="mailto:{{ $careEmail }}" style="color:#ffffff;text-decoration:none;">{{ $careEmail }}</a>@endif
                            </p>
                            <p style="margin:8px 0 0;font-size:12px;line-height:1.6;color:#C9D4FF;">
                                @foreach (config('brand.branches') as $branch)
                                    {{ $branch['name'] }}: {{ $branch['address'] }}@if (! empty($branch['phone'])) · <a href="{{ \App\Support\Phone::tel($branch['phone']) }}" style="color:#C9D4FF;text-decoration:none;">{{ $branch['phone'] }}</a>@endif<br>
                                @endforeach
                                <a href="{{ route('shop.home') }}" style="color:#ffffff;text-decoration:underline;">Visit the supermarket</a>
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
