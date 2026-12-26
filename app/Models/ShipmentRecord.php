<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentRecord extends Model
{
    protected $fillable = [
        'order_id',
        'provider',
        'shiprocket_order_id',
        'shipment_id',
        'awb_code',
        'courier_id',
        'courier_name',
        'status',
        'tracking_url',
        'label_url',
        'pickup_status',
        'expected_delivery_date',
        'status_history',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'expected_delivery_date' => 'date',
            'status_history' => 'array',
            'delivered_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
