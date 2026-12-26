<?php

namespace App\Services\Integrations\Google;

use App\Models\User;
use App\Services\Integrations\IntegrationLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleOAuthService
{
    public function __construct(private readonly IntegrationLogger $logger)
    {
    }

    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    /**
     * Resolve or safely link a Google OAuth profile without creating duplicate accounts.
     */
    public function resolveCustomer(
        string $googleId,
        string $email,
        string $name,
        ?string $avatar,
        bool $isEmailVerified
    ): User {
        $email = Str::lower(trim($email));
        if ($googleId === '' || $email === '') {
            $this->logger->record('google_oauth', 'callback', 'failed', 0, null, null, 'Missing Google ID or email.');
            throw new RuntimeException('Unable to retrieve your email address from Google.');
        }

        // 1. Existing Google ID link
        $user = User::withTrashed()->where('google_id', $googleId)->first();
        if ($user) {
            if ($user->trashed() || ! $user->isActive()) {
                throw new RuntimeException('Your account is inactive or suspended. Please contact support.');
            }
            $this->logger->record('google_oauth', 'login', 'success', 0, 200, (string) $user->id);

            return $user;
        }

        // 2. Existing email account — ONLY link if Google verified email
        $existingByEmail = User::withTrashed()->where('email', $email)->first();
        if ($existingByEmail) {
            if (! $isEmailVerified) {
                throw new RuntimeException('Your Google email address must be verified before linking to an existing account.');
            }
            if ($existingByEmail->trashed() || ! $existingByEmail->isActive()) {
                throw new RuntimeException('Your account is inactive or suspended. Please contact support.');
            }
            if (! empty($existingByEmail->google_id) && $existingByEmail->google_id !== $googleId) {
                throw new RuntimeException('This email address is already linked to a different Google account.');
            }

            DB::transaction(function () use ($existingByEmail, $googleId, $avatar, $isEmailVerified) {
                $existingByEmail->forceFill([
                    'google_id' => $googleId,
                    'avatar' => $existingByEmail->avatar ?: $avatar,
                    'email_verified_at' => $existingByEmail->email_verified_at ?: ($isEmailVerified ? now() : null),
                ])->save();
            });

            $this->logger->record('google_oauth', 'link_existing', 'success', 0, 200, (string) $existingByEmail->id);

            return $existingByEmail;
        }

        // 3. Register new customer account
        $created = DB::transaction(function () use ($name, $email, $googleId, $avatar, $isEmailVerified) {
            return User::create([
                'name' => trim($name) ?: 'Customer',
                'email' => $email,
                'google_id' => $googleId,
                'avatar' => $avatar,
                'auth_provider' => 'google',
                'password' => null,
                'status' => 'active',
                'email_verified_at' => $isEmailVerified ? now() : null,
            ]);
        });

        $this->logger->record('google_oauth', 'register', 'success', 0, 201, (string) $created->id);

        return $created;
    }
}
