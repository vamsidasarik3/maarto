<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerEvent extends Model
{
    protected $table = 'events';

    protected $fillable = [
        'user_id',
        'title',
        'event_type',
        'event_date',
        'location',
        'selected_performers',
        'budget_range',
        'requirements',
        'team_notes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'selected_performers' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
