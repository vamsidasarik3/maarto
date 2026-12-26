<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');

        if (! $customer->needsOnboarding()) {
            return redirect()->route('dashboard');
        }

        return view('customer.onboarding', compact('customer'));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');

        if ($request->boolean('skip')) {
            $customer->forceFill(['onboarding_completed_at' => now()])->save();

            return redirect()->route('dashboard')
                ->with('info', 'You can complete your profile anytime from My Profile.');
        }

        $emailInput = Str::lower(trim((string) $request->input('email', '')));
        $request->merge([
            'email' => $emailInput !== '' ? $emailInput : null,
            'name' => trim((string) $request->input('name', '')) ?: null,
            'default_city' => trim((string) $request->input('default_city', '')) ?: null,
        ]);

        // ALL profile completion fields are optional for mobile-number-first users
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => [
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($customer->id),
            ],
            'default_city' => ['nullable', 'string', 'max:120'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:male,female,other,prefer_not_to_say'],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if ($request->hasFile('profile_image')) {
            if ($customer->profile_image && Storage::disk('public')->exists($customer->profile_image)) {
                Storage::disk('public')->delete($customer->profile_image);
            }
            $customer->profile_image = $request->file('profile_image')->store('customer-profiles', 'public');
        }

        if (! empty($validated['name'])) {
            $customer->name = $validated['name'];
        }
        if (array_key_exists('email', $validated) && ! empty($validated['email'])) {
            $emailChanged = $customer->email !== $validated['email'];
            $customer->email = $validated['email'];
            if ($emailChanged) {
                $customer->email_verified_at = null;
            }
        }
        if (! empty($validated['default_city'])) {
            $customer->default_city = $validated['default_city'];
        }
        if (! empty($validated['date_of_birth'])) {
            $customer->date_of_birth = $validated['date_of_birth'];
        }
        if (! empty($validated['gender'])) {
            $customer->gender = $validated['gender'];
        }

        $customer->onboarding_completed_at = now();
        $customer->save();

        return redirect()->route('dashboard')
            ->with('success', 'Welcome to Maarto! Your profile has been saved.');
    }
}
