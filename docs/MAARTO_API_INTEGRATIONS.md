# Maarto — External API & Service Integrations

| Integration | Purpose | Configuration Keys (`.env`) | Current Status |
|---|---|---|---|
| **SMS Gateway (`SmsGatewayInterface`)** | Mobile OTP delivery | `SMS_DRIVER=log` | Development `LogSmsGateway` active (logs masked phone in `local`/`testing`; redacts OTP in production). Requires live provider driver + credentials for production SMS. |
| **Google OAuth 2.0 (Socialite)** | Customer Google Sign-In / Registration | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Implemented & tested with mocks. Requires Google Cloud OAuth credentials and HTTPS redirect URI for non-localhost domains. |
| **Google Maps & Places JS API** | Address autocomplete & geocoding | `GOOGLE_MAPS_API_KEY` | Wired on `/addresses` with browser geolocation + manual address fallback when key is unset or permission denied. |
| **SMTP Mailer** | Email verification & password resets | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Currently `MAIL_MAILER=log` for local development. |
| **Voice AI (Telugu, Hindi, English)** | Automated calls | None configured | Discovery only (`docs/VOICE_AI_DISCOVERY.md`); awaiting client approval. |
