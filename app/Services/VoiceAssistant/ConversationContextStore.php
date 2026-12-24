<?php

namespace App\Services\VoiceAssistant;

use App\Contracts\VoiceAssistant\ConversationStoreInterface;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Support\Str;

class ConversationContextStore implements ConversationStoreInterface
{
    public function getOrCreate(?string $uuid, ?User $user, string $sessionId, string $language, ?string $route = null): AiConversation
    {
        if ($uuid) {
            $existing = $this->findOwned($uuid, $user, $sessionId);
            if ($existing && $existing->status === 'active') {
                $existing->forceFill([
                    'language' => $language,
                    'last_route' => $route ? mb_substr($route, 0, 255) : $existing->last_route,
                    'last_active_at' => now(),
                ])->save();

                return $existing;
            }
        }

        // Reuse latest active conversation for the same actor if UUID was omitted
        $query = AiConversation::query()->where('status', 'active')->latest('last_active_at');
        if ($user) {
            $query->where('user_id', $user->id);
        } else {
            $query->whereNull('user_id')->where('session_id', $sessionId);
        }

        $recent = $uuid ? null : $query->first();
        if ($recent) {
            $recent->forceFill([
                'language' => $language,
                'last_route' => $route ? mb_substr($route, 0, 255) : $recent->last_route,
                'last_active_at' => now(),
            ])->save();

            return $recent;
        }

        return AiConversation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user?->id,
            'session_id' => $user ? null : $sessionId,
            'channel' => (string) config('voice_assistant.mode', 'pipeline'),
            'language' => $language,
            'last_route' => $route ? mb_substr($route, 0, 255) : null,
            'message_count' => 0,
            'status' => 'active',
            'last_active_at' => now(),
        ]);
    }

    public function findOwned(string $uuid, ?User $user, string $sessionId): ?AiConversation
    {
        $conversation = AiConversation::query()->where('uuid', $uuid)->first();
        if (! $conversation) {
            return null;
        }

        return $conversation->isOwnedBy($user, $sessionId) ? $conversation : null;
    }

    public function appendMessage(
        AiConversation $conversation,
        string $role,
        string $content,
        ?string $language = null,
        ?string $toolName = null,
        ?array $toolPayload = null,
        ?array $uiActions = null
    ): AiMessage {
        $message = $conversation->messages()->create([
            'role' => $role,
            'content' => $content,
            'language' => $language,
            'tool_name' => $toolName,
            'tool_payload' => $toolPayload,
            'ui_actions' => $uiActions,
            'created_at' => now(),
        ]);

        if (in_array($role, ['user', 'assistant'], true)) {
            $conversation->forceFill([
                'message_count' => $conversation->message_count + 1,
                'last_active_at' => now(),
            ])->save();
        }

        return $message;
    }

    public function getRecentPromptHistory(AiConversation $conversation, int $limit): array
    {
        $rows = $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->reorder('id', 'desc')
            ->limit(max(2, $limit))
            ->get(['role', 'content'])
            ->reverse()
            ->values();

        return $rows->map(fn (AiMessage $msg) => [
            'role' => $msg->role === 'assistant' ? 'model' : 'user',
            'text' => (string) $msg->content,
        ])->all();
    }

    public function getVisibleMessages(AiConversation $conversation, int $limit = 30): array
    {
        return $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->reorder('id', 'desc')
            ->limit(max(1, $limit))
            ->get(['id', 'role', 'content', 'language', 'ui_actions', 'created_at'])
            ->reverse()
            ->values()
            ->map(fn (AiMessage $msg) => [
                'id' => $msg->id,
                'role' => $msg->role,
                'content' => $msg->content,
                'language' => $msg->language,
                'actions' => $msg->ui_actions ?? [],
                'created_at' => $msg->created_at?->toIso8601String(),
            ])
            ->all();
    }

    public function clear(AiConversation $conversation): void
    {
        $conversation->messages()->delete();
        $conversation->forceFill([
            'summary' => null,
            'message_count' => 0,
            'status' => 'closed',
            'last_active_at' => now(),
        ])->save();
    }
}
