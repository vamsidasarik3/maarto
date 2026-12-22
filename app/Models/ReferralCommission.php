<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralCommission extends Model
{
    protected $fillable = [
        'beneficiary_user_id',
        'referred_user_id',
        'referral_relationship_id',
        'level',
        'commission_type',
        'commission_amount',
        'status',
        'wallet_transaction_id',
        'credited_at',
        'reversed_at',
        'reversal_reason',
        'reversed_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'commission_amount' => 'decimal:2',
            'credited_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_user_id');
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function relationship(): BelongsTo
    {
        return $this->belongsTo(ReferralRelationship::class, 'referral_relationship_id');
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class, 'wallet_transaction_id');
    }

    public function reversedByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reversed_by_admin_id');
    }
}
