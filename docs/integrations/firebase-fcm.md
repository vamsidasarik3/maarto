# Firebase Cloud Messaging (FCM) Integration

## Purpose
Deliver queued web/mobile push notifications to customers and technicians using the official **FCM HTTP v1 API** with multi-device token management and automatic pruning of invalid/expired tokens.

## Account Registration Requirements
- Firebase project (`maarto-b6eb1`) with Cloud Messaging enabled and a **Service Account Private Key JSON** downloaded from *Project Settings > Service Accounts > Generate new private key*.

## Credentials Required
Currently available from `1.env`: `FIREBASE_PROJECT_ID`, `FIREBASE_PRIVATE_KEY_ID`.
**Missing (required to send real pushes):**
- `FIREBASE_CLIENT_EMAIL`
- `FIREBASE_PRIVATE_KEY` (OR store the downloaded JSON outside `public/` and set `FIREBASE_CREDENTIALS_PATH`)

## Environment Variables
```env
FIREBASE_PROJECT_ID=maarto-b6eb1
FIREBASE_PRIVATE_KEY_ID=
FIREBASE_CLIENT_EMAIL=
FIREBASE_PRIVATE_KEY=
FIREBASE_CREDENTIALS_PATH=/var/www/maarto/storage/app/private/firebase-service-account.json
```

## Setup Instructions
1. Download the Firebase Service Account JSON (never commit to Git!).
2. Place it outside `public/` (e.g., `storage/app/private/firebase-service-account.json`) with `chmod 600`.
3. Set `FIREBASE_CREDENTIALS_PATH` (or `FIREBASE_CLIENT_EMAIL` + `FIREBASE_PRIVATE_KEY`) in `.env`.
4. Run `php artisan queue:work` so `SendPushNotificationJob` delivers queued messages.

## API Endpoints Used
- OAuth2 token exchange: `POST https://oauth2.googleapis.com/token` (RS256 JWT assertion signed locally via OpenSSL)
- Send message: `POST https://fcm.googleapis.com/v1/projects/{project_id}/messages:send`
- App endpoints: `POST /api/devices/fcm-token` and `DELETE /api/devices/fcm-token` (authenticated)

## Testing Procedure
- Automated tests verify token registration, multicast delivery, `UNREGISTERED` token deactivation, and queued `SendPushNotificationJob` execution.

## Production Activation
1. Upload the production service account JSON securely on the VPS (outside `public/`).
2. Configure Supervisor to keep `php artisan queue:work --tries=3` running continuously.

## Known Limitations
- Cannot send real push notifications until the full service account JSON (`client_email` + `private_key`) is supplied.
- Never expose service account credentials to browser JavaScript.
