{{--
    Click-to-call button. $tel is a tel:+255… link built from the customer's
    real number (App\Support\Phone); nothing is shown when there is no valid number.
--}}
@if (! empty($tel))
    @php $phoneIcon = isset($message) ? $message->embed(public_path('images/email/call.png')) : asset('images/email/call.png'); @endphp
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:{{ $margin ?? '22px auto 6px' }};">
        <tr>
            <td align="center" bgcolor="#E80909" style="border-radius:12px;">
                <a href="{{ $tel }}" style="display:inline-block;padding:14px 26px;font-size:16px;font-weight:800;color:#ffffff;text-decoration:none;border-radius:12px;letter-spacing:.02em;font-family:'DM Sans',Segoe UI,Helvetica,Arial,sans-serif;">
                    <img src="{{ $phoneIcon }}" width="18" height="18" alt="" style="display:inline-block;border:0;width:18px;height:18px;vertical-align:-3px;margin-right:8px;">{{ $label }}
                </a>
            </td>
        </tr>
        @if (! empty($display))
            <tr><td align="center" style="padding-top:8px;font-size:14px;color:#08085A;"><a href="{{ $tel }}" style="color:#0B2FC9;font-weight:700;text-decoration:none;">{{ $display }}</a></td></tr>
        @endif
    </table>
@endif
