<?php

namespace App\Jobs\Integrations;

use App\Services\Integrations\SMS\SmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendSmsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $phone,
        public readonly string $message,
        public readonly string $purpose = 'notification',
        public readonly array $context = []
    ) {
    }

    public function handle(SmsService $sms): void
    {
        $res = $sms->dispatch($this->phone, $this->message, $this->purpose, $this->context);
        if (! $res['success'] && in_array($res['status'], ['timeout', 'rate_limited'], true)) {
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('SendSmsJob failed permanently', [
            'purpose' => $this->purpose,
            'error' => $e?->getMessage(),
        ]);
    }
}
