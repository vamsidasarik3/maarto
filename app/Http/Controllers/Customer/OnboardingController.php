<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
                ->with('info', 'Onboarding skipped. You can complete your profile and city anytime from your dashboard.');
        }

        $isSyntheticEmail = str_ends_with((string) $customer->email, '@phone.maarto.local');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'default_city' => ['required', 'string', 'max:120'],
        ];

        if ($isSyntheticEmail || $request->filled('email')) {
            $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
            $rules['email'] = [
                $isSyntheticEmail ? 'required' : 'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($customer->id),
            ];
        }

        $validated = $request->validate($rules);

        $customer->name = $validated['name'];
        $customer->default_city = $validated['default_city'];
        if (! empty($validated['email'])) {
            $customer->email = $validated['email'];
        }
        $customer->onboarding_completed_at = now();
        $customer->save();

        return redirect()->route('browse')
            ->with('success', 'Welcome to Maarto! Explore services available in ' . $customer->default_city . '.');
    }
}
