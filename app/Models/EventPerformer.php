<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

class EventPerformer extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'event_category_id',
        'category_label',
        'description',
        'image',
        'starting_price',
        'is_active',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'starting_price' => 'decimal:2',
            'is_active' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class, 'event_category_id');
    }

    public function requests(): BelongsToMany
    {
        return $this->belongsToMany(EventRequest::class, 'event_request_performers')
            ->withTimestamps();
    }

    public function getImageUrlAttribute(): string
    {
        if ($this->image && Storage::disk('public')->exists($this->image)) {
            return asset('storage/' . $this->image);
        }
        if ($this->image && str_starts_with($this->image, 'assets/')) {
            return asset($this->image);
        }

        return asset('assets/images/events/performers.webp');
    }
}
