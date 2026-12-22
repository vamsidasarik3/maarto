<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\ActivityLogService;
use App\Services\Admin\SettingsService;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function __construct(
        private readonly SettingsService $settingsService,
        private readonly ActivityLogService $activityLog
    ) {
    }

    public function index(): View
    {
        $groupedSettings = $this->settingsService->grouped();
        $timezones = DateTimeZone::listIdentifiers();

        return view('admin.settings.index', compact('groupedSettings', 'timezones'));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'app_name' => ['required', 'string', 'max:100'],
            'app_url' => ['required', 'url', 'max:255'],
            'support_email' => ['required', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:30'],
            'default_timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'default_language' => ['required', Rule::in(['en'])],
            'date_format' => ['required', Rule::in(['d M Y', 'Y-m-d', 'd/m/Y', 'm/d/Y'])],
            'time_format' => ['required', Rule::in(['h:i A', 'H:i'])],
            'currency' => ['required', Rule::in(['INR', 'USD', 'EUR', 'GBP'])],
            'maintenance_mode' => ['nullable', 'boolean'],
            'default_pagination' => ['required', 'integer', 'min:5', 'max:100'],
            'file_upload_limit_mb' => ['required', 'integer', 'min:1', 'max:20'],
            'default_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'default_delivery_charge' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'free_delivery_threshold' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'other_charges' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'delivery_mode' => ['nullable', Rule::in(['flat', 'flat_or_threshold', 'free'])],
            'pincode_delivery_rules' => ['nullable', 'json'],
            'payment_cod_enabled' => ['nullable', 'boolean'],
            'payment_razorpay_enabled' => ['nullable', 'boolean'],
            'payment_wallet_enabled' => ['nullable', 'boolean'],
            'referral_checkout_benefit_enabled' => ['nullable', 'boolean'],
            'referral_checkout_discount_type' => ['nullable', Rule::in(['fixed', 'percent'])],
            'referral_checkout_discount_value' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'referral_checkout_min_order' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        $validated['maintenance_mode'] = $request->boolean('maintenance_mode') ? '1' : '0';
        if ($request->has('default_tax_rate')) {
            $validated['payment_cod_enabled'] = $request->boolean('payment_cod_enabled') ? '1' : '0';
            $validated['payment_razorpay_enabled'] = $request->boolean('payment_razorpay_enabled') ? '1' : '0';
            $validated['payment_wallet_enabled'] = $request->boolean('payment_wallet_enabled') ? '1' : '0';
            $validated['referral_checkout_benefit_enabled'] = $request->boolean('referral_checkout_benefit_enabled') ? '1' : '0';
        }
        foreach (['default_tax_rate', 'default_delivery_charge', 'free_delivery_threshold', 'other_charges', 'delivery_mode', 'pincode_delivery_rules', 'payment_cod_enabled', 'payment_razorpay_enabled', 'payment_wallet_enabled', 'referral_checkout_benefit_enabled', 'referral_checkout_discount_type', 'referral_checkout_discount_value', 'referral_checkout_min_order'] as $optKey) {
            if (! array_key_exists($optKey, $validated) || $validated[$optKey] === null) {
                unset($validated[$optKey]);
            }
        }

        $changes = $this->settingsService->updateMany($validated);

        if (! empty($changes)) {
            $this->activityLog->log(
                module: 'settings',
                description: 'Updated application settings',
                properties: ['changed_keys' => array_keys($changes), 'changes' => $changes],
                event: 'updated'
            );
        }

        return back()->with('success', 'Application settings saved successfully.');
    }
}
