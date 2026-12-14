<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Admin\ActivityLogService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function showForgotForm(): View
    {
        return view('admin.auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $status = Password::broker('admins')->sendResetLink(
            $request->only('email')
        );

        if ($status === Password::RESET_LINK_SENT) {
            $admin = AdminUser::where('email', Str::lower(trim($request->string('email'))))->first();
            if ($admin) {
                $this->activityLog->log(
                    module: 'auth',
                    description: 'Password reset link requested',
                    subject: $admin,
                    properties: ['email' => $admin->email],
                    causer: $admin,
                    event: 'password_reset_requested'
                );
            }

            return back()->with('success', __($status));
        }

        // Return generic message or throttled message to avoid account enumeration
        if ($status === Password::RESET_THROTTLED) {
            return back()->withErrors(['email' => __($status)]);
        }

        return back()->with('success', 'If an active administrator account matches that email, a password reset link has been sent.');
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('admin.auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::broker('admins')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (AdminUser $admin, string $password) {
                $admin->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($admin));

                $this->activityLog->log(
                    module: 'auth',
                    description: 'Administrator password was reset',
                    subject: $admin,
                    properties: ['email' => $admin->email],
                    causer: $admin,
                    event: 'password_reset'
                );
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('admin.login')->with('success', __($status))
            : back()->withInput($request->only('email'))->withErrors(['email' => [__($status)]]);
    }
}
