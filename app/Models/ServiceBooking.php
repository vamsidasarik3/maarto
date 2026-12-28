<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceBooking extends Model
{
    public const STATUSES = [
        'pending',
        'confirmed',
        'technician_assigned',
        'in_progress',
        'completed',
        'cancelled',
    ];

    public const ALLOWED_TRANSITIONS = [
        'pending' => ['pending', 'confirmed', 'technician_assigned', 'cancelled'],
        'confirmed' => ['confirmed', 'technician_assigned', 'in_progress', 'cancelled'],
        'technician_assigned' => ['technician_assigned', 'in_progress', 'cancelled'],
        'in_progress' => ['in_progress', 'completed', 'cancelled'],
        'completed' => ['completed'],
        'cancelled' => ['cancelled'],
    ];

    protected $fillable = [
        'booking_number',
        'user_id',
        'service_id',
        'address_id',
        'address_snapshot',
        'scheduled_date',
        'scheduled_slot',
        'selected_addons',
        'extra_parts',
        'extra_parts_total',
        'extra_parts_status',
        'extra_parts_approved_at',
        'requirements',
        'total_amount',
        'payment_status',
        'payment_method',
        'payment_collected_amount',
        'payment_collected_at',
        'status',
        'technician_name',
        'technician_phone',
        'verification_pin',
        'pin_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'address_snapshot' => 'array',
            'scheduled_date' => 'date',
            'selected_addons' => 'array',
            'extra_parts' => 'array',
            'extra_parts_total' => 'decimal:2',
            'extra_parts_approved_at' => 'datetime',
            'total_amount' => 'decimal:2',
            'payment_collected_amount' => 'decimal:2',
            'payment_collected_at' => 'datetime',
            'pin_verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'address_id');
    }

    public function timelineStageIndex(): int
    {
        return match ($this->status) {
            'pending' => 0,
            'confirmed' => 1,
            'technician_assigned' => 2,
            'in_progress' => 3,
            'completed' => 4,
            default => -1,
        };
    }
}
