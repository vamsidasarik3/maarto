<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ config('theme.default', 'light') }}" data-themes="{{ implode(',', array_keys(config('theme.available', ['light' => 'Light']))) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Customer Account') &mdash; {{ config('app.name', 'Maarto') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/plugins/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-theme.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin.css') }}">
</head>
<body>
    <div class="auth-wrapper auth-wrapper--landing">
        <div class="auth-card auth-card--landing">
            <div class="text-center mb-4">
                <a href="{{ route('home') }}" class="auth-brand">
                    <span class="auth-brand-badge"><i class="fa-solid fa-store"></i></span>
                    <span>{{ config('app.name', 'Maarto') }}</span>
                </a>
                <p class="text-muted small mt-2 mb-0">@yield('subtitle', 'Customer Portal')</p>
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
