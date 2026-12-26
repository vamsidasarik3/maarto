# Google OAuth Social Login

## Purpose
Allow customers to register and sign in with their Google account using Laravel Socialite with CSRF/state validation, email-verification checks, safe linking to existing accounts, and duplicate prevention.

## Account Registration Requirements
- Google Cloud Console OAuth 2.0 Client ID (Web application) with OAuth Consent Screen configured.

## Credentials Required
- `GOOGLE_CLIENT_ID`
- `GOOGLE_CLIENT_SECRET`
- `GOOGLE_REDIRECT_URI`

## Environment Variables
```env
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=https://staging.maarto.com/auth/google/callback
```

## Setup Instructions
1. Add authorized redirect URIs in Google Cloud Console:
   - Staging: `https://staging.maarto.com/auth/google/callback`
   - Production: `https://www.maarto.com/auth/google/callback`
2. Populate `.env` and run `php artisan config:clear && php artisan config:cache`.

## API Endpoints Used
- `GET /auth/google` — redirects to Google OAuth consent screen (`openid profile email` scopes).
- `GET /auth/google/callback` — validates state, resolves or safely links customer via `GoogleOAuthService`.

## Testing Procedure
- Automated tests verify new registration, safe linking of verified existing email, blocking unverified email linking, preventing linking a second Google ID to the same account, and handling cancellation.

## Production Activation
1. Publish OAuth consent screen in Google Cloud Console (remove Testing mode restriction).
2. Update `GOOGLE_REDIRECT_URI=https://www.maarto.com/auth/google/callback`.
3. Rebuild config cache.

## Known Limitations
- Unverified Google emails cannot be auto-linked to existing Maarto accounts (prevents account takeover).
- Suspended/soft-deleted accounts are blocked.
