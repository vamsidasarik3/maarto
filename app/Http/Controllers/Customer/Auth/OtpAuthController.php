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
use Illuminate\Support\Str;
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
            $request->session()->forget(['otp_pending_phone', 'otp_pending_mode', 'otp_pending_name']);
        }

        return view('customer.auth.otp', [
            'pendingPhone' => $request->session()->get('otp_pending_phone'),
            'pendingMode' => $request->session()->get('otp_pending_mode', 'login'),
            'pendingName' => $request->session()->get('otp_pending_name'),
            'referralCode' => $capturedRef,
            'isDemoOtp' => $this->otpService->isDemoOtpActive(),
            'demoOtpCode' => $this->otpService->isDemoOtpActive() ? (string) config('services.sms.demo_otp_code') : null,
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{7,25}$/'],
            'mode' => ['nullable', 'in:login,register'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $phone = $this->otpService->normalizePhone($validated['phone']);
        $mode = $validated['mode'] ?? 'login';

        $existing = User::withTrashed()->where('phone', $phone)->first();

        if ($existing && ($existing->trashed() || ! $existing->isActive())) {
            return back()->withInput()->withErrors([
                'phone' => 'This account is inactive or suspended. Please contact support.',
            ]);
        }

        if ($mode === 'register' && $existing) {
            return back()->withInput()->withErrors([
                'phone' => 'An account with this mobile number already exists. Please sign in instead.',
            ]);
        }

        if ($mode === 'login' && ! $existing) {
            $mode = 'register';
        }

        $this->otpService->send($phone, 'auth', $request->ip());

        if ($request->filled('referral_code')) {
            $this->referralService->captureReferralCode($request, (string) $request->input('referral_code'));
        }

        $request->session()->put([
            'otp_pending_phone' => $phone,
            'otp_pending_mode' => $mode,
            'otp_pending_name' => trim((string) ($validated['name'] ?? '')),
        ]);

        $successMsg = $this->otpService->isDemoOtpActive()
            ? 'Verification code dispatched. Demo OTP mode is active.'
            : 'A 6-digit verification code has been sent to your mobile number.';

        return redirect()->route('login.otp')
            ->with('success', $successMsg);
    }

    public function resend(Request $request): RedirectResponse
    {
        $phone = $request->session()->get('otp_pending_phone');
        if (! $phone) {
            return redirect()->route('login.otp')
                ->withErrors(['phone' => 'Please enter your mobile number first.']);
        }

        $this->otpService->send($phone, 'auth', $request->ip());

        return back()->with('success', 'A new OTP code has been dispatched.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:25'],
            'code' => ['required', 'string', $this->otpService->isDemoOtpActive() ? 'digits_between:4,6' : 'digits:6'],
        ]);

        $phone = $this->otpService->normalizePhone($validated['phone']);

        $this->otpService->verify($phone, $validated['code'], 'auth');

        $existing = User::withTrashed()->where('phone', $phone)->first();

        if ($existing && ($existing->trashed() || ! $existing->isActive())) {
            return redirect()->route('login.otp')->withErrors([
                'phone' => 'This account is inactive or suspended. Please contact support.',
            ]);
        }

        $isNew = false;

        if (! $existing) {
            $isNew = true;
            $name = trim((string) ($request->input('name') ?: $request->session()->get('otp_pending_name') ?: 'Maarto Customer'));
            $syntheticEmail = 'mobile.' . preg_replace('/\D/', '', $phone) . '.' . Str::lower(Str::random(4)) . '@phone.maarto.local';

            $user = DB::transaction(function () use ($name, $phone, $syntheticEmail) {
                return User::create([
                    'name' => $name,
                    'email' => $syntheticEmail,
                    'phone' => $phone,
                    'phone_verified_at' => now(),
                    'auth_provider' => 'otp',
                    'password' => null,
                    'status' => 'active',
                ]);
            });
            $user->ensureReferralCode();

            $refCode = $request->session()->get(ReferralService::SESSION_KEY) ?: $request->input('referral_code');
            if (! empty($refCode)) {
                $this->referralService->attributeAndProcessRegistration($user, (string) $refCode);
            }
            $this->referralService->clearCapturedCode($request);
        } else {
            $user = $existing;
            if (! $user->hasVerifiedPhone()) {
                $user->forceFill(['phone_verified_at' => now()])->save();
            }
        }

        $request->session()->forget(['otp_pending_phone', 'otp_pending_mode', 'otp_pending_name']);

        Auth::guard('web')->login($user, true);
        $request->session()->regenerate();
        app(\App\Services\Commerce\CartService::class)->mergeGuestCart($request, $user);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        if ($isNew || $user->needsOnboarding()) {
            return redirect()->route('onboarding.show')
                ->with('success', 'Mobile number verified! Complete your profile to get started.');
        }

        return redirect()->intended(route('dashboard'));
    }
}
