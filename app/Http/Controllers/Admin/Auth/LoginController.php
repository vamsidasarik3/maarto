<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function showLoginForm(): View
    {
        return view('admin.auth.login');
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

        $admin = AdminUser::withTrashed()->where('email', $email)->first();

        if ($admin && ($admin->trashed() || ! $admin->isActive())) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => 'This administrator account is inactive or unavailable.',
            ]);
        }

        $remember = $request->boolean('remember');

        if (! Auth::guard('admin')->attempt([
            'email' => $email,
            'password' => $credentials['password'],
            'status' => 'active',
        ], $remember)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($throttleKey);

        $request->session()->regenerate();

        /** @var AdminUser $authenticatedAdmin */
        $authenticatedAdmin = Auth::guard('admin')->user();
        $authenticatedAdmin->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        $this->activityLog->log(
            module: 'auth',
            description: 'Administrator signed in',
            subject: $authenticatedAdmin,
            properties: ['email' => $authenticatedAdmin->email],
            causer: $authenticatedAdmin,
            event: 'login'
        );

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();

        if ($admin instanceof AdminUser) {
            $this->activityLog->log(
                module: 'auth',
                description: 'Administrator signed out',
                subject: $admin,
                properties: ['email' => $admin->email],
                causer: $admin,
                event: 'logout'
            );
        }

        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('success', 'You have been signed out successfully.');
    }

    private function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower($request->string('email')) . '|' . $request->ip());
    }
}
