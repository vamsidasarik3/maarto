<?php

$surepassMode = strtolower(trim((string) env('SUREPASS_MODE', 'sandbox')));
if (! in_array($surepassMode, ['sandbox', 'production'], true)) {
    $surepassMode = 'sandbox';
}

$shiprocketMode = strtolower(trim((string) env('SHIPROCKET_MODE', 'sandbox')));
if (! in_array($shiprocketMode, ['sandbox', 'production'], true)) {
    $shiprocketMode = 'sandbox';
}

$smsProvider = strtolower(trim((string) env('SMS_PROVIDER', env('SMS_DRIVER', 'log'))));
if (! in_array($smsProvider, ['smslogin', 'fast2sms', 'log'], true)) {
    $smsProvider = 'log';
}

return [

    'sms' => [
        'provider' => $smsProvider,
        'otp_expiry' => (int) env('SMS_OTP_EXPIRY', 300),
        'otp_resend_interval' => (int) env('SMS_OTP_RESEND_INTERVAL', 60),
        'otp_max_attempts' => (int) env('SMS_OTP_MAX_ATTEMPTS', 5),
        'otp_length' => max(4, min(8, (int) env('SMS_OTP_LENGTH', 6))),
        'timeout' => (int) env('SMS_TIMEOUT', 10),
        'smslogin' => [
            'base_url' => (string) env('SMSLOGIN_BASE_URL', 'https://www.smslogin.co/api/send.php'),
            'username' => (string) env('SMSLOGIN_USERNAME', ''),
            'api_key' => (string) env('SMSLOGIN_API_KEY', ''),
            'sender' => (string) env('SMSLOGIN_SENDER', ''),
            'route' => (string) env('SMSLOGIN_ROUTE', '1'),
            'template_id' => (string) env('SMSLOGIN_TEMPLATE_ID', ''),
            'pe_id' => (string) env('SMSLOGIN_PE_ID', ''),
        ],
        'fast2sms' => [
            'base_url' => (string) env('FAST2SMS_BASE_URL', 'https://www.fast2sms.com/dev/bulkV2'),
            'api_key' => (string) env('FAST2SMS_API_KEY', ''),
            'route' => (string) env('FAST2SMS_ROUTE', 'dlt'),
            'sender_id' => (string) env('FAST2SMS_SENDER_ID', ''),
            'message_id' => (string) env('FAST2SMS_MESSAGE_ID', ''),
        ],
    ],

    'google' => [
        'maps_browser_key' => (string) env('GOOGLE_MAPS_API_KEY', ''),
        'maps_server_key' => (string) env('GOOGLE_MAPS_SERVER_API_KEY', env('GOOGLE_MAPS_API_KEY', '')),
        'map_id' => (string) env('GOOGLE_MAPS_MAP_ID', ''),
        'timeout' => (int) env('GOOGLE_API_TIMEOUT', 10),
    ],

    'surepass' => [
        'mode' => $surepassMode,
        'sandbox_base_url' => rtrim((string) env('SUREPASS_BASE_URL', 'https://sandbox.surepass.app'), '/'),
        'production_base_url' => rtrim((string) env('SUREPASS_PRODUCTION_BASE_URL', 'https://kyc-api.surepass.io'), '/'),
        'base_url' => rtrim(
            $surepassMode === 'production'
                ? (string) env('SUREPASS_PRODUCTION_BASE_URL', 'https://kyc-api.surepass.io')
                : (string) env('SUREPASS_BASE_URL', 'https://sandbox.surepass.app'),
            '/'
        ),
        'token' => (string) env('SUREPASS_TOKEN', ''),
        'digilocker_redirect' => (string) env('SUREPASS_DIGILOCKER_REDIRECT', ''),
        'timeout' => (int) env('SUREPASS_TIMEOUT', 15),
    ],

    'firebase' => [
        'project_id' => (string) env('FIREBASE_PROJECT_ID', ''),
        'private_key_id' => (string) env('FIREBASE_PRIVATE_KEY_ID', ''),
        'client_email' => (string) env('FIREBASE_CLIENT_EMAIL', ''),
        'private_key' => str_replace('\\n', "\n", (string) env('FIREBASE_PRIVATE_KEY', '')),
        'credentials_path' => (string) env('FIREBASE_CREDENTIALS_PATH', ''),
        'timeout' => (int) env('FIREBASE_TIMEOUT', 10),
    ],

    'shiprocket' => [
        'mode' => $shiprocketMode,
        'email' => (string) env('SHIPROCKET_EMAIL', ''),
        'password' => (string) env('SHIPROCKET_PASSWORD', ''),
        'base_url' => rtrim((string) env('SHIPROCKET_BASE_URL', 'https://apiv2.shiprocket.in/v1/external'), '/'),
        'webhook_secret' => (string) env('SHIPROCKET_WEBHOOK_SECRET', ''),
        'pickup_location' => (string) env('SHIPROCKET_PICKUP_LOCATION', 'Primary'),
        'timeout' => (int) env('SHIPROCKET_TIMEOUT', 15),
    ],

    's3' => [
        'disk' => (string) env('FILESYSTEM_DISK', 'local'),
        'region' => (string) env('AWS_DEFAULT_REGION', 'ap-south-1'),
        'bucket' => (string) env('AWS_BUCKET', ''),
        'access_key_id' => (string) env('AWS_ACCESS_KEY_ID', ''),
        'secret_access_key' => (string) env('AWS_SECRET_ACCESS_KEY', ''),
        'use_path_style_endpoint' => (bool) env('AWS_USE_PATH_STYLE_ENDPOINT', false),
        'max_image_kb' => (int) env('UPLOAD_MAX_IMAGE_KB', 5120),
        'max_document_kb' => (int) env('UPLOAD_MAX_DOCUMENT_KB', 10240),
        'temp_url_minutes' => (int) env('S3_TEMP_URL_MINUTES', 15),
    ],

    'whatsapp' => [
        'provider' => (string) env('WHATSAPP_PROVIDER', 'cloud_api'),
        'business_number' => (string) env('WHATSAPP_NUMBER', ''),
        'access_token' => (string) env('WHATSAPP_ACCESS_TOKEN', ''),
        'phone_number_id' => (string) env('WHATSAPP_PHONE_NUMBER_ID', ''),
        'business_account_id' => (string) env('WHATSAPP_BUSINESS_ACCOUNT_ID', ''),
        'verify_token' => (string) env('WHATSAPP_VERIFY_TOKEN', ''),
        'app_secret' => (string) env('WHATSAPP_APP_SECRET', ''),
        'graph_version' => (string) env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 12),
        'templates' => [
            'otp_verification' => 'maarto_otp_verification',
            'order_confirmation' => 'maarto_order_confirmation',
            'payment_confirmation' => 'maarto_payment_confirmation',
            'shipment_update' => 'maarto_shipment_update',
            'delivery_confirmation' => 'maarto_delivery_confirmation',
            'booking_confirmation' => 'maarto_booking_confirmation',
            'technician_assigned' => 'maarto_technician_assigned',
            'booking_status_update' => 'maarto_booking_status_update',
            'event_booking_update' => 'maarto_event_booking_update',
            'wallet_transaction' => 'maarto_wallet_transaction',
            'support_ticket_update' => 'maarto_support_ticket_update',
        ],
    ],

];
