<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ config('theme.default', 'light') }}" data-themes="{{ implode(',', array_keys(config('theme.available', ['light' => 'Light']))) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Maarto') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/plugins/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-theme.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin.css') }}">
</head>
<body>
    <div class="auth-wrapper auth-wrapper--landing">
        <div class="auth-card auth-card--landing text-center">
            <div class="mb-4">
                <span class="auth-brand justify-content-center">
                    <span class="auth-brand-badge"><i class="fa-solid fa-store"></i></span>
                    <span>{{ config('app.name', 'Maarto') }}</span>
                </span>
            </div>
            <h1 class="h4 fw-bold mb-2">Service Marketplace Platform</h1>
            <p class="text-muted mb-4">
                Laravel 12 administrative foundation with separate authentication guards,
                dynamic RBAC, settings management, and audit logging.
            </p>
            <div class="d-grid gap-2">
                <a href="{{ route('login') }}" class="btn btn-primary btn-lg">
                    <i class="fa-solid fa-right-to-bracket me-2"></i>Customer Sign In
                </a>
                <a href="{{ route('register') }}" class="btn btn-outline-primary">
                    <i class="fa-solid fa-user-plus me-2"></i>Create Customer Account
                </a>
                <a href="{{ route('admin.login') }}" class="btn btn-light border btn-sm mt-2">
                    <i class="fa-solid fa-shield-halved me-1"></i>Administrator Sign In
                </a>
            </div>
            <p class="text-muted small mt-4 mb-0">
                &copy; {{ date('Y') }} {{ config('app.name', 'Maarto') }}. All rights reserved.
            </p>
        </div>
    </div>
    <script src="{{ asset('assets/plugins/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/bootstrap/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
