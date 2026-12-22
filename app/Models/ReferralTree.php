<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralTree extends Model
{
    protected $table = 'referral_tree';

    public const UPDATED_AT = null;

    protected $fillable = [
        'ancestor_id',
        'descendant_id',
        'depth',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'depth' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function ancestor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ancestor_id');
    }

    public function descendant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'descendant_id');
    }
}
