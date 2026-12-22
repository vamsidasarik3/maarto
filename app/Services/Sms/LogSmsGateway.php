<?php

namespace App\Services\Sms;

use App\Contracts\SmsGatewayInterface;
use Illuminate\Support\Facades\Log;

class LogSmsGateway implements SmsGatewayInterface
{
    public function send(string $phone, string $message): bool
    {
        // Never log raw OTPs in production; mask message outside local/testing
        $isDev = app()->environment(['local', 'testing']);

        Log::info('Development SMS Gateway dispatch', [
            'driver' => 'log',
            'phone' => $this->maskPhone($phone),
            'simulated' => true,
            'message' => $isDev ? $message : '[REDACTED IN PRODUCTION]',
        ]);

        return true;
    }

    private function maskPhone(string $phone): string
    {
        $len = strlen($phone);
        if ($len <= 4) {
            return '****';
        }

        return str_repeat('*', $len - 4) . substr($phone, -4);
    }
}
