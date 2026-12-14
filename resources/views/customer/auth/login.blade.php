@extends('layouts.customer-auth')

@section('title', 'Sign In')
@section('subtitle', 'Sign in to your Maarto account')

@section('content')
    <form action="{{ route('login.submit') }}" method="POST" novalidate>
        @csrf

        <div class="mb-3">
            <label for="email" class="form-label fw-medium">Email Address</label>
            <div class="input-group">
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
            <div class="d-flex justify-content-between align-items-center">
                <label for="password" class="form-label fw-medium mb-1">Password</label>
                <a href="{{ route('password.request') }}" class="small text-decoration-none">Forgot password?</a>
            </div>
            <div class="input-group">
                <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                <input type="password" name="password" id="password"
                       class="form-control @error('password') is-invalid @enderror"
                       placeholder="Enter your password" required autocomplete="current-password">
                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="#password" aria-label="Toggle password visibility">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>
            @error('password')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3 form-check">
            <input type="checkbox" class="form-check-input" id="remember" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
            <label class="form-check-label small" for="remember">Remember me</label>
        </div>

        <div class="d-grid mb-3">
            <button type="submit" class="btn btn-primary btn-lg">
                <i class="fa-solid fa-right-to-bracket me-2"></i>Sign In
            </button>
        </div>
    </form>

    <div class="text-center text-muted small my-3">&mdash; or &mdash;</div>

    <div class="d-grid mb-4">
        <a href="{{ route('auth.google') }}" class="btn btn-light border">
            <i class="fa-brands fa-google text-danger me-2"></i>Continue with Google
        </a>
    </div>

    <p class="text-center small text-muted mb-0">
        Don't have an account?
        <a href="{{ route('register') }}" class="text-decoration-none fw-semibold">Create Account</a>
    </p>
@endsection
