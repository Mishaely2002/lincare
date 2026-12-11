{{-- A titled block of label/value rows. A third element makes the value a link (tel:, mailto:, https:). --}}
<p style="margin:20px 0 6px;font-size:12px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#0B2FC9;">{{ $heading }}</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;line-height:1.6;background:#ffffff;border-radius:12px;">
    @foreach ($rows as $row)
        <tr>
            @if ($row[0] !== '')
                <td valign="top" style="padding:7px 12px;color:#5B5F77;width:150px;border-bottom:1px solid #EEF1FB;">{{ $row[0] }}</td>
            @endif
            <td valign="top" @if ($row[0] === '') colspan="2" @endif style="padding:7px 12px;color:#08085A;border-bottom:1px solid #EEF1FB;">
                @if (! empty($row[2]))
                    <a href="{{ $row[2] }}" style="color:#0B2FC9;font-weight:700;text-decoration:none;">{{ $row[1] }}</a>
                @else
                    {!! nl2br(e($row[1])) !!}
                @endif
            </td>
        </tr>
    @endforeach
</table>
