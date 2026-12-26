<?php

namespace App\Jobs\Integrations;

use App\Models\WhatsAppMessageLog;
use App\Services\Integrations\WhatsApp\WhatsAppCloudService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendWhatsAppTemplateJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [15, 60, 180];

    public function __construct(
        public readonly string $phone,
        public readonly string $templateName,
        public readonly array $bodyParameters = [],
        public readonly string $language = 'en',
        public readonly ?int $logId = null
    ) {
    }

    public function handle(WhatsAppCloudService $whatsapp): void
    {
        $res = $whatsapp->sendTemplate($this->phone, $this->templateName, $this->bodyParameters, $this->language, $this->logId);
        if (! $res['success'] && in_array($res['status'], ['timeout', 'rate_limited'], true)) {
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($this->logId) {
            WhatsAppMessageLog::where('id', $this->logId)->update([
                'status' => 'failed',
                'error_message' => mb_substr((string) ($e?->getMessage() ?: 'Queue job failed.'), 0, 500),
            ]);
        }
    }
}
