<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConversation extends Model
{
    protected $fillable = [
        'uuid',
        'user_id',
        'session_id',
        'channel',
        'language',
        'summary',
        'last_route',
        'message_count',
        'status',
        'last_active_at',
    ];

    protected function casts(): array
    {
        return [
            'message_count' => 'integer',
            'last_active_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class)->orderBy('id');
    }

    public function usageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class);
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
}
