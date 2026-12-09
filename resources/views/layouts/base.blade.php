<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Lin Care Home') · {{ $siteName ?? 'Lin Care Home' }}</title>
    <meta name="description" content="@yield('description', 'Lin Care Home — car wash, barber and LinCare Supermarket services.')">
    <meta name="theme-color" content="#0500FE">
    <link rel="icon" type="image/png" href="{{ asset(config('brand.logo')) }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,600,700,800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/lincare-mobile.css') }}?v={{ @filemtime(public_path('css/lincare-mobile.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/lincare-search.css') }}?v={{ @filemtime(public_path('css/lincare-search.css')) }}">
    <script src="{{ asset('js/app.js') }}?v={{ @filemtime(public_path('js/app.js')) }}" defer></script>
    @stack('head')
</head>
<body class="flex min-h-screen flex-col">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow">Skip to content</a>
    @yield('body')
</body>
</html>
