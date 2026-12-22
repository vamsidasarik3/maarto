@extends('layouts.customer-auth')

@section('title', 'Reset Password')
@section('auth_icon', 'fa-lock-open')
@section('heading', 'Set New Password')
@section('subtitle', 'Choose a strong new password for your Maarto account')

@section('auth_content')
    <form action="{{ route('password.update') }}" method="POST" class="maarto-auth-form" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="mb-3">
            <label for="email" class="form-label">Email Address</label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-regular fa-envelope"></i></span>
                <input type="email" name="email" id="email" value="{{ old('email', $email) }}"
                       class="form-control @error('email') is-invalid @enderror" required autofocus autocomplete="email">
            </div>
            @error('email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">New Password</label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                <input type="password" name="password" id="password"
                       class="form-control @error('password') is-invalid @enderror"
                       data-password-strength
                       data-strength-fill="#resetPwStrengthFill"
                       data-strength-text="#resetPwStrengthText"
                       required autocomplete="new-password">
                <button type="button" class="btn toggle-password" data-target="#password" aria-label="Toggle password visibility">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>
            <div class="maarto-pw-meter">
                <div class="maarto-pw-track">
                    <div id="resetPwStrengthFill" class="maarto-pw-fill"></div>
                </div>
                <div id="resetPwStrengthText" class="form-text mb-0">Minimum 8 characters with letters and numbers.</div>
            </div>
            @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="mb-4">
            <label for="password_confirmation" class="form-label">Confirm New Password</label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-solid fa-shield-check"></i></span>
                <input type="password" name="password_confirmation" id="password_confirmation"
                       class="form-control" required autocomplete="new-password">
                <button type="button" class="btn toggle-password" data-target="#password_confirmation" aria-label="Toggle confirm password visibility">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>
        </div>

        <div class="d-grid gap-2">
            <button type="submit" class="btn btn-main-yellow btn-pill" data-loading-text="Updating password...">
                <i class="fa-solid fa-key me-2"></i>Update Password
            </button>
            <a href="{{ route('login') }}" class="btn maarto-btn-social">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Sign In
            </a>
        </div>
    </form>
@endsection
