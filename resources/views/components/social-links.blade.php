{{-- Brand social icons. Only profiles configured in .env (BRAND_*_URL) or the support WhatsApp number are shown. --}}
@props(['size' => 'size-11', 'ring' => false])
@php
    $links = collect(config('brand.social', []))->filter()->all();
    if ($wa = \App\Support\Contact::whatsapp('Hello Lin Care Home')) {
        $links['whatsapp'] = $wa;
    }
    $styles = [
        'facebook' => ['Facebook', 'bg-[#1877F2]'],
        'x' => ['X (Twitter)', 'bg-black'],
        'instagram' => ['Instagram', 'bg-[radial-gradient(circle_at_30%_107%,#fdf497_0%,#fd5949_45%,#d6249f_60%,#285AEB_90%)]'],
        'youtube' => ['YouTube', 'bg-[#FF0000]'],
        'whatsapp' => ['WhatsApp', 'bg-[#25D366]'],
    ];
@endphp
@if ($links)
    <ul {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-3']) }}>
        @foreach ($styles as $key => [$label, $bg])
            @continue(empty($links[$key]))
            <li>
                <a href="{{ $links[$key] }}" target="_blank" rel="noopener" aria-label="{{ $label }}" title="{{ $label }}"
                   class="flex {{ $size }} items-center justify-center rounded-full {{ $bg }} text-white shadow-md transition hover:-translate-y-0.5 hover:shadow-lg {{ $ring ? 'ring-2 ring-white/20' : '' }}">
                    @switch($key)
                        @case('facebook')
                            <svg viewBox="0 0 24 24" class="size-1/2" fill="currentColor" aria-hidden="true"><path d="M14 8.5V6.8c0-.8.5-1 1-1h2.2V2.2h-3c-3.3 0-4 2.4-4 4v2.3H8v3.6h2.2V22H14v-9.9h2.9l.4-3.6H14z"/></svg>
                            @break
                        @case('x')
                            <svg viewBox="0 0 24 24" class="size-[45%]" fill="currentColor" aria-hidden="true"><path d="M17.75 3h3.07l-6.7 7.66L22 21h-6.17l-4.83-6.32L5.47 21H2.4l7.17-8.2L2 3h6.33l4.37 5.77L17.75 3zm-1.08 16.2h1.7L7.4 4.73H5.58L16.67 19.2z"/></svg>
                            @break
                        @case('instagram')
                            <svg viewBox="0 0 24 24" class="size-1/2" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>
                            @break
                        @case('youtube')
                            <svg viewBox="0 0 24 24" class="size-1/2" fill="currentColor" aria-hidden="true"><path d="M21.6 7.2a2.5 2.5 0 0 0-1.8-1.8C18.2 5 12 5 12 5s-6.2 0-7.8.4A2.5 2.5 0 0 0 2.4 7.2 26 26 0 0 0 2 12a26 26 0 0 0 .4 4.8 2.5 2.5 0 0 0 1.8 1.8C5.8 19 12 19 12 19s6.2 0 7.8-.4a2.5 2.5 0 0 0 1.8-1.8A26 26 0 0 0 22 12a26 26 0 0 0-.4-4.8zM10 15V9l5.2 3L10 15z"/></svg>
                            @break
                        @case('whatsapp')
                            <svg viewBox="0 0 24 24" class="size-1/2" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.15l-.3-.18-3 .78.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.25-.12-1.47-.72-1.7-.8-.23-.09-.4-.13-.56.12-.17.25-.64.8-.79.97-.14.16-.29.18-.54.06a6.7 6.7 0 0 1-3.35-2.93c-.25-.44.25-.4.72-1.34.08-.16.04-.3-.02-.42-.06-.12-.56-1.35-.77-1.85-.2-.48-.41-.42-.56-.43h-.48a.92.92 0 0 0-.67.31c-.23.25-.88.86-.88 2.1s.9 2.44 1.03 2.6c.12.17 1.77 2.7 4.3 3.79 1.6.69 2.22.75 3.02.63.49-.07 1.47-.6 1.68-1.18.2-.58.2-1.08.14-1.18-.06-.11-.23-.17-.48-.29z"/></svg>
                            @break
                    @endswitch
                </a>
            </li>
        @endforeach
    </ul>
@endif
