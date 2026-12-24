<?php

namespace App\Contracts\VoiceAssistant;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;

interface ConversationStoreInterface
{
    public function getOrCreate(?string $uuid, ?User $user, string $sessionId, string $language, ?string $route = null): AiConversation;

    public function findOwned(string $uuid, ?User $user, string $sessionId): ?AiConversation;

    public function appendMessage(
        AiConversation $conversation,
        string $role,
        string $content,
        ?string $language = null,
        ?string $toolName = null,
        ?array $toolPayload = null,
        ?array $uiActions = null
    ): AiMessage;

    /**
     * @return array<int, array{role: string, text: string}>
     */
    public function getRecentPromptHistory(AiConversation $conversation, int $limit): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getVisibleMessages(AiConversation $conversation, int $limit = 30): array;

    public function clear(AiConversation $conversation): void;
}
