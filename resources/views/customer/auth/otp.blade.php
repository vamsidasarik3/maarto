@extends('layouts.customer-auth')

@section('title', $pendingPhone ? 'Verify OTP' : 'Sign In')
@section('auth_icon', $pendingPhone ? 'fa-shield-check' : 'fa-mobile-screen-button')
@section('heading', $pendingPhone ? 'Verify Your Number' : 'Sign In to Maarto')
@section('subtitle', $pendingPhone
    ? 'Enter the one-time verification code sent to your mobile number'
    : 'Enter your mobile number to continue — new or existing users')

@section('auth_content')
    @if(! $pendingPhone)
        <form action="{{ route('login.otp.send') }}" method="POST" class="maarto-auth-form" novalidate>
            @csrf

            @if(!empty($referralCode))
                <input type="hidden" name="referral_code" value="{{ $referralCode }}">
            @endif

            <div class="mb-4">
                <label for="phone" class="form-label">Mobile Number <span class="text-danger">*</span></label>
                <div class="input-group maarto-auth-input-group">
                    <select name="country_code"
                            id="country_code"
                            class="form-select fw-semibold @error('country_code') is-invalid @enderror"
                            style="flex: 0 0 auto; width: auto; min-width: 114px; padding: 0.55rem 2rem 0.55rem 0.85rem; border-right: 1px solid #E5E7EB; background-color: #F9FAFB;"
                            aria-label="Country code">
                        @foreach(($countryCodes ?? ['+91' => 'IN (+91)']) as $cc => $label)
                            <option value="{{ $cc }}" @selected(($selectedCountry ?? '+91') === $cc)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <input type="tel"
                           name="phone"
                           id="phone"
                           value="{{ $nationalPhone ?? old('phone') }}"
                           inputmode="numeric"
                           class="form-control @error('phone') is-invalid @enderror"
                           placeholder="98765 43210"
                           maxlength="15"
                           required
                           autofocus
                           autocomplete="tel-national">
                </div>
                @error('country_code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                @error('phone')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                <div class="form-text small text-muted mt-2">
                    We'll send a one-time code to verify your number. No password needed.
                </div>
            </div>

            <div class="d-grid mb-3">
                <button type="submit" class="btn btn-main-yellow btn-pill" data-loading-text="Sending OTP...">
                    Continue <i class="fa-solid fa-arrow-right ms-2"></i>
                </button>
            </div>
        </form>

        @if(filled(config('services.google.client_id')) && filled(config('services.google.client_secret')))
            <div class="maarto-auth-divider">or</div>
            <div class="d-grid mb-3">
                <a href="{{ route('auth.google') }}" class="btn maarto-btn-social">
                    <i class="fa-brands fa-google text-danger me-2"></i>Continue with Google
                </a>
            </div>
        @endif

        <div class="text-center small text-muted mt-3">
            Have an older email account?
            <a href="{{ route('login', ['mode' => 'email']) }}" class="text-decoration-none fw-semibold" style="color: var(--maarto-brand);">
                Sign in with Email
            </a>
        </div>
    @else
        <div class="alert alert-light border small rounded-3 mb-3 d-flex justify-content-between align-items-center gap-2">
            <span>
                <i class="fa-solid fa-mobile-screen-button text-maarto-green me-1"></i>
                Code sent to <strong>{{ $maskedPendingPhone ?? $pendingPhone }}</strong>
            </span>
            <a href="{{ route('login.otp', ['reset' => 1]) }}" class="text-decoration-none fw-bold flex-shrink-0" style="color: var(--maarto-brand);">
                Change
            </a>
        </div>

        @if(!empty($isDemoOtp) && !empty($demoOtpCode))
            <div class="alert alert-warning small rounded-3 py-2 mb-3">
                <i class="fa-solid fa-flask me-1"></i><strong>Demo Mode:</strong> Use verification code <strong>{{ $demoOtpCode }}</strong> while live SMS is in development mode.
            </div>
        @endif

        @error('phone')<div class="alert alert-danger small rounded-3 py-2 mb-3">{{ $message }}</div>@enderror

        <form action="{{ route('login.otp.verify') }}" method="POST" class="maarto-auth-form" novalidate>
            @csrf
            <input type="hidden" name="phone" value="{{ $pendingPhone }}">

            <div class="mb-4">
                <label for="code" class="form-label">Enter Verification Code <span class="text-danger">*</span></label>
                <input type="text"
                       name="code"
                       id="code"
                       inputmode="numeric"
                       pattern="[0-9]*"
                       maxlength="{{ $otpDigits ?? 6 }}"
                       class="form-control maarto-auth-control text-center fs-3 fw-bold @error('code') is-invalid @enderror"
                       style="letter-spacing: 0.4em;"
                       placeholder="{{ str_repeat('•', (int) ($otpDigits ?? 6)) }}"
                       required
                       autofocus
                       autocomplete="one-time-code">
                @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>

            <div class="d-grid mb-3">
                <button type="submit" class="btn btn-main-yellow btn-pill" data-loading-text="Verifying...">
                    <i class="fa-solid fa-circle-check me-2"></i>Verify &amp; Continue
                </button>
            </div>
        </form>

        <form action="{{ route('login.otp.resend') }}" method="POST" class="d-grid mb-2" id="otpResendForm">
            @csrf
            <button type="submit"
                    class="btn maarto-btn-social"
                    id="otpResendBtn"
                    data-cooldown="{{ (int) ($cooldownRemaining ?? 0) }}"
                    @if((int) ($cooldownRemaining ?? 0) > 0) disabled @endif>
                <i class="fa-solid fa-rotate-right me-1"></i>
                <span id="otpResendLabel">
                    @if((int) ($cooldownRemaining ?? 0) > 0)
                        Resend OTP in {{ (int) $cooldownRemaining }}s
                    @else
                        Resend OTP
                    @endif
                </span>
            </button>
        </form>
    @endif
@endsection

@push('scripts')
<script>
(function () {
    const resendBtn = document.getElementById('otpResendBtn');
    const resendLabel = document.getElementById('otpResendLabel');
    if (resendBtn && resendLabel) {
        let remaining = parseInt(resendBtn.dataset.cooldown || '0', 10);
        if (remaining > 0) {
            const timer = setInterval(function () {
                remaining -= 1;
                if (remaining <= 0) {
                    clearInterval(timer);
                    resendBtn.disabled = false;
                    resendLabel.textContent = 'Resend OTP';
                } else {
                    resendLabel.textContent = 'Resend OTP in ' + remaining + 's';
                }
            }, 1000);
        }
    }

    const codeInput = document.getElementById('code');
    if (codeInput) {
        codeInput.addEventListener('input', function () {
            this.value = this.value.replace(/\D+/g, '').slice(0, parseInt(this.getAttribute('maxlength') || '6', 10));
        });
    }
})();
</script>
@endpush
