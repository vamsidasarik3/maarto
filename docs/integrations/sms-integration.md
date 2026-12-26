# SMS Integration (SMSLOGIN & Fast2SMS)

## Purpose
Deliver transactional OTP verification SMS messages for Maarto customer authentication using **SMSLOGIN** as the primary DLT-compliant provider and **Fast2SMS** as an alternative provider, switchable via `.env`.

## Account Registration Requirements
- **SMSLOGIN:** Register an active Indian DLT-verified account, obtain Principal Entity ID (`PE_ID`), Sender Header (`MAARTO`), and approved OTP Content Template ID.
- **Fast2SMS:** Register on [fast2sms.com](https://www.fast2sms.com/), complete KYC & DLT Manager setup if using `route=dlt`, and generate an API key.

## Credentials Required
- **SMSLOGIN:** `SMSLOGIN_USERNAME`, `SMSLOGIN_API_KEY`, `SMSLOGIN_SENDER`, `SMSLOGIN_ROUTE`, `SMSLOGIN_TEMPLATE_ID`, `SMSLOGIN_PE_ID`
- **Fast2SMS:** `FAST2SMS_API_KEY`, `FAST2SMS_SENDER_ID`, `FAST2SMS_MESSAGE_ID` (for `route=dlt`)

## Environment Variables
```env
SMS_PROVIDER=smslogin
SMS_OTP_EXPIRY=300
SMS_OTP_RESEND_INTERVAL=60
SMS_OTP_MAX_ATTEMPTS=5
SMS_OTP_LENGTH=6

SMSLOGIN_BASE_URL=https://www.smslogin.co/api/send.php
SMSLOGIN_USERNAME=MAATRO
SMSLOGIN_API_KEY=
SMSLOGIN_SENDER=MAARTO
SMSLOGIN_ROUTE=1
SMSLOGIN_TEMPLATE_ID=1707177642432683408
SMSLOGIN_PE_ID=1701177581478050787

FAST2SMS_BASE_URL=https://www.fast2sms.com/dev/bulkV2
FAST2SMS_API_KEY=
FAST2SMS_ROUTE=dlt
FAST2SMS_SENDER_ID=MAARTO
FAST2SMS_MESSAGE_ID=
```

## Setup Instructions
1. Populate `.env` with active provider credentials.
2. Set `SMS_PROVIDER=smslogin` (or `fast2sms` / `log`).
3. Run `php artisan config:clear && php artisan config:cache`.
4. Ensure queue worker is running (`php artisan queue:work`) for non-OTP `SendSmsJob` messages (OTP dispatch remains synchronous for instant user feedback).

## API Endpoints Used
- **SMSLOGIN:** `POST https://www.smslogin.co/api/send.php` (form-encoded; confirm exact panel URL in your SMSLogin dashboard if customized).
- **Fast2SMS:** `POST https://www.fast2sms.com/dev/bulkV2` with `Authorization: <API_KEY>` header (no `Bearer` prefix).

## Testing Procedure
- Automated mocked tests: `php artisan test --filter=ThirdPartyIntegrationsTest` (uses `Http::fake()`, zero SMS credits consumed).
- Staging manual smoke test: switch `SMS_PROVIDER=smslogin`, request an OTP from `/login`, confirm delivery and verify `sms_logs` records `status=sent` with masked phone and zero OTP value.

## Production Activation
1. Confirm exact DLT template wording matches `SmsService::sendOtp()`.
2. Set `SMS_DEMO_OTP_ENABLED=false` and `SMS_PROVIDER=smslogin` in production `.env`.
3. Rebuild config cache (`php artisan config:cache`).

## Known Limitations
- SMSLOGIN panel endpoint URLs vary by reseller panel version; verify `SMSLOGIN_BASE_URL` in your SMSLogin dashboard API docs before live rollout.
- Fast2SMS `route=dlt` requires the Fast2SMS DLT Manager Message ID (not the 19-digit TRAI template ID).
