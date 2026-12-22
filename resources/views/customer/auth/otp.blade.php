@extends('layouts.customer-auth')

@section('title', 'Mobile OTP Sign In')
@section('heading', 'Mobile OTP Sign In')
@section('subtitle', 'Enter your mobile number to receive a one-time verification code')

@section('auth_content')
    @if(! $pendingPhone)
        <form action="{{ route('login.otp.send') }}" method="POST" class="maarto-auth-form" novalidate>
            @csrf
            <div class="mb-4">
                <label for="phone" class="form-label">Mobile Number <span class="text-danger">*</span></label>
                <div class="input-group maarto-auth-input-group">
                    <span class="input-group-text"><i class="fa-solid fa-mobile-screen-button"></i></span>
                    <input type="text" name="phone" id="phone" value="{{ old('phone') }}"
                           class="form-control @error('phone') is-invalid @enderror"
                           placeholder="+91 98765 43210" required autofocus autocomplete="tel">
                </div>
                @error('phone')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>

            <div class="d-grid mb-3">
                <button type="submit" class="btn btn-main-yellow btn-pill" data-loading-text="Sending OTP...">
                    <i class="fa-solid fa-paper-plane me-2"></i>Send OTP Code
                </button>
            </div>
        </form>
    @else
        <div class="alert alert-info small rounded-3 mb-3 d-flex justify-content-between align-items-center gap-2">
            <span>Enter the verification code sent to <strong>{{ $pendingPhone }}</strong>.</span>
            <a href="{{ route('login.otp', ['reset' => 1]) }}" class="text-decoration-none fw-semibold flex-shrink-0">Change</a>
        </div>
        @if(!empty($isDemoOtp) && !empty($demoOtpCode))
            <div class="alert alert-warning small rounded-3 py-2 mb-3">
                <i class="fa-solid fa-flask me-1"></i><strong>Demo Mode:</strong> Use common verification code <strong>{{ $demoOtpCode }}</strong> until the live SMS provider is connected.
            </div>
        @endif
        @error('phone')<div class="alert alert-danger small rounded-3 py-2 mb-3">{{ $message }}</div>@enderror

        <form action="{{ route('login.otp.verify') }}" method="POST" class="maarto-auth-form" novalidate>
            @csrf
            <input type="hidden" name="phone" value="{{ $pendingPhone }}">

            <div class="mb-4">
                <label for="code" class="form-label">Verification Code <span class="text-danger">*</span></label>
                <input type="text" name="code" id="code" inputmode="numeric" maxlength="6"
                       class="form-control maarto-auth-control text-center fs-4 fw-bold @error('code') is-invalid @enderror"
                       style="letter-spacing: 0.35em;"
                       placeholder="{{ !empty($isDemoOtp) ? '1234' : '••••••' }}" required autofocus autocomplete="one-time-code">
                @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>

            <div class="d-grid mb-2">
                <button type="submit" class="btn btn-main-yellow btn-pill" data-loading-text="Verifying...">
                    <i class="fa-solid fa-shield-check me-2"></i>Verify &amp; Continue
                </button>
            </div>
        </form>

        <form action="{{ route('login.otp.resend') }}" method="POST" class="d-grid mb-3">
            @csrf
            <button type="submit" class="btn maarto-btn-social">
                <i class="fa-solid fa-rotate-right me-1"></i>Resend OTP
            </button>
        </form>
    @endif

    <div class="text-center small text-muted mt-3">
        <a href="{{ route('login') }}" class="text-decoration-none fw-semibold" style="color: var(--maarto-brand);">
            <i class="fa-solid fa-arrow-left me-1"></i>Back to Email Sign In
        </a>
    </div>
@endsection
