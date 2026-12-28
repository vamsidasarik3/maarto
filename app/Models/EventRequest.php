<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class EventRequest extends Model
{
    public const STATUSES = [
        'pending' => 'Pending',
        'contacted' => 'Contacted',
        'discussion_in_progress' => 'Discussion in Progress',
        'quotation_shared' => 'Quotation Shared',
        'awaiting_confirmation' => 'Awaiting Customer Confirmation',
        'confirmed' => 'Confirmed',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'request_number',
        'confirmation_token_hash',
        'confirmation_token_expires_at',
        'user_id',
        'event_category_id',
        'customer_name',
        'mobile_number',
        'email',
        'event_date',
        'preferred_time',
        'budget_min',
        'budget_max',
        'guest_count',
        'address',
        'landmark',
        'city',
        'postal_code',
        'latitude',
        'longitude',
        'google_place_id',
        'additional_requirements',
        'status',
        'admin_notes',
        'assigned_admin_id',
        'contacted_at',
    ];

    protected $hidden = [
        'confirmation_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'budget_min' => 'decimal:2',
            'budget_max' => 'decimal:2',
            'guest_count' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'contacted_at' => 'datetime',
            'confirmation_token_expires_at' => 'datetime',
        ];
    }

    public function hasValidConfirmationToken(?string $plainToken): bool
    {
        $token = trim((string) $plainToken);
        if ($token === '' || empty($this->confirmation_token_hash)) {
            return false;
        }

        if ($this->confirmation_token_expires_at && now()->greaterThan($this->confirmation_token_expires_at)) {
            return false;
        }

        return hash_equals((string) $this->confirmation_token_hash, hash('sha256', $token));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class, 'event_category_id');
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'assigned_admin_id');
    }

    public function performers(): BelongsToMany
    {
        return $this->belongsToMany(EventPerformer::class, 'event_request_performers')
            ->withTimestamps();
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }
}
