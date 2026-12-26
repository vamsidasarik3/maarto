<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdentityVerificationRecord extends Model
{
    protected $fillable = [
        'user_id',
        'provider',
        'environment',
        'verification_type',
        'reference_id',
        'client_id',
        'status',
        'encrypted_response',
        'error_message',
        'verified_at',
    ];

    protected $hidden = [
        'encrypted_response',
    ];

    protected function casts(): array
    {
        return [
            'encrypted_response' => 'encrypted:array',
            'verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
