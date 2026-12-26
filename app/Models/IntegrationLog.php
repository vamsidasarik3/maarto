<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'integration',
        'operation',
        'reference_id',
        'http_status',
        'status',
        'duration_ms',
        'error_message',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
