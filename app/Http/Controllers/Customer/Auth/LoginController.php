<?php

namespace App\Http\Controllers\Customer\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OtpService;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function showLoginForm(Request $request, OtpService $otpService, ReferralService $referralService): View
    {
        // Keep legacy email/password sign-in accessible via ?mode=email without cluttering primary mobile-OTP flow
        if ($request->query('mode') === 'email') {
            return view('customer.auth.login-email');
        }

        $capturedRef = $referralService->captureReferralCode($request);
        $pendingPhone = $request->session()->get('otp_pending_phone');
        $cooldownRemaining = $pendingPhone
            ? $otpService->getRemainingCooldownSeconds($pendingPhone, 'auth')
            : 0;
        $isDemoOtp = $otpService->isDemoOtpActive();
        $demoCode = $isDemoOtp ? (string) config('services.sms.demo_otp_code') : null;

        return view('customer.auth.otp', [
            'countryCodes' => OtpService::COUNTRY_CODES,
            'selectedCountry' => old('country_code', $request->session()->get('otp_pending_country', '+91')),
            'nationalPhone' => old('phone', $request->session()->get('otp_pending_national', '')),
            'pendingPhone' => $pendingPhone,
            'maskedPendingPhone' => $pendingPhone ? $otpService->maskPhone($pendingPhone) : null,
            'cooldownRemaining' => $cooldownRemaining,
            'referralCode' => $capturedRef,
            'isDemoOtp' => $isDemoOtp,
            'demoOtpCode' => $demoCode,
            'otpDigits' => $isDemoOtp && $demoCode ? strlen($demoCode) : 6,
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => ceil($seconds / 60),
                ]),
            ]);
        }

        $email = Str::lower(trim($credentials['email']));
        $user = User::withTrashed()->where('email', $email)->first();

        if ($user && ($user->trashed() || ! $user->isActive())) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => 'Your account is inactive or suspended. Please contact support.',
            ]);
        }

        if ($user && ! $user->hasPassword()) {
            RateLimiter::hit($throttleKey, 60);

            $message = $user->auth_provider === 'otp'
                ? 'This account uses Mobile OTP Sign-In. Please sign in with OTP or use Forgot Password to set a password.'
                : 'This account uses Google Sign-In. Please click "Continue with Google" below.';

            throw ValidationException::withMessages([
                'email' => $message,
            ]);
        }

        if (! Auth::guard('web')->attempt([
            'email' => $email,
            'password' => $credentials['password'],
            'status' => 'active',
        ], $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($throttleKey);

        $request->session()->regenerate();

        /** @var User $authenticated */
        $authenticated = Auth::guard('web')->user();
        app(\App\Services\Commerce\CartService::class)->mergeGuestCart($request, $authenticated);
        $authenticated->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have been signed out successfully.');
    }

    private function throttleKey(Request $request): string
    {
        return 'customer-login:' . Str::transliterate(Str::lower($request->string('email')) . '|' . $request->ip());
    }
}
