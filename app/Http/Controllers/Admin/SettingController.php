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
        ]);

        $validated['maintenance_mode'] = $request->boolean('maintenance_mode') ? '1' : '0';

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
