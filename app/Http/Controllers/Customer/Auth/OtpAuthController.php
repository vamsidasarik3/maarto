<?php

namespace App\Http\Controllers\Customer\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OtpService;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OtpAuthController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly ReferralService $referralService
    ) {
    }

    public function showForm(Request $request): View
    {
        $capturedRef = $this->referralService->captureReferralCode($request);

        if ($request->boolean('reset')) {
            $request->session()->forget([
                'otp_pending_phone',
                'otp_pending_country',
                'otp_pending_national',
                'otp_pending_mode',
                'otp_pending_name',
            ]);
        }

        $pendingPhone = $request->session()->get('otp_pending_phone');
        $cooldownRemaining = $pendingPhone
            ? $this->otpService->getRemainingCooldownSeconds($pendingPhone, 'auth')
            : 0;
        $isDemoOtp = $this->otpService->isDemoOtpActive();
        $demoCode = $isDemoOtp ? (string) config('services.sms.demo_otp_code') : null;

        return view('customer.auth.otp', [
            'countryCodes' => OtpService::COUNTRY_CODES,
            'selectedCountry' => old('country_code', $request->session()->get('otp_pending_country', '+91')),
            'nationalPhone' => old('phone', $request->session()->get('otp_pending_national', '')),
            'pendingPhone' => $pendingPhone,
            'maskedPendingPhone' => $pendingPhone ? $this->otpService->maskPhone($pendingPhone) : null,
            'cooldownRemaining' => $cooldownRemaining,
            'referralCode' => $capturedRef,
            'isDemoOtp' => $isDemoOtp,
            'demoOtpCode' => $demoCode,
            'otpDigits' => $isDemoOtp && $demoCode ? strlen($demoCode) : 6,
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'country_code' => ['nullable', 'string', 'max:8'],
            'phone' => ['required', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{7,25}$/'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $countryCode = trim((string) ($validated['country_code'] ?? '+91')) ?: '+91';
        $rawPhone = trim((string) $validated['phone']);
        $phone = str_starts_with($rawPhone, '+')
            ? $this->otpService->normalizePhone($rawPhone, $countryCode)
            : $this->otpService->validateMobileNumber($countryCode, $rawPhone);

        $existing = $this->otpService->findUserByPhone($phone);

        if ($existing && ($existing->trashed() || ! $existing->isActive())) {
            return back()->withInput()->withErrors([
                'phone' => 'This account is inactive or suspended. Please contact support.',
            ]);
        }

        $this->otpService->send($phone, 'auth', $request->ip());

        if ($request->filled('referral_code')) {
            $this->referralService->captureReferralCode($request, (string) $request->input('referral_code'));
        }

        $national = str_starts_with($phone, $countryCode)
            ? substr($phone, strlen($countryCode))
            : preg_replace('/\D/', '', $rawPhone);

        $request->session()->put([
            'otp_pending_phone' => $phone,
            'otp_pending_country' => $countryCode,
            'otp_pending_national' => $national,
            'otp_pending_mode' => $existing ? 'login' : 'register',
            'otp_pending_name' => trim((string) ($validated['name'] ?? '')),
        ]);

        $successMsg = $this->otpService->isDemoOtpActive()
            ? 'Verification code sent. Demo OTP mode is active.'
            : 'A 6-digit verification code has been sent to your mobile number.';

        return redirect()->route('login.otp')->with('success', $successMsg);
    }

    public function resend(Request $request): RedirectResponse
    {
        $phone = $request->session()->get('otp_pending_phone');
        if (! $phone) {
            return redirect()->route('login.otp')
                ->withErrors(['phone' => 'Please enter your mobile number first.']);
        }

        $this->otpService->send($phone, 'auth', $request->ip());

        return redirect()->route('login.otp')
            ->with('success', 'A new verification code has been sent.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:25'],
            'code' => ['required', 'string', $this->otpService->isDemoOtpActive() ? 'digits_between:4,6' : 'digits:6'],
        ]);

        $sessionPhone = $request->session()->get('otp_pending_phone');
        $phoneInput = $sessionPhone ?: (string) ($validated['phone'] ?? '');
        if ($phoneInput === '') {
            return redirect()->route('login.otp')
                ->withErrors(['phone' => 'Session expired. Please enter your mobile number again.']);
        }

        $phone = $this->otpService->normalizePhone($phoneInput);

        // Verify OTP securely against hashed value, expiry, max attempts & rate limiter
        $this->otpService->verify($phone, $validated['code'], 'auth', $request->ip());

        $isNew = false;
        $blocked = false;

        $user = DB::transaction(function () use ($phone, $request, &$isNew, &$blocked) {
            $existing = $this->otpService->findUserByPhone($phone, true);

            if ($existing) {
                if ($existing->trashed() || ! $existing->isActive()) {
                    $blocked = true;
                    return null;
                }

                // Upgrade legacy un-normalized phone to canonical E.164 when safe
                $updates = [];
                if (! $existing->hasVerifiedPhone()) {
                    $updates['phone_verified_at'] = now();
                }
                if ($existing->phone !== $phone && ! User::withTrashed()->where('phone', $phone)->where('id', '!=', $existing->id)->exists()) {
                    $updates['phone'] = $phone;
                }
                if ($updates !== []) {
                    $existing->forceFill($updates)->save();
                }

                return $existing;
            }

            $isNew = true;
            $name = trim((string) ($request->input('name') ?: $request->session()->get('otp_pending_name') ?: 'Maarto Customer'));

            return User::create([
                'name' => $name,
                'email' => null,
                'phone' => $phone,
                'phone_verified_at' => now(),
                'auth_provider' => 'otp',
                'password' => null,
                'status' => 'active',
            ]);
        });

        if ($blocked || ! $user) {
            $request->session()->forget([
                'otp_pending_phone',
                'otp_pending_country',
                'otp_pending_national',
                'otp_pending_mode',
                'otp_pending_name',
            ]);
            return redirect()->route('login.otp')->withErrors([
                'phone' => 'This account is inactive or suspended. Please contact support.',
            ]);
        }

        if ($isNew) {
            $user->ensureReferralCode();
            $refCode = $request->session()->get(ReferralService::SESSION_KEY) ?: $request->input('referral_code');
            if (! empty($refCode)) {
                $this->referralService->attributeAndProcessRegistration($user, (string) $refCode);
            }
            $this->referralService->clearCapturedCode($request);
        }

        $request->session()->forget([
            'otp_pending_phone',
            'otp_pending_country',
            'otp_pending_national',
            'otp_pending_mode',
            'otp_pending_name',
        ]);

        Auth::guard('web')->login($user, true);
        $request->session()->regenerate();
        app(\App\Services\Commerce\CartService::class)->mergeGuestCart($request, $user);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        if ($isNew || $user->needsOnboarding()) {
            return redirect()->route('onboarding.show')
                ->with('success', 'Mobile number verified! You can optionally complete your profile below or skip for now.');
        }

        return redirect()->intended(route('dashboard'));
    }
}
