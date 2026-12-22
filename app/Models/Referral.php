<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Referral extends Model
{
    protected $fillable = [
        'referrer_id',
        'referred_id',
        'code',
        'status',
        'reward_amount',
        'credited_at',
        'checkout_reward_used_at',
        'checkout_order_id',
    ];

    protected function casts(): array
    {
        return [
            'reward_amount' => 'decimal:2',
            'credited_at' => 'datetime',
            'checkout_reward_used_at' => 'datetime',
        ];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_id');
    }
}
