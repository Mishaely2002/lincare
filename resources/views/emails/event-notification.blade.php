{{-- Generic notification-engine email. $m comes from App\Services\Notifications\MessageBuilder. --}}
@extends('emails.layout', ['title' => $m['title'], 'preheader' => $m['summary']])

@section('content')
    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#E80909;">{{ $m['eyebrow'] }}</p>
    <h1 style="margin:0 0 14px;font-size:23px;line-height:1.25;color:#08085A;">{{ $m['title'] }}</h1>
    @if ($m['greeting'])<p style="margin:0 0 12px;">{{ $m['greeting'] }}</p>@endif
    <p style="margin:0 0 6px;">{{ $m['intro'] }}</p>

    @if ($m['call'])
        @include('emails.partials.call', ['tel' => $m['call']['tel'], 'label' => mb_strtoupper($m['call']['label']), 'display' => $m['call']['display']])
    @endif

    @foreach ($m['sections'] as $section)
        @if (count($section['rows']))
            @include('emails.partials.rows', $section)
        @endif
    @endforeach

    @if ($m['action'])
        @include('emails.partials.button', ['url' => $m['action']['url'], 'label' => $m['action']['label']])
    @endif
    @if ($m['note'])
        <p style="margin:10px 0 0;font-size:12px;color:#5B5F77;">{{ $m['note'] }}</p>
    @endif
    <p style="margin:18px 0 0;">Thank you,<br><strong>LinCare Supermarket</strong></p>
@endsection
