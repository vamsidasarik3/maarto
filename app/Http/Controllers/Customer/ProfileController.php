<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $customer = $request->user('web');

        return view('customer.profile', compact('customer'));
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');

        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($customer->id),
            ],
            'phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]{7,25}$/'],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if ($request->hasFile('profile_image')) {
            if ($customer->profile_image && Storage::disk('public')->exists($customer->profile_image)) {
                Storage::disk('public')->delete($customer->profile_image);
            }
            $customer->profile_image = $request->file('profile_image')->store('customer-profiles', 'public');
        }

        $emailChanged = $customer->email !== $validated['email'];

        $customer->name = $validated['name'];
        $customer->email = $validated['email'];
        $customer->phone = $validated['phone'] ?? null;

        if ($emailChanged) {
            $customer->email_verified_at = null;
        }

        $customer->save();

        if ($emailChanged) {
            $customer->sendEmailVerificationNotification();

            return redirect()->route('verification.notice')
                ->with('warning', 'Your email address was updated. Please verify your new email address.');
        }

        return back()->with('success', 'Your profile has been updated successfully.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');

        $rules = [
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ];

        if ($customer->hasPassword()) {
            $rules['current_password'] = ['required', 'string'];
        }

        $validated = $request->validate($rules);

        if ($customer->hasPassword() && ! Hash::check($validated['current_password'], $customer->password)) {
            return back()->withErrors([
                'current_password' => 'Your current password does not match our records.',
            ]);
        }

        $customer->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        return back()->with('success', 'Your password has been updated successfully.');
    }
}
