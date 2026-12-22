<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    public const STATUSES = [
        'created',
        'pending',
        'authorized',
        'captured',
        'failed',
        'refunded',
        'partially_refunded',
    ];

    protected $fillable = [
        'order_id',
        'user_id',
        'payment_gateway',
        'gateway_order_id',
        'gateway_payment_id',
        'amount',
        'amount_paise',
        'refunded_amount',
        'currency',
        'payment_method',
        'status',
        'signature_verified',
        'failure_reason',
        'paid_at',
        'reconciled_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'amount_paise' => 'integer',
            'refunded_amount' => 'decimal:2',
            'signature_verified' => 'boolean',
            'paid_at' => 'datetime',
            'reconciled_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class)->latest();
    }

    public function isCaptured(): bool
    {
        return in_array($this->status, ['captured', 'partially_refunded', 'refunded'], true);
    }

    public function refundableAmount(): float
    {
        return max(0.0, round((float) $this->amount - (float) $this->refunded_amount, 2));
    }
}
