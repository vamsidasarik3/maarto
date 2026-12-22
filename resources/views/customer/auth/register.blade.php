@extends('layouts.customer-auth')

@section('title', 'Create Account')
@section('auth_icon', 'fa-user-plus')
@section('heading', 'Create Your Account')
@section('subtitle', 'Book verified home services and track orders in seconds')

@section('auth_content')
    <form action="{{ route('register.submit') }}" method="POST" class="maarto-auth-form" novalidate>
        @csrf

        <div class="mb-3">
            <label for="name" class="form-label">Full Name <span class="text-danger">*</span></label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-regular fa-user"></i></span>
                <input type="text" name="name" id="name" value="{{ old('name') }}"
                       class="form-control @error('name') is-invalid @enderror"
                       placeholder="e.g. Aarav Sharma" required autofocus autocomplete="name">
            </div>
            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-regular fa-envelope"></i></span>
                <input type="email" name="email" id="email" value="{{ old('email') }}"
                       class="form-control @error('email') is-invalid @enderror"
                       placeholder="you@example.com" required autocomplete="email">
            </div>
            @error('email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="phone" class="form-label">Mobile Number <span class="text-danger">*</span></label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-solid fa-mobile-screen-button"></i></span>
                <input type="text" name="phone" id="phone" value="{{ old('phone') }}"
                       class="form-control @error('phone') is-invalid @enderror"
                       placeholder="+91 98765 43210" required autocomplete="tel">
            </div>
            @error('phone')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                <input type="password" name="password" id="password"
                       class="form-control @error('password') is-invalid @enderror"
                       placeholder="Create a strong password"
                       data-password-strength
                       data-strength-fill="#pwStrengthFill"
                       data-strength-text="#pwStrengthText"
                       required autocomplete="new-password">
                <button type="button" class="btn toggle-password" data-target="#password" aria-label="Toggle password visibility">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>
            <div class="maarto-pw-meter">
                <div class="maarto-pw-track">
                    <div id="pwStrengthFill" class="maarto-pw-fill"></div>
                </div>
                <div id="pwStrengthText" class="form-text mb-0">Minimum 8 characters with letters and numbers.</div>
            </div>
            @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="password_confirmation" class="form-label">Confirm Password <span class="text-danger">*</span></label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-solid fa-shield-check"></i></span>
                <input type="password" name="password_confirmation" id="password_confirmation"
                       class="form-control" placeholder="Re-enter your password" required autocomplete="new-password">
                <button type="button" class="btn toggle-password" data-target="#password_confirmation" aria-label="Toggle confirm password visibility">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>
        </div>

        <div class="mb-3">
            <label for="referral_code" class="form-label">Referral Code <span class="text-muted fw-normal small">(optional)</span></label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-solid fa-gift"></i></span>
                <input type="text" name="referral_code" id="referral_code" value="{{ old('referral_code', $referralCode ?? '') }}"
                       class="form-control @error('referral_code') is-invalid @enderror"
                       placeholder="e.g. MRTDEMO26">
            </div>
            @error('referral_code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="mb-4 form-check">
            <input type="checkbox" class="form-check-input @error('terms') is-invalid @enderror" id="terms" name="terms" value="1" {{ old('terms') ? 'checked' : '' }} required>
            <label class="form-check-label small text-muted" for="terms">
                I agree to the <a href="{{ route('policies.terms') }}" target="_blank" class="fw-semibold text-decoration-none" style="color: var(--maarto-brand);">Terms and Conditions</a> and <a href="{{ route('policies.privacy') }}" target="_blank" class="fw-semibold text-decoration-none" style="color: var(--maarto-brand);">Privacy Policy</a>.
            </label>
            @error('terms')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="d-grid">
            <button type="submit" class="btn btn-main-yellow btn-pill" data-loading-text="Creating account...">
                <i class="fa-solid fa-user-plus me-2"></i>Create Account
            </button>
        </div>
    </form>

    <div class="maarto-auth-divider">or register faster</div>

    <div class="d-grid gap-2 mb-4">
        <a href="{{ route('login.otp') }}" class="btn maarto-btn-social">
            <i class="fa-solid fa-mobile-screen-button me-2" style="color: var(--maarto-brand);"></i>Sign Up with Mobile OTP
        </a>
        @if(filled(config('services.google.client_id')) && filled(config('services.google.client_secret')))
            <a href="{{ route('auth.google') }}" class="btn maarto-btn-social">
                <i class="fa-brands fa-google text-danger me-2"></i>Continue with Google
            </a>
        @endif
    </div>

    <p class="text-center small text-muted mb-0">
        Already have an account?
        <a href="{{ route('login') }}" class="text-decoration-none fw-semibold" style="color: var(--maarto-brand);">Sign In</a>
    </p>
@endsection
