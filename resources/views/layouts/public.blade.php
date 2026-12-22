<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ config('theme.default', 'light') }}" data-themes="{{ implode(',', array_keys(config('theme.available', ['light' => 'Light']))) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name', 'Maarto') . ' — Trusted Home Services')</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/brand/maarto-favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/images/brand/maarto-favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito+Sans:ital,opsz,wght@0,6..12,400;0,6..12,500;0,6..12,600;0,6..12,700;0,6..12,800;0,6..12,900;1,6..12,400&display=swap">
    <link rel="stylesheet" href="{{ asset('assets/plugins/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/maarto-tokens.css') }}?v={{ filemtime(public_path('assets/css/maarto-tokens.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-theme.css') }}?v={{ filemtime(public_path('assets/css/admin-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin.css') }}?v={{ filemtime(public_path('assets/css/admin.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/maarto-public.css') }}?v={{ filemtime(public_path('assets/css/maarto-public.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/maarto-motion.css') }}?v={{ filemtime(public_path('assets/css/maarto-motion.css')) }}">
    @stack('styles')
</head>
<body class="d-flex flex-column min-vh-100 {{ request()->routeIs('home') ? 'is-homepage' : '' }}">
    @hasSection('hero_header')
        @yield('hero_header')
    @else
        @include('public.partials.header')
    @endif

    <main class="flex-grow-1">
        @yield('content')
    </main>

    @include('public.partials.footer')

    <script src="{{ asset('assets/plugins/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/gsap/gsap.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/gsap/ScrollTrigger.min.js') }}"></script>
    <script src="{{ asset('assets/js/admin.js') }}"></script>
    <script src="{{ asset('assets/js/maarto-motion.js') }}?v={{ filemtime(public_path('assets/js/maarto-motion.js')) }}"></script>
    @stack('scripts')
</body>
</html>
