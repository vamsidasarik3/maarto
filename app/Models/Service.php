<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Service extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id',
        'subcategory_id',
        'title',
        'slug',
        'short_description',
        'description',
        'image',
        'image_alt',
        'starting_price',
        'duration_minutes',
        'included_features',
        'addons',
        'is_featured',
        'is_trending',
        'is_active',
        'rating_avg',
        'rating_count',
    ];

    protected function casts(): array
    {
        return [
            'starting_price' => 'decimal:2',
            'rating_avg' => 'decimal:2',
            'included_features' => 'array',
            'addons' => 'array',
            'is_featured' => 'boolean',
            'is_trending' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'subcategory_id');
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    public function approvedReviews(): MorphMany
    {
        return $this->reviews()->where('is_approved', true)->latest();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function recalculateRating(): void
    {
        $approved = $this->reviews()->where('is_approved', true);
        $this->update([
            'rating_count' => $approved->count(),
            'rating_avg' => round((float) ($approved->avg('rating') ?? 0), 2),
        ]);
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }
        if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
            return $this->image;
        }
        if (str_starts_with($this->image, 'assets/')) {
            return asset($this->image);
        }
        if (Storage::disk('public')->exists($this->image)) {
            return asset('storage/' . $this->image);
        }

        return null;
    }
}
