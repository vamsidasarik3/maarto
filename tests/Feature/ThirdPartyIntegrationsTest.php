<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Category;
use App\Models\CustomerDeviceToken;
use App\Models\IdentityVerificationRecord;
use App\Models\IntegrationLog;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\ShipmentRecord;
use App\Models\SmsLog;
use App\Models\User;
use App\Models\WhatsAppMessageLog;
use App\Services\Auth\OtpService;
use App\Services\Integrations\Firebase\FirebaseNotificationService;
use App\Services\Integrations\Google\GoogleMapsService;
use App\Services\Integrations\Google\GoogleOAuthService;
use App\Services\Integrations\Google\GooglePlacesService;
use App\Services\Integrations\Shiprocket\ShiprocketService;
use App\Services\Integrations\SMS\SmsService;
use App\Services\Integrations\Storage\S3StorageService;
use App\Services\Integrations\Surepass\SurepassService;
use App\Services\Integrations\WhatsApp\WhatsAppCloudService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class ThirdPartyIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingSeeder::class, PermissionSeeder::class, AdminUserSeeder::class]);
        Cache::flush();
    }

    public function test_sms_provider_switching_otp_masking_and_error_handling(): void
    {
        // Opt in to the real SmsService for this mocked HTTP integration test
        $this->app->bind(\App\Contracts\SmsGatewayInterface::class, SmsService::class);

        config()->set('integrations.sms.provider', 'smslogin');
        config()->set('integrations.sms.smslogin', [
            'base_url' => 'https://www.smslogin.co/api/send.php',
            'username' => 'MAATRO',
            'api_key' => 'secret_sms_key_123',
            'sender' => 'MAARTO',
            'route' => '1',
            'template_id' => '1707177642432683408',
            'pe_id' => '1701177581478050787',
        ]);
        config()->set('integrations.sms.otp_expiry', 300);
        config()->set('integrations.sms.otp_length', 6);
        config()->set('services.sms.demo_otp_enabled', false);

        Http::fake([
            'https://www.smslogin.co/*' => Http::response(['status' => 'success', 'message_id' => 'sl_123'], 200),
            'https://www.fast2sms.com/*' => Http::response(['return' => true, 'request_id' => 'f2s_456', 'message' => ['Sent']], 200),
        ]);

        /** @var OtpService $otp */
        $otp = app(OtpService::class);
        $record = $otp->send('+919876543210', 'auth', '127.0.0.1');
        $this->assertNotNull($record->id);
        $this->assertDatabaseHas('sms_logs', ['provider' => 'smslogin', 'status' => 'sent', 'provider_message_id' => 'sl_123']);

        // Switch to Fast2SMS
        config()->set('integrations.sms.provider', 'fast2sms');
        config()->set('integrations.sms.fast2sms.api_key', 'f2s_secret_key');
        config()->set('integrations.sms.fast2sms.route', 'otp');

        $res = app(SmsService::class)->sendOtp('+919876543210', '654321', 'auth');
        $this->assertTrue($res['success']);
        $this->assertSame('fast2sms', $res['provider']);
        $this->assertDatabaseHas('sms_logs', ['provider' => 'fast2sms', 'status' => 'sent', 'provider_message_id' => 'f2s_456']);

        // Ensure raw OTP '654321' is NEVER stored in sms_logs or integration_logs
        $this->assertFalse(str_contains(json_encode(SmsLog::all()->toArray()), '654321'));
        $this->assertFalse(str_contains(json_encode(IntegrationLog::all()->toArray()), '654321'));
    }

    public function test_sms_timeout_and_rate_limit_handling(): void
    {
        config()->set('integrations.sms.provider', 'fast2sms');
        config()->set('integrations.sms.fast2sms.api_key', 'f2s_secret_key');
        config()->set('integrations.sms.fast2sms.route', 'otp');

        Http::fake([
            'https://www.fast2sms.com/*' => Http::sequence()
                ->whenEmpty(fn () => throw new ConnectionException('Timeout'))
                ->push(['message' => 'Rate limited'], 429),
        ]);

        // Reset stub sequence explicitly for deterministic testing:
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['https://www.fast2sms.com/*' => fn () => throw new ConnectionException('Timeout')]);
        $timeout = app(SmsService::class)->sendOtp('+919876543210', '111222', 'auth');
        $this->assertFalse($timeout['success']);
        $this->assertSame('timeout', $timeout['status']);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['https://www.fast2sms.com/*' => Http::response(['message' => 'Rate limited'], 429)]);
        $rl = app(SmsService::class)->sendOtp('+919876543210', '111222', 'auth');
        $this->assertSame('rate_limited', $rl['status']);
    }

    public function test_google_maps_places_and_oauth_services(): void
    {
        config()->set('integrations.google.maps_server_key', 'mock_server_key');
        Http::fake([
            'https://maps.googleapis.com/maps/api/geocode/json*' => Http::response([
                'status' => 'OK',
                'results' => [[
                    'formatted_address' => 'Madhapur, Hyderabad, Telangana 500081, India',
                    'place_id' => 'place_hyd_1',
                    'geometry' => ['location' => ['lat' => 17.4483, 'lng' => 78.3915]],
                    'address_components' => [
                        ['long_name' => 'Madhapur', 'types' => ['sublocality_level_1']],
                        ['long_name' => 'Hyderabad', 'types' => ['locality']],
                        ['long_name' => 'Telangana', 'types' => ['administrative_area_level_1']],
                        ['long_name' => '500081', 'types' => ['postal_code']],
                        ['long_name' => 'India', 'types' => ['country']],
                    ],
                ]],
            ], 200),
            'https://maps.googleapis.com/maps/api/place/autocomplete/json*' => Http::response([
                'status' => 'OK',
                'predictions' => [[
                    'place_id' => 'place_hyd_1',
                    'description' => 'Madhapur, Hyderabad',
                    'structured_formatting' => ['main_text' => 'Madhapur', 'secondary_text' => 'Hyderabad'],
                ]],
            ], 200),
        ]);

        $geo = app(GoogleMapsService::class)->reverseGeocode(17.4483, 78.3915);
        $this->assertTrue($geo['success']);
        $this->assertSame('500081', $geo['address']['postal_code']);
        $this->assertSame('Hyderabad', $geo['address']['city']);
        $this->assertSame('Telangana', $geo['address']['state']);

        $ac = app(GooglePlacesService::class)->autocomplete('Madhapur');
        $this->assertTrue($ac['success']);
        $this->assertCount(1, $ac['predictions']);

        // Google OAuth safe registration, linking & unverified block
        $oauth = app(GoogleOAuthService::class);
        $newUser = $oauth->resolveCustomer('gid_1', 'g@example.com', 'Google User', null, true);
        $this->assertSame('gid_1', $newUser->google_id);

        $existing = User::create([
            'name' => 'Existing',
            'email' => 'link@example.com',
            'password' => Hash::make('Pass123!'),
            'status' => 'active',
        ]);

        $this->expectException(RuntimeException::class);
        $oauth->resolveCustomer('gid_2', 'link@example.com', 'Existing', null, false);
    }

    public function test_surepass_sandbox_encrypted_storage_and_expired_token(): void
    {
        config()->set('integrations.surepass.mode', 'sandbox');
        config()->set('integrations.surepass.base_url', 'https://sandbox.surepass.app');
        config()->set('integrations.surepass.token', 'mock_surepass_jwt');

        $user = User::create([
            'name' => 'KYC User', 'email' => 'kyc@example.com', 'phone' => '+919111222333',
            'password' => Hash::make('Pass123!'), 'status' => 'active',
        ]);

        Http::fake([
            'https://sandbox.surepass.app/api/v1/digilocker/initialize' => Http::response([
                'success' => true,
                'data' => ['client_id' => 'dl_client_1', 'url' => 'https://digilocker.example/auth'],
            ], 200),
            'https://sandbox.surepass.app/api/v1/digilocker/status/dl_client_1' => Http::response([
                'success' => true,
                'data' => ['completed' => true, 'xml' => '<should-be-stripped/>'],
            ], 200),
        ]);

        $service = app(SurepassService::class);
        $init = $service->initializeDigiLocker($user, 'https://staging.maarto.com/digilocker/done');
        $this->assertTrue($init['success']);
        $this->assertSame('dl_client_1', $init['client_id']);

        $status = $service->fetchDigiLockerStatus('dl_client_1');
        $this->assertTrue($status['success']);
        $this->assertSame('verified', $status['status']);
        $rec = IdentityVerificationRecord::where('client_id', 'dl_client_1')->firstOrFail();
        $this->assertArrayNotHasKey('xml', $rec->encrypted_response);

        // Expired token returns unauthorized / failed gracefully
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['https://sandbox.surepass.app/*' => Http::response(['message' => 'Token expired'], 401)]);
        $expired = $service->fetchDigiLockerStatus('dl_client_1');
        $this->assertFalse($expired['success']);
        $this->assertSame('expired', $expired['record']->status);
    }

    public function test_firebase_fcm_token_registration_queue_and_invalid_token_cleanup(): void
    {
        Queue::fake();
        $user = User::create([
            'name' => 'Push User', 'email' => 'push@example.com', 'phone' => '+919222333444',
            'phone_verified_at' => now(), 'password' => Hash::make('Pass123!'), 'status' => 'active',
        ]);

        $fcm = app(FirebaseNotificationService::class);
        $dev = $fcm->registerToken('sample_fcm_token_1234567890', $user, 'customer', 'android', 'Pixel');
        $this->assertTrue($dev->is_active);

        $fcm->queueToUser($user, 'order_placed', 'Order Placed', 'Your order is confirmed.');
        Queue::assertPushed(\App\Jobs\Integrations\SendPushNotificationJob::class);
        $this->assertDatabaseHas('notification_logs', ['user_id' => $user->id, 'channel' => 'fcm', 'status' => 'queued']);

        // Simulate missing full credentials -> graceful failure without crashing
        config()->set('integrations.firebase.client_email', '');
        config()->set('integrations.firebase.private_key', '');
        config()->set('integrations.firebase.credentials_path', '');
        $res = $fcm->sendToUser($user->id, 'order_placed', 'Order', 'Body');
        $this->assertSame(1, $res['failed']);
        $this->assertSame(0, $res['sent']);
    }

    public function test_shiprocket_blocks_unpaid_prevents_duplicates_and_handles_webhook(): void
    {
        config()->set('integrations.shiprocket.email', 'api@maarto.com');
        config()->set('integrations.shiprocket.password', 'secret');
        config()->set('integrations.shiprocket.webhook_secret', 'sr_wh_secret');

        $user = User::create([
            'name' => 'Ship User', 'email' => 'ship@example.com', 'phone' => '+919333444555',
            'password' => Hash::make('Pass123!'), 'status' => 'active',
        ]);
        $unpaidOrder = Order::create([
            'order_number' => 'MRT-UNPAID-1', 'user_id' => $user->id,
            'subtotal' => 500, 'total_amount' => 500, 'payable_amount' => 500,
            'payment_method' => 'razorpay', 'payment_status' => 'pending', 'status' => 'pending',
        ]);
        $paidOrder = Order::create([
            'order_number' => 'MRT-PAID-1', 'user_id' => $user->id,
            'address_snapshot' => ['recipient_name' => 'Ship User', 'phone' => '9333444555', 'address_line_1' => 'Rd 1', 'city' => 'Hyderabad', 'state' => 'Telangana', 'postal_code' => '500081', 'country' => 'India'],
            'subtotal' => 500, 'total_amount' => 500, 'payable_amount' => 500,
            'payment_method' => 'razorpay', 'payment_status' => 'paid', 'status' => 'confirmed',
        ]);

        $sr = app(ShiprocketService::class);
        $blocked = $sr->createShipmentForOrder($unpaidOrder);
        $this->assertFalse($blocked['success']);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'sr_jwt_1'], 200),
            'https://apiv2.shiprocket.in/v1/external/orders/create/adhoc' => Http::response(['order_id' => 111, 'shipment_id' => 222, 'status' => 'NEW'], 200),
        ]);

        $created = $sr->createShipmentForOrder($paidOrder);
        $this->assertTrue($created['success']);
        $this->assertSame('222', $created['shipment']->shipment_id);

        // Duplicate call returns existing record without hitting API again
        $dup = $sr->createShipmentForOrder($paidOrder);
        $this->assertSame($created['shipment']->id, $dup['shipment']->id);
        $this->assertSame(1, ShipmentRecord::where('order_id', $paidOrder->id)->count());

        // Webhook invalid token rejected
        $this->postJson(route('webhooks.shiprocket'), ['order_id' => 'MRT-PAID-1', 'current_status' => 'Delivered'], ['x-api-key' => 'wrong'])
            ->assertStatus(401);

        // Webhook valid token updates order status
        $this->postJson(route('webhooks.shiprocket'), ['order_id' => 'MRT-PAID-1', 'awb' => 'AWB123', 'current_status' => 'Delivered'], ['x-api-key' => 'sr_wh_secret'])
            ->assertStatus(200);
        $this->assertSame('delivered', $paidOrder->fresh()->status);
    }

    public function test_s3_storage_validation_signed_url_and_deletion(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config()->set('integrations.s3.disk', 'local');

        $storage = app(S3StorageService::class);
        $img = UploadedFile::fake()->image('avatar.png', 200, 200);
        $imgPath = $storage->uploadImage($img, 'avatars');
        Storage::disk('public')->assertExists($imgPath);
        $this->assertTrue($storage->delete($imgPath, false));

        $pdf = UploadedFile::fake()->create('kyc.pdf', 100, 'application/pdf');
        $docPath = $storage->uploadDocument($pdf, 'kyc');
        Storage::disk('local')->assertExists($docPath);
        $signedUrl = $storage->temporaryUrl($docPath, 10);
        $this->assertStringContainsString('signature=', $signedUrl);

        // Disallowed MIME type rejected
        $this->expectException(InvalidArgumentException::class);
        $storage->uploadImage(UploadedFile::fake()->create('bad.exe', 10, 'application/x-msdownload'), 'avatars');
    }

    public function test_whatsapp_cloud_api_consent_webhook_signature_and_admin_panel(): void
    {
        Queue::fake();
        config()->set('integrations.whatsapp.access_token', 'wa_mock_token');
        config()->set('integrations.whatsapp.phone_number_id', '123456789');
        config()->set('integrations.whatsapp.verify_token', 'verify_abc');
        config()->set('integrations.whatsapp.app_secret', 'app_secret_xyz');

        $wa = app(WhatsAppCloudService::class);
        $userOptOut = User::create([
            'name' => 'No WA', 'email' => 'nowa@example.com', 'phone' => '+919444555666',
            'notification_preferences' => ['whatsapp' => false], 'password' => Hash::make('Pass123!'), 'status' => 'active',
        ]);
        $logDenied = $wa->queueTemplate('+919444555666', 'order_confirmation', ['MRT-1'], $userOptOut);
        $this->assertSame('failed', $logDenied->status);

        // Webhook GET handshake
        $this->get(route('webhooks.whatsapp.verify', ['hub_mode' => 'subscribe', 'hub_verify_token' => 'verify_abc', 'hub_challenge' => '12345']))
            ->assertStatus(200)->assertSee('12345');

        // Webhook POST invalid signature rejected
        $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [['id' => 'wamid.in.1', 'from' => '919444555666', 'type' => 'text']]]]]]]]);
        $this->call('POST', route('webhooks.whatsapp.handle'), [], [], [], ['HTTP_X-Hub-Signature-256' => 'sha256=bad', 'CONTENT_TYPE' => 'application/json'], $body)
            ->assertStatus(403);

        // Valid signature processed & idempotent on duplicate
        $sig = 'sha256=' . hash_hmac('sha256', $body, 'app_secret_xyz');
        $this->call('POST', route('webhooks.whatsapp.handle'), [], [], [], ['HTTP_X-Hub-Signature-256' => $sig, 'CONTENT_TYPE' => 'application/json'], $body)
            ->assertStatus(200)->assertJsonPath('processed', 1);
        $this->call('POST', route('webhooks.whatsapp.handle'), [], [], [], ['HTTP_X-Hub-Signature-256' => $sig, 'CONTENT_TYPE' => 'application/json'], $body)
            ->assertStatus(200)->assertJsonPath('processed', 0);
        $this->assertSame(1, WhatsAppMessageLog::where('wamid', 'wamid.in.1')->count());

        // Admin Integrations page hides all secrets
        $admin = AdminUser::firstOrFail();
        $this->actingAs($admin, 'admin')
            ->get(route('admin.integrations.index'))
            ->assertStatus(200)
            ->assertSee('Third-Party API Integrations')
            ->assertDontSee('wa_mock_token')
            ->assertDontSee('app_secret_xyz')
            ->assertDontSee('mock_surepass_jwt');
    }
}
