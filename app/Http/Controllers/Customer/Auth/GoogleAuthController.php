<?php

namespace App\Http\Controllers\Customer\Auth;

use App\Http\Controllers\Controller;
use App\Services\Integrations\Google\GoogleOAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    public function __construct(private readonly GoogleOAuthService $oauth)
    {
    }

    public function redirect(): RedirectResponse
    {
        if (! $this->oauth->isConfigured()) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Google Sign-In is not configured yet. Please contact the administrator.']);
        }

        return Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email'])
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! $this->oauth->isConfigured()) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Google Sign-In is not configured yet.']);
        }

        if ($request->filled('error')) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Google Sign-In was cancelled.']);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Google authentication failed or state validation expired. Please try again.']);
        }

        $raw = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : ($googleUser->user ?? []);
        $isEmailVerified = (bool) ($raw['email_verified'] ?? $raw['verified_email'] ?? false);

        try {
            $user = $this->oauth->resolveCustomer(
                (string) $googleUser->getId(),
                (string) $googleUser->getEmail(),
                (string) ($googleUser->getName() ?: 'Customer'),
                $googleUser->getAvatar(),
                $isEmailVerified
            );
        } catch (Throwable $e) {
            return redirect()->route('login')->withErrors(['email' => $e->getMessage()]);
        }

        Auth::guard('web')->login($user, true);
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('warning', 'Please verify your email address to access your dashboard.');
        }

        return redirect()->intended(route('dashboard'));
    }
}
