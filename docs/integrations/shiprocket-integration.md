# Shiprocket Delivery & Tracking Integration

## Purpose
Automate product order fulfillment via Shiprocket: authentication token caching, adhoc shipment creation (paid/COD orders only, duplicate-guarded), courier serviceability checks, AWB assignment, shipping label & pickup generation, tracking sync, and webhook status updates.

## Account Registration Requirements
- Shiprocket merchant account. Create a dedicated **API User** under *Settings > API > Configure > Create an API User* (use an email separate from your main login).

## Credentials Required
- `SHIPROCKET_EMAIL` (API user email)
- `SHIPROCKET_PASSWORD` (API user password)
- `SHIPROCKET_WEBHOOK_SECRET` (optional custom token validated via `x-api-key` header)
- `SHIPROCKET_PICKUP_LOCATION` (exact pickup address nickname in Shiprocket)

## Environment Variables
```env
SHIPROCKET_MODE=sandbox
SHIPROCKET_EMAIL=
SHIPROCKET_PASSWORD=
SHIPROCKET_BASE_URL=https://apiv2.shiprocket.in/v1/external
SHIPROCKET_WEBHOOK_SECRET=
SHIPROCKET_PICKUP_LOCATION=Primary
```

## Setup Instructions
1. Populate API user credentials and webhook secret in `.env`.
2. In Shiprocket Panel (*Settings > API > Webhooks*), configure callback URL: `https://<your-domain>/webhooks/delivery-updates` (note: avoids restricted words `shiprocket`, `kartrocket`, `sr`, `kr`).
3. Keep `SHIPROCKET_WEBHOOK_SECRET` matching the `x-api-key` configured in Shiprocket.

## API Endpoints Used
- `POST /auth/login` (token cached for 9 days; auto-refreshed on `401`)
- `POST /orders/create/adhoc`
- `GET /courier/serviceability/`
- `POST /courier/assign/awb`
- `POST /courier/generate/label`
- `POST /courier/generate/pickup`
- `GET /courier/track/awb/{awb}`
- Webhook receiver: `POST /webhooks/delivery-updates`

## Testing Procedure
- Automated tests verify unpaid online order blocking, duplicate shipment prevention, 401 token refresh, tracking sync status mapping, and webhook `x-api-key` authentication.

## Production Activation
1. Confirm live pickup address name and wallet balance in Shiprocket.
2. Set `SHIPROCKET_MODE=production` and live API user credentials.
3. Run `php artisan config:cache`.

## Known Limitations
- Shiprocket does not operate a separate public sandbox domain; testing uses separate test API credentials requested from Shiprocket support against `apiv2.shiprocket.in`.
