<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiKnowledgeEntry extends Model
{
    public const CATEGORIES = [
        'faq' => 'FAQ',
        'orders' => 'Orders & Tracking',
        'booking' => 'Service Booking Rules',
        'payment' => 'Payments',
        'delivery' => 'Delivery Information',
        'cancellation' => 'Cancellation Policy',
        'refund' => 'Refund Policy',
        'privacy' => 'Privacy Policy',
        'terms' => 'Terms & Conditions',
        'support' => 'Customer Support',
    ];

    protected $fillable = [
        'category',
        'title',
        'slug',
        'language',
        'content',
        'keywords',
        'source_url',
        'is_active',
        'sort_order',
        'updated_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by_admin_id');
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }
}
