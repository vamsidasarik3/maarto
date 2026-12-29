<?php

namespace App\Services\Auth;

use App\Contracts\SmsGatewayInterface;
use App\Models\OtpCode;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public const EXPIRY_MINUTES = 5;
    public const RESEND_COOLDOWN_SECONDS = 60;
    public const MAX_ATTEMPTS = 5;
    public const SEND_PHONE_LIMIT = 5;
    public const SEND_IP_LIMIT = 15;
    public const SEND_DECAY_SECONDS = 900; // 15 minutes
    public const VERIFY_IP_LIMIT = 10;
    public const VERIFY_DECAY_SECONDS = 600; // 10 minutes

    public const COUNTRY_CODES = [
        '+91' => 'IN (+91)',
        '+1' => 'US (+1)',
        '+44' => 'UK (+44)',
        '+971' => 'AE (+971)',
        '+65' => 'SG (+65)',
        '+61' => 'AU (+61)',
        '+49' => 'DE (+49)',
    ];

    public function __construct(private readonly SmsGatewayInterface $smsGateway)
    {
    }

    public function normalizePhone(string $phone, string $countryCode = '+91'): string
    {
        $raw = trim($phone);
        $cc = '+' . preg_replace('/\D/', '', $countryCode ?: '+91');
        if ($cc === '+') {
            $cc = '+91';
        }

        if (str_starts_with($raw, '+')) {
            return '+' . preg_replace('/\D/', '', $raw);
        }

        $digits = preg_replace('/\D/', '', $raw);
        if ($digits === '') {
            return '';
        }

        // If user entered country code without '+' (e.g. 919876543210 for India)
        $ccDigits = ltrim($cc, '+');
        if ($cc === '+91' && strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return '+' . $digits;
        }
        if ($cc === '+91' && strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return '+91' . substr($digits, 1);
        }
        if (str_starts_with($digits, $ccDigits) && strlen($digits) >= strlen($ccDigits) + 8) {
            return '+' . $digits;
        }

        return $cc . $digits;
    }

    public function validateMobileNumber(string $countryCode, string $nationalPhone): string
    {
        $cc = '+' . preg_replace('/\D/', '', $countryCode ?: '+91');
        if (! array_key_exists($cc, self::COUNTRY_CODES)) {
            throw ValidationException::withMessages([
                'country_code' => 'Please select a valid country code.',
            ]);
        }

        $digits = preg_replace('/\D/', '', $nationalPhone);
        if ($cc === '+91') {
            // Accept optional leading 0 or 91 prefix cleanly
            if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
                $digits = substr($digits, 1);
            } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                $digits = substr($digits, 2);
            }
            if (! preg_match('/^[6-9]\d{9}$/', $digits)) {
                throw ValidationException::withMessages([
                    'phone' => 'Please enter a valid 10-digit Indian mobile number.',
                ]);
            }
            return '+91' . $digits;
        }

        if (strlen($digits) < 7 || strlen($digits) > 14) {
            throw ValidationException::withMessages([
                'phone' => 'Please enter a valid mobile number.',
            ]);
        }

        return $cc . $digits;
    }

    /**
     * Find an existing user matching canonical E.164 OR legacy stored phone formats
     * (e.g. "9876543210", "919876543210", "+91 98765 43210") to prevent duplicates.
     */
    public function findUserByPhone(string $normalizedPhone, bool $lockForUpdate = false): ?User
    {
        $digits = preg_replace('/\D/', '', $normalizedPhone);
        $candidates = array_values(array_unique(array_filter([
            $normalizedPhone,
            $digits,
            str_starts_with($digits, '91') && strlen($digits) === 12 ? substr($digits, 2) : null,
            str_starts_with($digits, '91') && strlen($digits) === 12 ? ('0' . substr($digits, 2)) : null,
        ])));

        $query = User::withTrashed()->where(function ($q) use ($candidates, $digits) {
            $q->whereIn('phone', $candidates);
            if (strlen($digits) >= 10) {
                $last10 = substr($digits, -10);
                $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') = ?", ['+91' . $last10])
                    ->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') = ?", [$last10]);
            }
        });

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function maskPhone(string $phone): string
    {
        $clean = trim($phone);
        $len = strlen($clean);
        if ($len <= 6) {
            return $clean;
        }

        $prefix = str_starts_with($clean, '+') ? substr($clean, 0, 3) : '';
        $last4 = substr($clean, -4);
        $hiddenCount = max(3, $len - strlen($prefix) - 4);

        return $prefix . str_repeat('•', min($hiddenCount, 6)) . $last4;
    }

    public function isStaticOtpActive(): bool
    {
        $mode = strtolower(trim((string) config('services.sms.otp_delivery_mode', 'sms')));
        $code = trim((string) config('services.sms.static_otp', ''));

        // Strictly forbid static OTP in production regardless of env configuration
        if (app()->environment('production')) {
            return false;
        }

        return $mode === 'static' && $code !== '' && ctype_digit($code);
    }

    public function staticOtpCode(): ?string
    {
        if ($this->isStaticOtpActive()) {
            return trim((string) config('services.sms.static_otp'));
        }

        if ($this->isLegacyDemoOtpActive()) {
            return trim((string) config('services.sms.demo_otp_code'));
        }

        return null;
    }

    private function isLegacyDemoOtpActive(): bool
    {
        $mode = strtolower(trim((string) config('services.sms.otp_delivery_mode', 'sms')));
        if ($mode === 'sms' && config('services.sms.otp_delivery_mode') !== null) {
            return false;
        }

        $activeSms = strtolower((string) config('integrations.sms.provider', config('services.sms.driver', 'log')));

        return config('services.sms.demo_otp_enabled') === true
            && $activeSms === 'log'
            && ! app()->environment('production')
            && filled(config('services.sms.demo_otp_code'));
    }

    public function isDemoOtpActive(): bool
    {
        return $this->isStaticOtpActive() || $this->isLegacyDemoOtpActive();
    }

    public function expirySeconds(): int
    {
        return max(60, (int) config('integrations.sms.otp_expiry', self::EXPIRY_MINUTES * 60));
    }

    public function resendIntervalSeconds(): int
    {
        return max(30, (int) config('integrations.sms.otp_resend_interval', self::RESEND_COOLDOWN_SECONDS));
    }

    public function maxAttempts(): int
    {
        return max(1, (int) config('integrations.sms.otp_max_attempts', self::MAX_ATTEMPTS));
    }

    public function otpLength(): int
    {
        return max(4, min(8, (int) config('integrations.sms.otp_length', 6)));
    }

    public function getRemainingCooldownSeconds(string $rawPhone, string $purpose = 'auth'): int
    {
        $phone = $this->normalizePhone($rawPhone);
        $latest = OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $latest) {
            return 0;
        }

        $elapsed = (int) $latest->created_at->diffInSeconds(now());

        return max(0, $this->resendIntervalSeconds() - $elapsed);
    }

    public function send(string $rawPhone, string $purpose = 'auth', ?string $ipAddress = null): OtpCode
    {
        $phone = $this->normalizePhone($rawPhone);

        // Enforce rate limits against OTP SMS bombing / abuse
        $phoneKey = 'otp-send:phone:' . sha1($phone);
        if (RateLimiter::tooManyAttempts($phoneKey, self::SEND_PHONE_LIMIT)) {
            $mins = (int) ceil(RateLimiter::availableIn($phoneKey) / 60);
            throw ValidationException::withMessages([
                'phone' => "Too many OTP requests for this number. Please try again in {$mins} minute(s).",
            ]);
        }

        if ($ipAddress) {
            $ipKey = 'otp-send:ip:' . sha1($ipAddress);
            if (RateLimiter::tooManyAttempts($ipKey, self::SEND_IP_LIMIT)) {
                $mins = (int) ceil(RateLimiter::availableIn($ipKey) / 60);
                throw ValidationException::withMessages([
                    'phone' => "Too many OTP requests from this network. Please try again in {$mins} minute(s).",
                ]);
            }
        }

        // Enforce resend cooldown on active unused OTP
        $wait = $this->getRemainingCooldownSeconds($phone, $purpose);
        if ($wait > 0) {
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

        $len = $this->otpLength();
        $min = (int) pow(10, $len - 1);
        $max = (int) pow(10, $len) - 1;
        $expirySeconds = $this->expirySeconds();
        $expiryMinutes = (int) max(1, ceil($expirySeconds / 60));

        $plainCode = $this->isDemoOtpActive()
            ? (string) $this->staticOtpCode()
            : (string) random_int($min, $max);

        $otp = OtpCode::create([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($plainCode),
            'attempts' => 0,
            'max_attempts' => $this->maxAttempts(),
            'expires_at' => Carbon::now()->addSeconds($expirySeconds),
            'ip_address' => $ipAddress,
        ]);

        RateLimiter::hit($phoneKey, self::SEND_DECAY_SECONDS);
        if ($ipAddress) {
            RateLimiter::hit('otp-send:ip:' . sha1($ipAddress), self::SEND_DECAY_SECONDS);
        }

        // Temporary static testing mode: never call SMSLOGIN, FAST2SMS, or any external SMS API.
        if ($this->isStaticOtpActive()) {
            \Illuminate\Support\Facades\Log::info('OTP generated in static testing mode (SMS API skipped)', [
                'purpose' => $purpose,
                'phone_masked' => $this->maskPhone($phone),
                'mode' => 'static',
            ]);

            return $otp;
        }

        $deliverySuccess = false;
        $deliveryError = null;
        $deliveryStatus = 'failed';
        $providerName = 'unknown';

        if ($this->smsGateway instanceof \App\Services\Integrations\SMS\SmsService) {
            $dispatch = $this->smsGateway->sendOtp($phone, $plainCode, $purpose);
            $deliverySuccess = (bool) ($dispatch['success'] ?? false);
            $deliveryError = $dispatch['error'] ?? null;
            $deliveryStatus = (string) ($dispatch['status'] ?? ($deliverySuccess ? 'sent' : 'failed'));
            $providerName = (string) ($dispatch['provider'] ?? $this->smsGateway->activeProviderName());
        } else {
            $deliverySuccess = (bool) $this->smsGateway->send(
                $phone,
                "Your Maarto verification code is {$plainCode}. It expires in {$expiryMinutes} minutes."
            );
            $deliveryStatus = $deliverySuccess ? 'sent' : 'failed';
            $providerName = class_basename($this->smsGateway);
        }

        if (! $deliverySuccess) {
            // Invalidate the unsent OTP so a failed SMS delivery never leaves a dangling active code.
            $otp->forceFill(['verified_at' => now()])->save();

            \Illuminate\Support\Facades\Log::warning('OTP SMS delivery failed', [
                'provider' => $providerName,
                'purpose' => $purpose,
                'phone_masked' => $this->maskPhone($phone),
                'status' => $deliveryStatus,
                'error' => $deliveryError,
            ]);

            throw ValidationException::withMessages([
                'phone' => 'Unable to send OTP. Please try again.',
            ]);
        }

        \Illuminate\Support\Facades\Log::info('OTP SMS accepted by provider', [
            'provider' => $providerName,
            'purpose' => $purpose,
            'phone_masked' => $this->maskPhone($phone),
            'status' => $deliveryStatus,
        ]);

        return $otp;
    }

    public function verify(string $rawPhone, string $code, string $purpose = 'auth', ?string $ipAddress = null, bool $consume = true): OtpCode
    {
        $phone = $this->normalizePhone($rawPhone);

        if ($ipAddress) {
            $verifyKey = 'otp-verify:ip:' . sha1($ipAddress . '|' . $phone);
            if (RateLimiter::tooManyAttempts($verifyKey, self::VERIFY_IP_LIMIT)) {
                $mins = (int) ceil(RateLimiter::availableIn($verifyKey) / 60);
                throw ValidationException::withMessages([
                    'code' => "Too many verification attempts. Please wait {$mins} minute(s) before trying again.",
                ]);
            }
        }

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

        if ($otp->hasExceededAttempts()) {
            throw ValidationException::withMessages([
                'code' => 'Maximum verification attempts exceeded. Please request a new OTP.',
            ]);
        }

        if ($otp->isExpired()) {
            throw ValidationException::withMessages([
                'code' => 'This OTP has expired. Please request a new one.',
            ]);
        }

        if (! Hash::check(trim($code), $otp->code_hash)) {
            $otp->increment('attempts');
            if ($ipAddress) {
                RateLimiter::hit('otp-verify:ip:' . sha1($ipAddress . '|' . $phone), self::VERIFY_DECAY_SECONDS);
            }

            $remaining = max(0, $otp->max_attempts - $otp->attempts);
            throw ValidationException::withMessages([
                'code' => $remaining > 0
                    ? "Invalid OTP code. {$remaining} attempt(s) remaining."
                    : 'Maximum verification attempts exceeded. Please request a new OTP.',
            ]);
        }

        if ($ipAddress) {
            RateLimiter::clear('otp-verify:ip:' . sha1($ipAddress . '|' . $phone));
        }

        if ($consume) {
            $otp->forceFill(['verified_at' => now()])->save();
        }

        return $otp;
    }
}
