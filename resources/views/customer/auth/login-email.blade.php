@extends('layouts.customer-auth')

@section('title', 'Email Sign In')
@section('auth_icon', 'fa-right-to-bracket')
@section('heading', 'Sign In with Email')
@section('subtitle', 'Legacy email & password access for existing accounts')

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

        <div class="d-grid mb-3">
            <button type="submit" class="btn btn-main-yellow btn-pill" data-loading-text="Signing in...">
                <i class="fa-solid fa-right-to-bracket me-2"></i>Sign In
            </button>
        </div>
    </form>

    <div class="text-center small text-muted mt-3">
        <a href="{{ route('login') }}" class="text-decoration-none fw-semibold" style="color: var(--maarto-brand);">
            <i class="fa-solid fa-mobile-screen-button me-1"></i>Back to Mobile OTP Sign In
        </a>
    </div>
@endsection
