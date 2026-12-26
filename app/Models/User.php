<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'google_id',
        'phone',
        'phone_verified_at',
        'date_of_birth',
        'gender',
        'default_city',
        'referral_code',
        'referred_by',
        'referral_registered_at',
        'onboarding_completed_at',
        'notification_preferences',
        'password',
        'profile_image',
        'avatar',
        'auth_provider',
        'status',
        'email_verified_at',
        'last_login_at',
        'last_login_ip',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'referral_registered_at' => 'datetime',
            'date_of_birth' => 'date',
            'onboarding_completed_at' => 'datetime',
            'notification_preferences' => 'array',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function hasPassword(): bool
    {
        return ! empty($this->password);
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phone_verified_at !== null;
    }

    public function hasRealEmail(): bool
    {
        return filled($this->email) && ! str_ends_with((string) $this->email, '@phone.maarto.local');
    }

    public function getDisplayEmailAttribute(): ?string
    {
        return $this->hasRealEmail() ? (string) $this->email : null;
    }

    public function hasCustomName(): bool
    {
        $trimmed = trim((string) $this->name);

        return $trimmed !== '' && $trimmed !== 'Maarto Customer';
    }

    public function isProfileCompleted(): bool
    {
        return $this->onboarding_completed_at !== null
            && $this->hasCustomName()
            && $this->hasRealEmail();
    }

    public function needsOnboarding(): bool
    {
        return $this->onboarding_completed_at === null;
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)->orderByDesc('is_default')->latest();
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class)->latest();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest();
    }

    public function events(): HasMany
    {
        return $this->hasMany(CustomerEvent::class)->latest();
    }

    public function eventRequests(): HasMany
    {
        return $this->hasMany(EventRequest::class)->latest();
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class)->latest();
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id')->latest();
    }

    public function referrer()
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    public function directReferralRelationships(): HasMany
    {
        return $this->hasMany(ReferralRelationship::class, 'referrer_user_id')->latest('created_at');
    }

    public function referralCommissions(): HasMany
    {
        return $this->hasMany(ReferralCommission::class, 'beneficiary_user_id')->latest();
    }

    public function downlineTree(): HasMany
    {
        return $this->hasMany(ReferralTree::class, 'ancestor_id');
    }

    public function favourites(): HasMany
    {
        return $this->hasMany(CustomerFavourite::class)->latest();
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class)->latest();
    }

    public function ensureReferralCode(): string
    {
        return app(\App\Services\ReferralService::class)->generateUniqueCodeForUser($this);
    }

    public function walletBalance(): float
    {
        $credits = (float) $this->walletTransactions()->where('type', 'credit')->where('status', 'completed')->sum('amount');
        $debits = (float) $this->walletTransactions()->where('type', 'debit')->whereIn('status', ['completed', 'reserved'])->sum('amount');

        return max(0.0, $credits - $debits);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function getAvatarUrlAttribute(): string
    {
        if ($this->profile_image && Storage::disk('public')->exists($this->profile_image)) {
            return asset('storage/' . $this->profile_image);
        }

        if ($this->avatar) {
            return $this->avatar;
        }

        return asset('assets/images/default-avatar.svg');
    }

    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/', trim($this->name));
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            if ($part !== '') {
                $initials .= mb_strtoupper(mb_substr($part, 0, 1));
            }
        }

        return $initials ?: 'U';
    }
}
