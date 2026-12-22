<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number',
        'user_id',
        'address_id',
        'address_snapshot',
        'coupon_code',
        'subtotal',
        'discount_amount',
        'referral_discount',
        'tax_amount',
        'delivery_charge',
        'other_charges',
        'wallet_applied',
        'total_amount',
        'payable_amount',
        'payment_method',
        'payment_status',
        'wallet_status',
        'status',
        'tracking_number',
        'shipping_carrier',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'address_snapshot' => 'array',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'referral_discount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'delivery_charge' => 'decimal:2',
            'other_charges' => 'decimal:2',
            'wallet_applied' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'payable_amount' => 'decimal:2',
            'delivered_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'address_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest();
    }
}
