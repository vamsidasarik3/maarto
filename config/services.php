<?php

$razorpayMode = strtolower(trim((string) env('RAZORPAY_MODE', 'sandbox')));

if (! in_array($razorpayMode, ['sandbox', 'live'], true)) {
    throw new \InvalidArgumentException(
        "Invalid RAZORPAY_MODE '{$razorpayMode}'. Only 'sandbox' and 'live' are supported."
    );
}

$razorpayPrefix = $razorpayMode === 'live' ? 'RAZORPAY_LIVE_' : 'RAZORPAY_SANDBOX_';

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
        'map_id' => env('GOOGLE_MAPS_MAP_ID'),
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'otp_delivery_mode' => strtolower(trim((string) env('OTP_DELIVERY_MODE', 'sms'))),
        'static_otp' => (string) env('STATIC_OTP', ''),
        'demo_otp_enabled' => (bool) env('SMS_DEMO_OTP_ENABLED', false),
        'demo_otp_code' => env('SMS_DEMO_OTP_CODE', '1234'),
    ],

    'razorpay' => [
        'mode' => $razorpayMode,
        'key_id' => trim((string) env($razorpayPrefix . 'KEY_ID', '')),
        'key_secret' => trim((string) env($razorpayPrefix . 'KEY_SECRET', '')),
        'webhook_secret' => trim((string) env($razorpayPrefix . 'WEBHOOK_SECRET', '')),
    ],

    'shiprocket' => [
        'email' => env('SHIPROCKET_EMAIL', ''),
        'password' => env('SHIPROCKET_PASSWORD', ''),
        'base_url' => env('SHIPROCKET_BASE_URL', 'https://apiv2.shiprocket.in/v1/external'),
    ],

];
