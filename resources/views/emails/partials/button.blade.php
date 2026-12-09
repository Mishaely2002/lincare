{{-- Bulletproof button for email clients. --}}
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:26px 0;">
    <tr>
        <td align="center" bgcolor="{{ $color ?? '#E80909' }}" style="border-radius:10px;">
            <a href="{{ $url }}" target="_blank" style="display:inline-block;padding:14px 28px;font-size:16px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:10px;font-family:'DM Sans',Segoe UI,Helvetica,Arial,sans-serif;">{{ $label }}</a>
        </td>
    </tr>
</table>
