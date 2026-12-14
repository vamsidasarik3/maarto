<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ config('theme.default', 'light') }}" data-themes="{{ implode(',', array_keys(config('theme.available', ['light' => 'Light']))) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') &mdash; {{ config('app.name', 'Maarto') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/plugins/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-theme.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin.css') }}">
</head>
<body>
    @php $customer = auth('web')->user(); @endphp

    <nav class="navbar navbar-expand-md admin-header px-3 px-md-4">
        <div class="container">
            <a href="{{ route('dashboard') }}" class="auth-brand fs-5">
                <span class="auth-brand-badge"><i class="fa-solid fa-store"></i></span>
                <span>{{ config('app.name', 'Maarto') }}</span>
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#customerNav" aria-controls="customerNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse justify-content-end" id="customerNav">
                <ul class="navbar-nav align-items-md-center gap-2 mt-2 mt-md-0">
                    <li class="nav-item">
                        <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'fw-semibold text-primary' : '' }}">
                            <i class="fa-solid fa-house me-1"></i>Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('profile.edit') }}" class="nav-link {{ request()->routeIs('profile.*') ? 'fw-semibold text-primary' : '' }}">
                            <i class="fa-regular fa-user me-1"></i>Profile
                        </a>
                    </li>
                    <li class="nav-item ms-md-2">
                        <form action="{{ route('logout') }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger btn-sm">
                                <i class="fa-solid fa-right-from-bracket me-1"></i>Sign Out
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <main class="container py-4">
        @include('admin.partials.flash-messages')
        @yield('content')
    </main>

    <footer class="admin-footer text-center mt-auto">
        &copy; {{ date('Y') }} <strong>{{ config('app.name', 'Maarto') }}</strong>. All rights reserved.
    </footer>

    <script src="{{ asset('assets/plugins/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('assets/plugins/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/js/admin.js') }}"></script>
    @stack('scripts')
</body>
</html>
