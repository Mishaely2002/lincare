@extends('emails.layout', ['title' => 'Karibu LinCare Supermarket', 'preheader' => 'Thank you for opening your LinCare account.'])

@section('content')
    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">Karibu sana</p>
    <h1 style="margin:0 0 18px;font-size:26px;line-height:1.2;color:#08085A;">Asante, {{ $name }}!</h1>
    <p style="margin:0 0 12px;">Thank you for opening your <strong>LinCare Supermarket</strong> account. We’re glad to have you with us.</p>
    <p style="margin:0 0 8px;">With your account you can:</p>
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 4px;">
        @foreach ([
            'Search in English or Swahili — mchele, sukari, mafuta ya kupikia…',
            'Keep your cart and save favourites to your wishlist',
        ] as $item)
            <tr>
                <td valign="top" style="padding:4px 10px 4px 0;color:#0500FE;font-weight:700;">✓</td>
                <td style="padding:4px 0;font-size:15px;">{{ $item }}</td>
            </tr>
        @endforeach
    </table>

    @include('emails.partials.button', ['url' => route('shop.home'), 'label' => 'Start shopping', 'color' => '#E80909'])

    <p style="margin:0 0 6px;font-size:14px;color:#5B5F77;">Your sign-in email: <strong style="color:#08085A;">{{ $email }}</strong></p>
    <p style="margin:0;font-size:14px;color:#5B5F77;">Didn’t create this account? Please <a href="{{ route('service-request.create', ['service' => 'general']) }}" style="color:#0500FE;">let us know</a>.</p>
@endsection
