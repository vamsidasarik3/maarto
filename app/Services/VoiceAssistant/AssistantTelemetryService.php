<?php

namespace App\Services\VoiceAssistant;

use App\Models\AiConversation;
use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class AssistantTelemetryService
{
    public function checkQuota(?User $user, string $sessionId): array
    {
        $globalLimit = max(1, (int) config('voice_assistant.quotas.global_daily_requests', 1200));
        $actorLimit = max(1, (int) config('voice_assistant.quotas.per_actor_daily_requests', 80));
        $startOfDay = now()->startOfDay();

        $globalUsed = AiUsageLog::query()
            ->where('created_at', '>=', $startOfDay)
            ->whereIn('status', ['ok', 'rate_limited', 'error'])
            ->where('operation', '!=', 'client_event')
            ->count();

        if ($globalUsed >= $globalLimit) {
            return ['allowed' => false, 'reason' => 'global_quota_exceeded'];
        }

        $actorQuery = AiUsageLog::query()
            ->where('created_at', '>=', $startOfDay)
            ->whereIn('status', ['ok', 'rate_limited', 'error'])
            ->where('operation', '!=', 'client_event');

        if ($user) {
            $actorQuery->where('user_id', $user->id);
        } else {
            $actorQuery->whereNull('user_id')->where('session_id', $sessionId);
        }

        if ($actorQuery->count() >= $actorLimit) {
            return ['allowed' => false, 'reason' => 'actor_quota_exceeded'];
        }

        return ['allowed' => true, 'reason' => null];
    }

    public function record(
        ?AiConversation $conversation,
        ?User $user,
        string $sessionId,
        string $provider,
        ?string $model,
        string $operation,
        string $status,
        int $inputTokens = 0,
        int $outputTokens = 0,
        int $latencyMs = 0,
        int $toolCallsCount = 0,
        ?string $errorCode = null,
        ?string $errorMessage = null
    ): void {
        try {
            AiUsageLog::create([
                'ai_conversation_id' => $conversation?->id,
                'user_id' => $user?->id,
                'session_id' => $user ? null : $sessionId,
                'provider' => mb_substr($provider, 0, 40),
                'model' => $model ? mb_substr($model, 0, 100) : null,
                'operation' => mb_substr($operation, 0, 40),
                'input_tokens' => max(0, $inputTokens),
                'output_tokens' => max(0, $outputTokens),
                'latency_ms' => max(0, $latencyMs),
                'tool_calls_count' => max(0, min(255, $toolCallsCount)),
                'status' => mb_substr($status, 0, 30),
                'error_code' => $errorCode ? mb_substr($errorCode, 0, 60) : null,
                'error_message' => $errorMessage ? mb_substr($errorMessage, 0, 500) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Never break user response because telemetry logging failed
            Log::warning('Voice assistant usage log write failed', ['error' => $e->getMessage()]);
        }

        if ($status !== 'ok') {
            $channel = (string) config('voice_assistant.privacy.log_channel', 'single');
            Log::channel($channel)->warning('Maarto voice assistant event', [
                'provider' => $provider,
                'model' => $model,
                'operation' => $operation,
                'status' => $status,
                'error_code' => $errorCode,
                'error_message' => $errorMessage ? mb_substr($errorMessage, 0, 250) : null,
                'latency_ms' => $latencyMs,
            ]);
        }
    }
}
