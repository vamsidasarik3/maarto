<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class EventBanner extends Model
{
    protected $fillable = [
        'title',
        'subtitle',
        'image',
        'mobile_image',
        'button_text',
        'button_link',
        'is_active',
        'display_order',
        'start_date',
        'end_date',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'display_order' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function scopeActiveNow(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today));
    }

    public function getImageUrlAttribute(): string
    {
        if ($this->image && Storage::disk('public')->exists($this->image)) {
            return asset('storage/' . $this->image);
        }
        if ($this->image && str_starts_with($this->image, 'assets/')) {
            return asset($this->image);
        }

        return asset('assets/images/events/weddings.webp');
    }

    public function getMobileImageUrlAttribute(): string
    {
        if ($this->mobile_image && Storage::disk('public')->exists($this->mobile_image)) {
            return asset('storage/' . $this->mobile_image);
        }
        if ($this->mobile_image && str_starts_with($this->mobile_image, 'assets/')) {
            return asset($this->mobile_image);
        }

        return $this->image_url;
    }
}
