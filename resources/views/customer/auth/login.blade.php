@extends('layouts.customer-auth')

@section('title', 'Sign In')
@section('auth_icon', 'fa-right-to-bracket')
@section('heading', 'Welcome Back')
@section('subtitle', 'Sign in to manage your Maarto bookings and orders')

@section('auth_content')
    <form action="{{ route('login.submit') }}" method="POST" class="maarto-auth-form" novalidate>
        @csrf

        <div class="mb-3">
            <label for="email" class="form-label">Email Address</label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-regular fa-envelope"></i></span>
                <input type="email" name="email" id="email" value="{{ old('email') }}"
                       class="form-control @error('email') is-invalid @enderror"
                       placeholder="you@example.com" required autofocus autocomplete="email">
            </div>
            @error('email')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <label for="password" class="form-label mb-0">Password</label>
                <a href="{{ route('password.request') }}" class="small fw-semibold text-decoration-none" style="color: var(--maarto-brand);">Forgot password?</a>
            </div>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                <input type="password" name="password" id="password"
                       class="form-control @error('password') is-invalid @enderror"
                       placeholder="Enter your password" required autocomplete="current-password">
                <button type="button" class="btn toggle-password" data-target="#password" aria-label="Toggle password visibility">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>
            @error('password')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-4 form-check">
            <input type="checkbox" class="form-check-input" id="remember" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
            <label class="form-check-label small text-muted" for="remember">Keep me signed in on this device</label>
        </div>

        <div class="d-grid">
            <button type="submit" class="btn btn-main-yellow btn-pill" data-loading-text="Signing in...">
                <i class="fa-solid fa-right-to-bracket me-2"></i>Sign In
            </button>
        </div>
    </form>

    <div class="maarto-auth-divider">or continue with</div>

    <div class="d-grid gap-2 mb-4">
        <a href="{{ route('login.otp') }}" class="btn maarto-btn-social">
            <i class="fa-solid fa-mobile-screen-button me-2" style="color: var(--maarto-brand);"></i>Continue with Mobile OTP
        </a>
        @if(filled(config('services.google.client_id')) && filled(config('services.google.client_secret')))
            <a href="{{ route('auth.google') }}" class="btn maarto-btn-social">
                <i class="fa-brands fa-google text-danger me-2"></i>Continue with Google
            </a>
        @endif
    </div>

    <p class="text-center small text-muted mb-0">
        Don't have an account?
        <a href="{{ route('register') }}" class="text-decoration-none fw-semibold" style="color: var(--maarto-brand);">Create Account</a>
    </p>
@endsection

@if(config('app.demo_mode') && filled(config('app.demo_customer_email')) && filled(config('app.demo_customer_password')) && ! app()->environment('production'))
    @section('auth_side')
        @php
            $demoEmail = config('app.demo_customer_email');
            $demoPassword = config('app.demo_customer_password');
            $demoAll = "Email: {$demoEmail}\nPassword: {$demoPassword}";
        @endphp
        <aside class="maarto-demo-card fade-up" aria-label="Demo Customer Account">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="maarto-demo-badge">
                    <i class="fa-solid fa-sparkles"></i>Client Demo Mode
                </span>
                <span class="badge rounded-pill text-bg-light border">Customer Portal</span>
            </div>

            <h2 class="h5 fw-bold mb-1">Demo Customer Account</h2>
            <p class="small text-muted mb-3">
                Use these presentation credentials to explore saved addresses, service bookings, pending orders, and wallet credits.
            </p>

            <div class="d-grid gap-2 mb-3">
                <div class="maarto-demo-row d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="min-w-0">
                        <div class="small text-muted">Email</div>
                        <div class="maarto-demo-value text-nowrap" style="font-size: 0.78rem;">{{ $demoEmail }}</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 flex-shrink-0 maarto-copy-btn" data-copy-text="{{ $demoEmail }}">
                        <i class="fa-regular fa-copy me-1"></i>Copy Email
                    </button>
                </div>

                <div class="maarto-demo-row d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="min-w-0">
                        <div class="small text-muted">Password</div>
                        <div class="maarto-demo-value" style="font-size: 0.82rem;">{{ $demoPassword }}</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 flex-shrink-0 maarto-copy-btn" data-copy-text="{{ $demoPassword }}">
                        <i class="fa-regular fa-copy me-1"></i>Copy Password
                    </button>
                </div>
            </div>

            <div class="d-grid">
                <button type="button" class="btn btn-brand-teal btn-pill-sm maarto-copy-btn" data-copy-text="{{ $demoAll }}">
                    <i class="fa-regular fa-clone me-2"></i>Copy All Credentials
                </button>
            </div>
        </aside>
    @endsection
@endif
