<?php

namespace App\Http\Controllers\Customer\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function __construct(private readonly ReferralService $referralService)
    {
    }

    public function showRegistrationForm(Request $request): View
    {
        $captured = $this->referralService->captureReferralCode($request);

        return view('customer.auth.register', [
            'referralCode' => $captured ?? '',
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{7,25}$/'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'referral_code' => ['nullable', 'string', 'max:24'],
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'You must accept the Terms and Conditions to create an account.',
        ]);

        $submittedCode = strtoupper(trim((string) ($validated['referral_code'] ?? '')));
        if ($submittedCode !== '' && ! $this->referralService->resolveValidReferrer($submittedCode)) {
            return back()->withInput()->withErrors([
                'referral_code' => 'The referral code is invalid, inactive, or the referral programme is currently disabled.',
            ]);
        }

        $effectiveCode = $submittedCode !== ''
            ? $submittedCode
            : $request->session()->get(ReferralService::SESSION_KEY);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'auth_provider' => 'email',
            'status' => 'active',
        ]);
        $user->ensureReferralCode();

        if (! empty($effectiveCode)) {
            $this->referralService->attributeAndProcessRegistration($user, $effectiveCode);
        }
        $this->referralService->clearCapturedCode($request);

        event(new Registered($user));

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice')
            ->with('success', 'Your account has been created! Please verify your email address to access your dashboard.');
    }
}
