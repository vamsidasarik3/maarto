<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiPendingAction extends Model
{
    protected $fillable = [
        'token',
        'ai_conversation_id',
        'user_id',
        'session_id',
        'tool_name',
        'arguments',
        'summary_text',
        'status',
        'expires_at',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'arguments' => 'array',
            'expires_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOwnedBy(?User $user, string $sessionId): bool
    {
        if ($user && $this->user_id !== null) {
            return (int) $this->user_id === (int) $user->id;
        }

        if ($this->user_id === null && $this->session_id !== null && $sessionId !== '') {
            return hash_equals((string) $this->session_id, $sessionId);
        }

        return false;
    }

    public function isActionable(): bool
    {
        return $this->status === 'pending' && $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
