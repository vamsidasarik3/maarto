<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IntegrationLog;
use App\Services\Admin\ActivityLogService;
use App\Services\Admin\SettingsService;
use App\Services\Integrations\Firebase\FirebaseNotificationService;
use App\Services\Integrations\Google\GoogleMapsService;
use App\Services\Integrations\Google\GoogleOAuthService;
use App\Services\Integrations\Shiprocket\ShiprocketService;
use App\Services\Integrations\SMS\Fast2SmsProvider;
use App\Services\Integrations\SMS\SmsLoginProvider;
use App\Services\Integrations\SMS\SmsService;
use App\Services\Integrations\Storage\S3StorageService;
use App\Services\Integrations\Surepass\SurepassService;
use App\Services\Integrations\WhatsApp\WhatsAppCloudService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    public const TOGGLEABLE_KEYS = [
        'sms', 'google_maps', 'google_oauth', 'surepass',
        'firebase', 'shiprocket', 'aws_s3', 'whatsapp',
    ];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly ActivityLogService $activityLog
    ) {
    }

    public function index(
        SmsService $sms,
        SmsLoginProvider $smsLogin,
        Fast2SmsProvider $fast2Sms,
        GoogleMapsService $maps,
        GoogleOAuthService $oauth,
        SurepassService $surepass,
        FirebaseNotificationService $firebase,
        ShiprocketService $shiprocket,
        S3StorageService $s3,
        WhatsAppCloudService $whatsapp
    ): View {
        $integrations = [
            $this->buildCard('sms', 'Customer OTP SMS (' . strtoupper($sms->activeProviderName()) . ')', $sms->activeProviderName(),
                $smsLogin->isConfigured() || $fast2Sms->isConfigured(),
                $this->missingList([
                    'SMSLOGIN_API_KEY' => config('integrations.sms.smslogin.api_key'),
                    'SMSLOGIN_TEMPLATE_ID' => config('integrations.sms.smslogin.template_id'),
                    'FAST2SMS_API_KEY' => config('integrations.sms.fast2sms.api_key'),
                ])
            ),
            $this->buildCard('google_maps', 'Google Maps & Places API', 'browser+server',
                $maps->isConfigured(),
                $this->missingList([
                    'GOOGLE_MAPS_API_KEY' => config('integrations.google.maps_browser_key'),
                    'GOOGLE_MAPS_SERVER_API_KEY' => config('integrations.google.maps_server_key'),
                ])
            ),
            $this->buildCard('google_oauth', 'Google OAuth (Social Login)', 'oauth2',
                $oauth->isConfigured(),
                $this->missingList([
                    'GOOGLE_CLIENT_ID' => config('services.google.client_id'),
                    'GOOGLE_CLIENT_SECRET' => config('services.google.client_secret'),
                    'GOOGLE_REDIRECT_URI' => config('services.google.redirect'),
                ])
            ),
            $this->buildCard('surepass', 'Surepass Identity Verification', $surepass->mode(),
                $surepass->isConfigured(),
                $this->missingList([
                    'SUREPASS_BASE_URL' => config('integrations.surepass.base_url'),
                    'SUREPASS_TOKEN' => config('integrations.surepass.token'),
                ])
            ),
            $this->buildCard('firebase', 'Firebase Cloud Messaging (FCM)', 'http_v1',
                $firebase->isConfigured(),
                $this->missingList([
                    'FIREBASE_PROJECT_ID' => config('integrations.firebase.project_id'),
                    'FIREBASE_CLIENT_EMAIL' => config('integrations.firebase.client_email'),
                    'FIREBASE_PRIVATE_KEY' => config('integrations.firebase.private_key'),
                ])
            ),
            $this->buildCard('shiprocket', 'Shiprocket Delivery & Tracking', $shiprocket->mode(),
                $shiprocket->isConfigured(),
                $this->missingList([
                    'SHIPROCKET_EMAIL' => config('integrations.shiprocket.email'),
                    'SHIPROCKET_PASSWORD' => config('integrations.shiprocket.password'),
                    'SHIPROCKET_WEBHOOK_SECRET' => config('integrations.shiprocket.webhook_secret'),
                ])
            ),
            $this->buildCard('aws_s3', 'AWS S3 File & Media Storage', $s3->activeDisk(),
                $s3->isS3Configured(),
                $this->missingList([
                    'AWS_ACCESS_KEY_ID' => config('integrations.s3.access_key_id'),
                    'AWS_SECRET_ACCESS_KEY' => config('integrations.s3.secret_access_key'),
                    'AWS_BUCKET' => config('integrations.s3.bucket'),
                ])
            ),
            $this->buildCard('whatsapp', 'WhatsApp Business Cloud API', (string) config('integrations.whatsapp.provider', 'cloud_api'),
                $whatsapp->isConfigured(),
                $this->missingList([
                    'WHATSAPP_ACCESS_TOKEN' => config('integrations.whatsapp.access_token'),
                    'WHATSAPP_PHONE_NUMBER_ID' => config('integrations.whatsapp.phone_number_id'),
                    'WHATSAPP_BUSINESS_ACCOUNT_ID' => config('integrations.whatsapp.business_account_id'),
                    'WHATSAPP_VERIFY_TOKEN' => config('integrations.whatsapp.verify_token'),
                    'WHATSAPP_APP_SECRET' => config('integrations.whatsapp.app_secret'),
                ])
            ),
            $this->buildCard('razorpay', 'Razorpay Payments', (string) config('services.razorpay.mode', 'sandbox'),
                filled(config('services.razorpay.key_id')) && filled(config('services.razorpay.key_secret')),
                $this->missingList([
                    'RAZORPAY_WEBHOOK_SECRET' => config('services.razorpay.webhook_secret'),
                ]),
                false
            ),
        ];

        $recentLogs = IntegrationLog::query()->latest('created_at')->limit(30)->get();

        return view('admin.integrations.index', compact('integrations', 'recentLogs'));
    }

    public function toggle(Request $request, string $integration): RedirectResponse
    {
        $validated = validator(['integration' => $integration], [
            'integration' => ['required', Rule::in(self::TOGGLEABLE_KEYS)],
        ])->validate();

        $key = 'integration_' . $validated['integration'] . '_enabled';
        $enabled = $request->boolean('enabled') ? '1' : '0';

        $this->settings->updateMany([$key => $enabled]);
        $this->activityLog->log(
            module: 'settings',
            description: ($enabled === '1' ? 'Enabled' : 'Disabled') . " integration: {$integration}",
            properties: ['integration' => $integration, 'enabled' => $enabled === '1'],
            event: 'updated'
        );

        return back()->with('success', strtoupper($integration) . ' integration ' . ($enabled === '1' ? 'enabled' : 'disabled') . '.');
    }

    private function buildCard(
        string $key,
        string $name,
        string $environment,
        bool $configured,
        array $missingKeys,
        bool $toggleable = true
    ): array {
        $enabledSetting = $this->settings->get("integration_{$key}_enabled");
        $enabled = $enabledSetting === null ? true : filter_var($enabledSetting, FILTER_VALIDATE_BOOLEAN);

        return [
            'key' => $key,
            'name' => $name,
            'environment' => $environment,
            'enabled' => $enabled,
            'toggleable' => $toggleable,
            'configured' => $configured,
            'missing_keys' => $missingKeys,
            'last_success' => Cache::get("integration_status:{$key}:last_success"),
            'last_error' => Cache::get("integration_status:{$key}:last_error"),
        ];
    }

    private function missingList(array $map): array
    {
        return array_keys(array_filter($map, fn ($v) => blank($v)));
    }
}
