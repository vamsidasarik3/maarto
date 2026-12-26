<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class HeroMediaItem extends Model
{
    protected $fillable = [
        'media_type',
        'title',
        'subtitle',
        'tag',
        'tag_color',
        'link_url',
        'file_path',
        'poster_path',
        'mime_type',
        'file_size_bytes',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'file_size_bytes' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeVideos(Builder $query): Builder
    {
        return $query->where('media_type', 'video');
    }

    public function scopeImages(Builder $query): Builder
    {
        return $query->where('media_type', 'image');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function getMediaUrlAttribute(): ?string
    {
        return $this->resolveAssetUrl($this->file_path);
    }

    public function getPosterUrlAttribute(): ?string
    {
        return $this->resolveAssetUrl($this->poster_path);
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = (int) ($this->file_size_bytes ?? 0);
        if ($bytes <= 0) {
            return '—';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        return number_format($bytes / 1024, 1) . ' KB';
    }

    public function resolveAssetUrl(?string $path): ?string
    {
        $clean = trim((string) $path);
        if ($clean === '') {
            return null;
        }
        if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) {
            return $clean;
        }

        $rel = ltrim($clean, '/');

        // Bundled public/assets/* files
        if (str_starts_with($rel, 'assets/')) {
            $abs = public_path($rel);
            if (! file_exists($abs)) {
                return null;
            }
            return asset($rel) . '?v=' . filemtime($abs);
        }

        // Admin-uploaded files stored on public disk (storage/app/public/hero-media/*)
        if (Storage::disk('public')->exists($rel)) {
            $abs = Storage::disk('public')->path($rel);
            $ver = file_exists($abs) ? ('?v=' . filemtime($abs)) : '';
            return asset('storage/' . $rel) . $ver;
        }

        return null;
    }

    public static function deleteUploadIfOwned(?string $path): void
    {
        $clean = ltrim(trim((string) $path), '/');
        if ($clean === '' || ! str_starts_with($clean, 'hero-media/')) {
            return;
        }
        if (Storage::disk('public')->exists($clean)) {
            Storage::disk('public')->delete($clean);
        }
    }

    public function deleteStoredFiles(): void
    {
        self::deleteUploadIfOwned($this->file_path);
        self::deleteUploadIfOwned($this->poster_path);
    }
}
