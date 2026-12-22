<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class EventCategory extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'image',
        'banner_image',
        'is_active',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function performers(): HasMany
    {
        return $this->hasMany(EventPerformer::class, 'event_category_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(EventRequest::class, 'event_category_id');
    }

    public function getImageUrlAttribute(): string
    {
        if ($this->image && Storage::disk('public')->exists($this->image)) {
            return asset('storage/' . $this->image);
        }
        if ($this->image && str_starts_with($this->image, 'assets/')) {
            return asset($this->image);
        }

        return asset('assets/images/events/birthdays.webp');
    }

    public function getBannerImageUrlAttribute(): string
    {
        if ($this->banner_image && Storage::disk('public')->exists($this->banner_image)) {
            return asset('storage/' . $this->banner_image);
        }
        if ($this->banner_image && str_starts_with($this->banner_image, 'assets/')) {
            return asset($this->banner_image);
        }

        return $this->image_url;
    }
}
