{{-- Bulletproof button for email clients (LinCare blue by default). --}}
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:{{ $margin ?? '24px auto' }};">
    <tr>
        <td align="center" bgcolor="{{ $color ?? '#0B2FC9' }}" style="border-radius:12px;">
            <a href="{{ $url }}" target="_blank" rel="noopener" style="display:inline-block;min-width:220px;padding:15px 30px;font-size:16px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:12px;text-align:center;font-family:'DM Sans',Segoe UI,Helvetica,Arial,sans-serif;">{{ $label }}</a>
        </td>
    </tr>
</table>
