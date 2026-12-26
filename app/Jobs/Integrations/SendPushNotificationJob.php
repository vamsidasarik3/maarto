<?php

namespace App\Jobs\Integrations;

use App\Models\NotificationLog;
use App\Services\Integrations\Firebase\FirebaseNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendPushNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly ?int $userId,
        public readonly string $eventType,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
        public readonly ?string $topic = null,
        public readonly ?int $logId = null
    ) {
    }

    public function handle(FirebaseNotificationService $fcm): void
    {
        if ($this->topic) {
            $fcm->sendToTopic($this->topic, $this->eventType, $this->title, $this->body, $this->data, $this->logId);
        } elseif ($this->userId) {
            $fcm->sendToUser($this->userId, $this->eventType, $this->title, $this->body, $this->data, $this->logId);
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($this->logId) {
            NotificationLog::where('id', $this->logId)->update([
                'status' => 'failed',
                'error_message' => mb_substr((string) ($e?->getMessage() ?: 'Queue job failed.'), 0, 500),
            ]);
        }
    }
}
