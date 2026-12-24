<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'ai_conversation_id',
        'role',
        'content',
        'language',
        'tool_name',
        'tool_payload',
        'ui_actions',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'tool_payload' => 'array',
            'ui_actions' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
