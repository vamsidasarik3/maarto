# Maarto — Module Status Report

| Workstream / Feature | Status | Notes / Evidence |
|---|---|---|
| Admin Auth, RBAC, Users, Customers, Settings, Activity Logs | **Completed** | Verified by `AdminAuthTest`, `AdminRbacTest`, `AdminUserManagementTest`, `AdminCustomerManagementTest`, `AdminSystemModulesTest`, `SecurityAuditTest`. |
| Customer Email/Password Auth & Verification | **Completed** | Verified by `CustomerAuthTest`. |
| Customer Mobile OTP Auth (Register, Login, Cooldown, Expiry, Lockout) | **Completed** | Verified by `MobileOtpAuthTest` using `LogSmsGateway` (development SMS driver). |
| Live SMS Provider Delivery | **Blocked by external credentials** | `LogSmsGateway` simulates delivery in `local`/`testing`; live provider (Twilio/MSG91) requires paid credentials. |
| Google OAuth Login & Registration | **Blocked by external credentials** | Implemented & verified via mocked Socialite in `CustomerAuthTest`; requires `GOOGLE_CLIENT_ID`/`SECRET` & HTTPS callback. |
| Admin Categories & Subcategories CRUD | **Completed** | Verified by `AdminCatalogTest` (including safe-delete protection). |
| Admin Services, Products, Banners & Review Moderation | **Completed** | Verified by `AdminCatalogTest` (recalculates `rating_avg` & `rating_count`). |
| Dynamic Homepage, Search & Autocomplete | **Completed** | Verified by `PublicDiscoveryAndDetailsTest`. |
| Browse Filters, Sorting & Detail Pages | **Completed** | Verified by `PublicDiscoveryAndDetailsTest`. |
| Customer Onboarding & Saved Addresses | **Completed** | Verified by `CustomerAddressAndLocationTest`. |
| Google Maps / Places Live Autocomplete | **Blocked by external credentials** | Wired in `addresses.blade.php` with manual fallback; requires `GOOGLE_MAPS_API_KEY` in `.env`. |
| Voice AI Communication (Telugu, Hindi, English) | **Awaiting client decision** | Documented in `docs/VOICE_AI_DISCOVERY.md`; no code implemented. |
| Booking, Cart, Checkout, Wallet, Referrals | **Not implemented** | Reserved as future modules in `config/deployment-modules.php`. |
