<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OtpService;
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

    public function update(Request $request, OtpService $otpService): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');

        $normalizedPhone = $request->filled('phone')
            ? $otpService->normalizePhone((string) $request->input('phone'))
            : null;
        $rawEmail = Str::lower(trim((string) $request->input('email', '')));

        $request->merge([
            'email' => $rawEmail !== '' ? $rawEmail : null,
            'phone' => $normalizedPhone,
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($customer->id),
            ],
            'phone' => [
                'nullable',
                'string',
                'max:25',
                'regex:/^[0-9+\-\s()]{7,25}$/',
                Rule::unique('users', 'phone')->ignore($customer->id),
            ],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:male,female,other,prefer_not_to_say'],
            'default_city' => ['nullable', 'string', 'max:120'],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_profile_image' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('remove_profile_image') && ! $request->hasFile('profile_image')) {
            if ($customer->profile_image && Storage::disk('public')->exists($customer->profile_image)) {
                Storage::disk('public')->delete($customer->profile_image);
            }
            $customer->profile_image = null;
        }

        if ($request->hasFile('profile_image')) {
            if ($customer->profile_image && Storage::disk('public')->exists($customer->profile_image)) {
                Storage::disk('public')->delete($customer->profile_image);
            }
            $customer->profile_image = $request->file('profile_image')->store('customer-profiles', 'public');
        }

        $newEmail = $validated['email'] ?? null;
        $emailChanged = ($customer->display_email ?: null) !== $newEmail;
        $phoneChanged = ($customer->phone ?: null) !== ($validated['phone'] ?: null);

        $customer->name = $validated['name'];
        $customer->email = $newEmail;
        $customer->phone = $validated['phone'] ?? null;
        $customer->date_of_birth = $validated['date_of_birth'] ?? null;
        $customer->gender = $validated['gender'] ?? null;
        $customer->default_city = $validated['default_city'] ?? $customer->default_city;

        if ($emailChanged) {
            $customer->email_verified_at = null;
        }

        if ($phoneChanged) {
            $customer->phone_verified_at = null;
        }

        $customer->save();

        if ($emailChanged && $newEmail && ! $customer->hasVerifiedPhone()) {
            try {
                $customer->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
            }

            return redirect()->route('verification.notice')
                ->with('warning', 'Your email address was updated. Please verify your new email address.');
        }

        if ($emailChanged && $newEmail) {
            try {
                $customer->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
            }
        }

        $message = $phoneChanged && $customer->phone
            ? 'Your profile was updated. Your mobile number verification status has been reset until verified.'
            : 'Your profile has been updated successfully.';

        return back()->with('success', $message);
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
