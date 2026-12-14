<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function edit(): View
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        $admin->load(['roles', 'permissions']);

        return view('admin.profile.edit', compact('admin'));
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('admin_users', 'email')->ignore($admin->id),
            ],
            'phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{7,25}$/'],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $validated['email'] = strtolower(trim($validated['email']));

        if ($request->hasFile('profile_image')) {
            if ($admin->profile_image && Storage::disk('public')->exists($admin->profile_image)) {
                Storage::disk('public')->delete($admin->profile_image);
            }
            $admin->profile_image = $request->file('profile_image')->store('admin-profiles', 'public');
        }

        $admin->name = $validated['name'];
        $admin->email = $validated['email'];
        $admin->phone = $validated['phone'] ?? null;
        $admin->save();

        $this->activityLog->log(
            module: 'profile',
            description: 'Updated own administrator profile',
            subject: $admin,
            properties: ['email' => $admin->email],
            event: 'profile_updated'
        );

        return back()->with('success', 'Your profile has been updated successfully.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        if (! Hash::check($validated['current_password'], $admin->password)) {
            return back()->withErrors([
                'current_password' => 'Your current password does not match our records.',
            ]);
        }

        $admin->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        $this->activityLog->log(
            module: 'profile',
            description: 'Changed own account password',
            subject: $admin,
            properties: ['email' => $admin->email],
            event: 'password_changed'
        );

        return back()->with('success', 'Your password has been changed successfully.');
    }
}
