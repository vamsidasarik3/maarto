# Surepass Identity Verification Integration

## Purpose
Provide centralized identity verification (DigiLocker session initialization/status and PAN verification where enabled on your Surepass account) with encrypted-at-rest storage of minimized verification records.

## Account Registration Requirements
- Active Surepass account with sandbox JWT token for staging and production JWT token for live verification.

## Credentials Required
- `SUREPASS_BASE_URL` (sandbox: `https://sandbox.surepass.app`)
- `SUREPASS_PRODUCTION_BASE_URL` (production: `https://kyc-api.surepass.io`)
- `SUREPASS_TOKEN` (Bearer JWT)
- `SUREPASS_DIGILOCKER_REDIRECT`

## Environment Variables
```env
SUREPASS_MODE=sandbox
SUREPASS_BASE_URL=https://sandbox.surepass.app
SUREPASS_PRODUCTION_BASE_URL=https://kyc-api.surepass.io
SUREPASS_TOKEN=
SUREPASS_DIGILOCKER_REDIRECT=https://staging.maarto.com/digilocker/done
```

## Setup Instructions
1. Populate `SUREPASS_TOKEN` from your Surepass dashboard (sandbox token on staging).
2. Update `SUREPASS_DIGILOCKER_REDIRECT` from the placeholder `yourdomain.com` to `https://staging.maarto.com/digilocker/done` (or production URL on live).
3. Run `php artisan config:clear`.

## API Endpoints Used
- `POST {base_url}/api/v1/digilocker/initialize`
- `GET {base_url}/api/v1/digilocker/status/{client_id}`
- `POST {base_url}/api/v1/pan/pan-comprehensive`
- Callback route: `GET|POST /digilocker/done`

## Testing Procedure
- Automated mocked tests verify sandbox/production switching, expired token (`401`) handling, timeouts, and encrypted storage inside `identity_verification_records`.
- Confirm raw XML/base64 document images are stripped before persistence and PAN is masked.

## Production Activation
1. Verify which Surepass products are enabled on your live contract.
2. Set `SUREPASS_MODE=production`, production `SUREPASS_TOKEN`, and `SUREPASS_DIGILOCKER_REDIRECT=https://www.maarto.com/digilocker/done`.
3. Run `php artisan config:cache`.

## Known Limitations
- Surepass charges per API call; never assume every KYC product is enabled on the account without verifying in the Surepass dashboard.
- Tokens expire — expired tokens log `status=unauthorized` and mark the record `expired`.
