# Maarto — Current Development Scope

**Application URL:** `http://abhi.vkrishna.in:8084/`  
**Visual Reference:** `https://whizz.com.au/` (`Manrope` + `Roboto`, `#1a87a4` / `#6dc9df` / `#cbf7ff` / `#f9fbfb` / `#0f2b30`)

## Scope Overview (7 Workstreams)
1. **Kickoff + Setup:** Application inspection, Git backup tag (`pre-scope-backup-*`), environment and architecture documentation.
2. **Architecture + Authentication:** Separate `admin_users` (`admin` guard) and `users` (`web` guard), email/password, Google OAuth, and Mobile OTP registration/login with hashed OTPs, 5-min expiry, 60s resend cooldown, and 5-attempt lockout.
3. **Core Foundation + Voice Discovery:** Additive database migrations, service/contract layers (`SmsGatewayInterface`, `OtpService`), and `docs/VOICE_AI_DISCOVERY.md` (no Voice AI code implemented without client approval).
4. **Admin Catalog Management:** Categories & subcategories (safe delete protection), Services, Products, Homepage Banners, and Review Moderation with Spatie RBAC permissions.
5. **Homepage + Discovery:** Database-driven Whizz-styled homepage, global search + JSON autocomplete, customer onboarding (`/onboarding`).
6. **Product / Service Details:** Dynamic detail pages with pricing, included features, add-ons, specifications, variants, availability, and approved ratings/reviews.
7. **Location + Browse:** Multi-filter browse (`/browse` with category, subcategory, price, rating, sorting, pagination) and Customer Saved Addresses (`/addresses`) with Google Maps/Places + browser geolocation + manual fallback.
