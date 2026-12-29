<?php

namespace App\Http\Controllers\Customer\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\OtpService;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function showLoginForm(Request $request, OtpService $otpService, ReferralService $referralService): View
    {
        $capturedRef = $referralService->captureReferralCode($request);
        $pendingPhone = $request->session()->get('otp_pending_phone');
        $cooldownRemaining = $pendingPhone
            ? $otpService->getRemainingCooldownSeconds($pendingPhone, 'auth')
            : 0;
        $isDemoOtp = $otpService->isDemoOtpActive();
        $isStaticOtp = $otpService->isStaticOtpActive();
        $demoCode = $otpService->staticOtpCode();

        return view('customer.auth.otp', [
            'countryCodes' => OtpService::COUNTRY_CODES,
            'selectedCountry' => old('country_code', $request->session()->get('otp_pending_country', '+91')),
            'nationalPhone' => old('phone', $request->session()->get('otp_pending_national', '')),
            'pendingPhone' => $pendingPhone,
            'maskedPendingPhone' => $pendingPhone ? $otpService->maskPhone($pendingPhone) : null,
            'cooldownRemaining' => $cooldownRemaining,
            'referralCode' => $capturedRef,
            'isDemoOtp' => $isDemoOtp,
            'isStaticOtp' => $isStaticOtp,
            'demoOtpCode' => $demoCode,
            'otpDigits' => $isDemoOtp && $demoCode ? strlen($demoCode) : $otpService->otpLength(),
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have been signed out successfully.');
    }
}
