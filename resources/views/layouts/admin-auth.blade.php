<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ config('theme.default', 'light') }}" data-themes="{{ implode(',', array_keys(config('theme.available', ['light' => 'Light']))) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin Login') &mdash; {{ config('app.name', 'Maarto') }}</title>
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
    <link rel="stylesheet" href="{{ asset('assets/css/admin-modern.css') }}?v={{ filemtime(public_path('assets/css/admin-modern.css')) }}">
</head>
<body>
    <div class="auth-wrapper">
        <div class="auth-card">
            <div class="text-center mb-4">
                <a href="{{ route('admin.login') }}" class="d-inline-flex justify-content-center text-decoration-none mb-2">
                    <x-maarto-logo variant="tagline" size="lg" />
                </a>
                <p class="text-muted small mt-2 mb-0">@yield('subtitle', 'Administration Portal')</p>
            </div>

            @include('admin.partials.flash-messages')

            @yield('content')
        </div>
    </div>

    <script src="{{ asset('assets/plugins/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/js/admin.js') }}"></script>
    @stack('scripts')
</body>
</html>
