<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralRelationship extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'referrer_user_id',
        'referred_user_id',
        'level',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_user_id');
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }
}
