<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');

        $preferences = array_merge([
            'orders' => true,
            'bookings' => true,
            'events' => true,
            'promotions' => false,
            'channel_sms' => true,
            'channel_push' => true,
        ], $customer->notification_preferences ?? []);

        $settings = Setting::query()
            ->whereIn('key', ['privacy_policy', 'terms_conditions', 'refund_policy'])
            ->pluck('value', 'key');

        return view('customer.settings', compact('customer', 'preferences', 'settings'));
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');

        $customer->forceFill([
            'notification_preferences' => [
                'orders' => $request->boolean('orders'),
                'bookings' => $request->boolean('bookings'),
                'events' => $request->boolean('events'),
                'promotions' => $request->boolean('promotions'),
                'channel_sms' => $request->boolean('channel_sms'),
                'channel_push' => $request->boolean('channel_push'),
            ],
        ])->save();

        return back()->with('success', 'Notification preferences saved.');
    }
}
