{{-- Leaflet (self-hosted, BSD-2) + LinCare map scripts. Include once per page that shows a map. --}}
@once
    <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=">
    <link rel="stylesheet" href="{{ asset('css/lincare-map.css') }}?v={{ @filemtime(public_path('css/lincare-map.css')) }}">
    <script src="{{ asset('vendor/leaflet/leaflet.js') }}" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="></script>
    @php($lcMapConfig = \App\Support\Realtime::mapConfig())
    @if ($lcMapConfig['echo'])
        <script src="{{ asset('js/filament/filament/echo.js') }}?v={{ @filemtime(public_path('js/filament/filament/echo.js')) }}"></script>
    @endif
    <script>window.LC_MAP = @json($lcMapConfig);</script>
    <script src="{{ asset('js/lincare-map.js') }}?v={{ @filemtime(public_path('js/lincare-map.js')) }}"></script>
@endonce
