<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiLiveSession extends Model
{
    protected $fillable = [
        'uuid',
        'ai_conversation_id',
        'user_id',
        'session_id',
        'provider',
        'model',
        'language',
        'resumption_handle',
        'status',
        'reconnect_count',
        'metrics',
        'new_session_expires_at',
        'expires_at',
        'last_heartbeat_at',
        'ended_at',
    ];

    protected $hidden = [
        'resumption_handle',
    ];

    protected function casts(): array
    {
        return [
            'reconnect_count' => 'integer',
            'metrics' => 'array',
            'new_session_expires_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_heartbeat_at' => 'datetime',
            'ended_at' => 'datetime',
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

    public function isActiveOrMinted(): bool
    {
        if (! in_array($this->status, ['minted', 'active'], true)) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }
}
