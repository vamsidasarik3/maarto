<?php

namespace App\Http\Controllers\Customer\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect(): RedirectResponse
    {
        if (! $this->isConfigured()) {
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
        if (! $this->isConfigured()) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Google Sign-In is not configured yet.']);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Google authentication failed or was cancelled. Please try again.']);
        }

        $googleId = $googleUser->getId();
        $email = Str::lower(trim((string) $googleUser->getEmail()));
        $name = trim((string) ($googleUser->getName() ?: 'Customer'));
        $avatar = $googleUser->getAvatar();
        $raw = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : ($googleUser->user ?? []);
        $isEmailVerified = (bool) ($raw['email_verified'] ?? $raw['verified_email'] ?? false);

        if (empty($googleId) || empty($email)) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Unable to retrieve your email address from Google.']);
        }

        // 1. Check by existing Google ID association
        $user = User::withTrashed()->where('google_id', $googleId)->first();

        if (! $user) {
            // 2. Check by existing email — ONLY link if Google verified the email
            $existingByEmail = User::withTrashed()->where('email', $email)->first();

            if ($existingByEmail) {
                if (! $isEmailVerified) {
                    return redirect()->route('login')
                        ->withErrors(['email' => 'Your Google email address must be verified before it can be linked to an existing account.']);
                }

                if ($existingByEmail->trashed() || ! $existingByEmail->isActive()) {
                    return redirect()->route('login')
                        ->withErrors(['email' => 'Your account is inactive or suspended. Please contact support.']);
                }

                // Prevent linking a different Google account if one is already linked
                if (! empty($existingByEmail->google_id) && $existingByEmail->google_id !== $googleId) {
                    return redirect()->route('login')
                        ->withErrors(['email' => 'This email address is already linked to a different Google account.']);
                }

                DB::transaction(function () use ($existingByEmail, $googleId, $avatar, $isEmailVerified) {
                    $existingByEmail->forceFill([
                        'google_id' => $googleId,
                        'avatar' => $existingByEmail->avatar ?: $avatar,
                        'email_verified_at' => $existingByEmail->email_verified_at ?: ($isEmailVerified ? now() : null),
                    ])->save();
                });

                $user = $existingByEmail;
            } else {
                // 3. Create a brand new customer account
                $user = DB::transaction(function () use ($name, $email, $googleId, $avatar, $isEmailVerified) {
                    return User::create([
                        'name' => $name,
                        'email' => $email,
                        'google_id' => $googleId,
                        'avatar' => $avatar,
                        'auth_provider' => 'google',
                        'password' => null,
                        'status' => 'active',
                        'email_verified_at' => $isEmailVerified ? now() : null,
                    ]);
                });
            }
        }

        if ($user->trashed() || ! $user->isActive()) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Your account is inactive or suspended. Please contact support.']);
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

    private function isConfigured(): bool
    {
        return ! empty(config('services.google.client_id'))
            && ! empty(config('services.google.client_secret'))
            && ! empty(config('services.google.redirect'));
    }
}
