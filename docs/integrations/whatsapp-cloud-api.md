# WhatsApp Business Cloud API Integration (Meta)

## Purpose
Send approved WhatsApp template notifications (OTP, order/payment/shipment/delivery, bookings, events, wallet, support) and receive delivery/read/failed status updates and incoming messages via Meta's official Graph API.

## Account Registration Requirements
- Meta Business Manager account with verified business.
- Meta Developer App with **WhatsApp** product added.
- Approved Message Templates created in WhatsApp Manager matching the names in `config/integrations.php`.

## Credentials Required
`WHATSAPP_NUMBER` alone is NOT sufficient for Cloud API calls. Required credentials:
- `WHATSAPP_ACCESS_TOKEN` (permanent System User token from Meta Business Manager)
- `WHATSAPP_PHONE_NUMBER_ID`
- `WHATSAPP_BUSINESS_ACCOUNT_ID`
- `WHATSAPP_VERIFY_TOKEN` (random string you create for webhook verification handshake)
- `WHATSAPP_APP_SECRET` (from *Meta App Settings > Basic* for `X-Hub-Signature-256` verification)

## Environment Variables
```env
WHATSAPP_PROVIDER=cloud_api
WHATSAPP_NUMBER=8309620291
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_BUSINESS_ACCOUNT_ID=
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_APP_SECRET=
WHATSAPP_GRAPH_VERSION=v21.0
```

## Setup Instructions
1. Generate a permanent System User access token with `whatsapp_business_messaging` and `whatsapp_business_management` permissions.
2. Add credentials to `.env` and run `php artisan config:clear`.
3. Configure Meta Webhook URL: `https://<your-domain>/webhooks/whatsapp` with your `WHATSAPP_VERIFY_TOKEN`.
4. Subscribe to `messages` and `message_template_status_update`.

## API Endpoints Used
- Send template: `POST https://graph.facebook.com/{version}/{phone_number_id}/messages`
- Webhook verify: `GET /webhooks/whatsapp`
- Webhook events: `POST /webhooks/whatsapp` (verified with timing-safe HMAC-SHA256 `X-Hub-Signature-256`)

## Testing Procedure
- Automated tests verify template dispatch, opt-in consent check, webhook challenge handshake, HMAC signature validation, duplicate incoming message idempotency, and delivery/read status tracking in `whatsapp_message_logs`.

## Production Activation
1. Verify Meta Business account and attach a payment method for conversation-based billing.
2. Confirm all 11 Maarto templates are **Approved** in WhatsApp Manager.
3. Keep `php artisan queue:work` running for `SendWhatsAppTemplateJob`.

## Known Limitations
- Business-initiated messages outside the 24-hour customer service window MUST use approved templates.
- Respect customer opt-in preferences (`user.notification_preferences.whatsapp`).
