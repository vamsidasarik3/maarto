<?php

namespace App\Services\Auth;

use App\Contracts\SmsGatewayInterface;
use App\Models\OtpCode;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public const EXPIRY_MINUTES = 5;
    public const RESEND_COOLDOWN_SECONDS = 60;
    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly SmsGatewayInterface $smsGateway)
    {
    }

    public function normalizePhone(string $phone): string
    {
        $cleaned = preg_replace('/[^\d+]/', '', trim($phone));

        return (string) $cleaned;
    }

    public function isDemoOtpActive(): bool
    {
        return config('services.sms.demo_otp_enabled') === true
            && config('services.sms.driver') === 'log'
            && ! app()->environment('production')
            && filled(config('services.sms.demo_otp_code'));
    }

    public function send(string $rawPhone, string $purpose = 'login', ?string $ipAddress = null): OtpCode
    {
        $phone = $this->normalizePhone($rawPhone);

        // Enforce resend cooldown on active unused OTP
        $latest = OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if ($latest && $latest->created_at->diffInSeconds(now()) < self::RESEND_COOLDOWN_SECONDS) {
            $wait = self::RESEND_COOLDOWN_SECONDS - (int) $latest->created_at->diffInSeconds(now());
            throw ValidationException::withMessages([
                'phone' => "Please wait {$wait} seconds before requesting another OTP.",
            ]);
        }

        // Invalidate previous unverified OTPs for this phone+purpose
        OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->update(['verified_at' => now()]);

        $plainCode = $this->isDemoOtpActive()
            ? (string) config('services.sms.demo_otp_code')
            : (string) random_int(100000, 999999);

        $otp = OtpCode::create([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($plainCode),
            'attempts' => 0,
            'max_attempts' => self::MAX_ATTEMPTS,
            'expires_at' => Carbon::now()->addMinutes(self::EXPIRY_MINUTES),
            'ip_address' => $ipAddress,
        ]);

        $this->smsGateway->send(
            $phone,
            "Your Maarto verification code is {$plainCode}. It expires in " . self::EXPIRY_MINUTES . ' minutes.'
        );

        return $otp;
    }

    public function verify(string $rawPhone, string $code, string $purpose = 'login'): OtpCode
    {
        $phone = $this->normalizePhone($rawPhone);

        $otp = OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $otp) {
            throw ValidationException::withMessages([
                'code' => 'No active OTP found. Please request a new verification code.',
            ]);
        }

        if ($otp->isExpired()) {
            throw ValidationException::withMessages([
                'code' => 'This OTP has expired. Please request a new one.',
            ]);
        }

        if ($otp->hasExceededAttempts()) {
            throw ValidationException::withMessages([
                'code' => 'Maximum verification attempts exceeded. Please request a new OTP.',
            ]);
        }

        if (! Hash::check(trim($code), $otp->code_hash)) {
            $otp->increment('attempts');

            $remaining = max(0, $otp->max_attempts - $otp->attempts);
            throw ValidationException::withMessages([
                'code' => $remaining > 0
                    ? "Invalid OTP code. {$remaining} attempt(s) remaining."
                    : 'Maximum verification attempts exceeded. Please request a new OTP.',
            ]);
        }

        $otp->forceFill(['verified_at' => now()])->save();

        return $otp;
    }
}
