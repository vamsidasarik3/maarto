# Maarto — Complete Codebase Technical Audit (`01-codebase-audit.md`)

**Audit Date:** 2026-12-29  
**Role:** Senior Laravel Architect, Full-Stack Developer & Technical Auditor  
**Project:** Maarto Marketplace  
**Stack:** Laravel 12 · PHP 8.4 · MySQL (`maarto`) · Blade · Bootstrap 5 · JavaScript / jQuery  
**Environment:** Local development environment (`APP_ENV=local`, `g:\xampp\htdocs\abhi\public_html`)

> **Audit Scope & Exclusions**
> - Read-only technical audit: **no existing application files, database structures/records, or Composer/NPM packages were modified.**
> - **Third-party API integrations are explicitly excluded** from this audit (payment gateway APIs, SMS gateways, Google Maps/Places API, Shiprocket API, Firebase FCM, WhatsApp Cloud API, Surepass, S3, and Gemini AI). Only internal Laravel application structure, database schema, routes, workflows, UI, and security are evaluated.
> - **Proposal, Deals, and Bids** are not part of Maarto and are excluded.

---

## 1. Architecture & Repository Structure

| Layer | Directory / File | Count | Notes |
| --- | --- | ---: | --- |
| Route files | `routes/web.php`, `routes/voice_assistant.php`, `routes/console.php` | 3 | No `routes/api.php`; all AJAX/JSON endpoints reside in `web.php` / `voice_assistant.php`. |
| Controllers | `app/Http/Controllers/{Admin,Customer,Public,VoiceAssistant}` | 69 | `0` unused controllers. |
| Models | `app/Models/` | 53 | Eloquent ORM, explicit `$fillable` on all models (`0` `$guarded = []`). |
| Middleware | `app/Http/Middleware/` | 5 | Separate `admin.auth`, `admin.guest`, `customer.auth`, `customer.guest`, `customer.verified` + Spatie RBAC aliases. |
| Services | `app/Services/` | 58 | Service-based architecture; no repository layer (`app/Repositories/` absent). |
| Contracts | `app/Contracts/` | 5 | Gateway/provider interfaces. |
| Support | `app/Support/` | 1 | `DatabaseRetry.php` (bounded MySQL deadlock retry). |
| Jobs | `app/Jobs/` | 4 | Queued jobs (integration jobs excluded from scope). |
| Migrations | `database/migrations/` | 40 | `70` MySQL tables, `73` foreign keys. |
| Seeders | `database/seeders/` | 22 | Core permission/setting/catalog seeders + demo seeders. |
| Blade Views | `resources/views/` | 134 | Layouts (`public`, `customer`, `admin`, `customer-auth`, `admin-auth`), components, partials, pages. |
| Custom JS | `public/assets/js/` | 13 | Vanilla JS + jQuery + GSAP (`maarto-motion.js`). |
| Custom CSS | `public/assets/css/` | 9 | Tokenized Bootstrap 5 theme (`maarto-tokens.css`, `maarto-header.css`, `maarto-hero.css`, `maarto-public.css`, `admin-*.css`). |

### Key Route Architecture
- **Total routes:** `268` (`164` admin, `51` customer authenticated, `33` public, `15` voice assistant, `5` webhooks/callbacks) — `0` duplicate route names.
- **Guard separation:** `web` guard (`users` table) for customers; `admin` guard (`admin_users` table) for administrators.
- **Scheduled task (`routes/console.php`):** `voice-assistant:prune --days=30` daily at `03:15`.
- **CSRF exceptions (`bootstrap/app.php`):** strictly webhook/callback URIs (`webhooks/razorpay`, `webhooks/whatsapp`, `webhooks/delivery-updates`, `digilocker/done`).

---

## 2. Module-by-Module Technical Audit

### Module 1: Application Foundation, Routing & Shared UI
- **Relevant files:** `bootstrap/app.php`, `routes/web.php`, `resources/views/layouts/{public,customer,admin,customer-auth,admin-auth}.blade.php`, `public/assets/css/*`, `public/assets/js/admin.js`
- **Implemented functionality:** Separate guard middleware, Spatie RBAC aliases, trusted proxy headers, centralized CSS tokens, reusable Blade components (`x-maarto-logo`, `x-admin.*`, `x-address-selector`, `x-location-picker`), error pages (`403`, `404`, `500`), zero duplicate route names.
- **Missing functionality:** No dedicated `routes/api.php` (intentional for Blade/session architecture; relevant if mobile apps are added later).
- **Potential bugs:** None identified in routing/middleware resolution.
- **Security concerns:** `APP_DEBUG=true` is acceptable locally but must be `false` in staging/production.
- **Database dependencies:** `sessions`, `cache`, `cache_locks`, `jobs`, `failed_jobs`, `migrations`.
- **Status:** **Fully Implemented**

---

### Module 2: Customer Authentication & Onboarding
- **Relevant files:** `app/Http/Controllers/Customer/Auth/{OtpAuthController,LoginController,RegisterController,EmailVerificationController}.php`, `app/Http/Controllers/Customer/OnboardingController.php`, `app/Services/Auth/OtpService.php`, `app/Models/{User,OtpCode}.php`, `resources/views/customer/auth/otp.blade.php`
- **Implemented functionality:**
  - Unified Mobile Number + OTP authentication (`GET /login`, `GET /login/otp`, `POST /login/otp/{send,verify,resend}`).
  - Legacy `GET /register` redirects cleanly to `/login` preserving `?ref=` referral parameters.
  - OTP hashing (`Hash::make`), expiry, resend cooldown, max attempts, IP/phone rate limiting, bounded deadlock retry (`DatabaseRetry::transaction`), atomic OTP consumption + user creation, post-login session regeneration, guest cart merge, referral attribution on new account creation, onboarding flow with skip support.
  - Temporary `OTP_DELIVERY_MODE=static` support strictly blocked in `production` via `app()->environment('production')`.
  - Suspended/soft-deleted accounts blocked at both send and verify stages.
- **Missing functionality:** None for core local auth workflow. (External SMS delivery excluded from this audit.)
- **Potential bugs:**
  - 2 legacy user rows (`id: 2`, `id: 3`) in `maarto.users` store 10-digit phones without `+91`; `OtpService::findUserByPhone()` mitigates this and upgrades safely on OTP login.
  - `EmailVerificationController` routes exist under `customer.auth`, though customers authenticate via Mobile + OTP with nullable `email`.
- **Security concerns:** None critical; OTP values are never logged. `users.phone` has both `users_phone_unique` and redundant `users_phone_index`.
- **Database dependencies:** `users`, `otp_codes`, `sessions`.
- **Status:** **Fully Implemented**

---

### Module 3: Admin Authentication, RBAC & Administration
- **Relevant files:** `app/Http/Controllers/Admin/Auth/{LoginController,PasswordResetController}.php`, `app/Http/Controllers/Admin/{DashboardController,AdminUserController,RoleController,PermissionController,ActivityLogController,ProfileController,SettingController,ProjectProgressController}.php`, `app/Services/Admin/{ActivityLogService,SettingsService}.php`, `app/Models/{AdminUser,Setting}.php`, `resources/views/admin/*`
- **Implemented functionality:**
  - Separate `admin` guard login/logout/throttling/password reset.
  - Full Admin User CRUD, Roles, Permissions (Spatie `guard_name = 'admin'`), Activity Log audit trail with sensitive-key sanitization (`password`, `token`, `secret`, `api_key`, etc.), Application Settings (`SettingsService` with cache invalidation), Project Progress Audit dashboard reading `database/data/project_progress_audit.json`.
  - Minimal 3-widget Admin Dashboard (**New Users**, **Revenue**, **Last Activity by Admin**).
  - All `164` admin routes protected by `admin.auth` (or `admin.guest`), and all mutation routes carry explicit `permission:` middleware.
- **Missing functionality:** None identified.
- **Potential bugs:** None active. *(Prior `TypeError` bug in `HeroMediaController` calling `ActivityLogService::log()` with a string as 5th `$causer` argument was verified fixed during QA.)*
- **Security concerns:** Strong RBAC & secret redaction in `ActivityLogService`. Verify non-super-admin role edge cases manually after adding new permissions.
- **Database dependencies:** `admin_users`, `admin_password_reset_tokens`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `activity_log`, `settings`.
- **Status:** **Fully Implemented**

---

### Module 4: Homepage, Hero Media & Header Location UI
- **Relevant files:** `app/Http/Controllers/Public/HomeController.php`, `app/Http/Controllers/Admin/{HeroMediaController,BannerController,HomepageSectionController}.php`, `app/Services/HeroMediaSettings.php`, `app/Models/{HeroMediaItem,Banner,HomepageSection}.php`, `resources/views/welcome.blade.php`, `resources/views/public/partials/header.blade.php`, `resources/views/admin/hero-media/index.blade.php`, `public/assets/css/{maarto-header,maarto-hero,maarto-motion}.css`, `public/assets/js/{maarto-header,maarto-hero,maarto-motion}.js`
- **Implemented functionality:**
  - Full-width, straight-edged two-tier header (`#FB7F2D` top bar with dynamic location + `SettingsService` phone/email; white sticky navbar with logo, expandable search drawer, cart count badge, profile/login dropdown).
  - Dynamic `#mhLocationModal` ("Select Your Location") with no hardcoded city fallback; persists city/pincode via `localStorage` + cookies. *(External Google Maps/Places API calls excluded from audit.)*
  - Full-width `73:27` split hero (admin-managed video with centered play button & controls + admin-managed promo banner with bundled fallback `hero-services-tech.jpg`).
  - Full-width `#FB7F2D` statistics strip with live DB-backed counts, admin display order (`hero_stat_{1..5}_sort_order`), enable/disable toggles, and vanilla JS `IntersectionObserver` count-up animation.
  - Admin CRUD for Hero Videos, Hero Gallery Images, Promo Banner, Statistics Strip, Banners, and Homepage Sections.
- **Missing functionality:** None for internal implementation.
- **Potential bugs:** `maarto-motion.js` GSAP ScrollTrigger reveal animations should be manually checked on desktop/mobile to confirm no below-fold section stays stuck at low opacity during rapid scrolling or anchor jumps.
- **Security concerns:** Relative/HTTP(S) URL sanitization in place for `HeroMediaController`, `BannerController`, and `EventBannerController`.
- **Database dependencies:** `hero_media_items`, `banners`, `homepage_sections`, `settings`, plus read-only counts from `categories`, `services`, `products`, `users`, `orders`, `order_items`, `service_bookings`, `event_requests`, `reviews`.
- **Status:** **Requires Manual Verification** *(code & HTTP 200 verified; live visual browser screenshots not captured because Chrome remote debugging was unavailable locally)*

---

### Module 5: Catalog — Categories, Brands, Products, Services, Inventory & Search
- **Relevant files:** `app/Http/Controllers/Public/{CatalogController,SearchController,ReviewController}.php`, `app/Http/Controllers/Admin/{CategoryController,BrandController,ProductController,ServiceController,InventoryController,ReviewController}.php`, `app/Models/{Category,Brand,Product,Service,StockAdjustment,Review}.php`, `app/Services/ImageCropService.php`, `resources/views/public/{browse,category,product-detail,service-detail,search}.blade.php`
- **Implemented functionality:**
  - Parent/child categories with circular-hierarchy prevention, image cropping to WebP (`ImageCropService`).
  - Brands, Products (variants, specs, stock tracking, SKU, soft deletes), Services (duration, pricing, add-ons, features), Stock adjustments audit log (`stock_adjustments`).
  - Storefront browsing with filters (category, brand, price, rating, availability), sorting, pagination, SQL-wildcard-escaped search & throttled autocomplete (`throttle:60,1`).
  - Reviews require delivered order or completed booking; admin moderation recalculates average ratings.
- **Missing functionality:** None identified.
- **Potential bugs:** None identified.
- **Security concerns:** Parameterized queries and wildcard escaping verified; zero `{!! ... !!}` unescaped Blade outputs across all `134` views.
- **Database dependencies:** `categories`, `brands`, `products`, `services`, `stock_adjustments`, `reviews`.
- **Status:** **Fully Implemented**

---

### Module 6: Cart, Pricing Engine & Checkout
- **Relevant files:** `app/Http/Controllers/Public/{CartController,CheckoutController}.php`, `app/Services/Commerce/{CartService,PricingService}.php`, `app/Models/{Cart,CartItem,Order,OrderItem}.php`, `resources/views/public/{cart,checkout}.blade.php`
- **Implemented functionality:**
  - DB-backed cart supporting guests (`session_id` / session key) and authenticated users, with automatic guest-to-user cart merge on OTP login.
  - Integer-paise `PricingService` computing subtotal, item savings, coupon discount, checkout referral benefit, prorated GST, delivery charge (flat / threshold / pincode rules), other charges, wallet hold/debit, and payable amount server-side.
  - Checkout locks `cart_items`, `products`, `wallet_transactions`, `referrals`, and `coupons` rows inside `DatabaseRetry::transaction(...)`, prevents stock oversell, stores immutable `address_snapshot`, decrements inventory, logs `stock_adjustments`, and clears cart post-order.
  - Legacy `POST /cart/checkout` delegates cleanly to `CheckoutController::store()`.
- **Missing functionality:** None identified.
- **Potential bugs:** None identified in internal calculation flow.
- **Security concerns:** Customer address ownership strictly checked (`403` on mismatch). Duplicate order submission guarded by locked cart items.
- **Database dependencies:** `carts`, `cart_items`, `orders`, `order_items`, `products`, `stock_adjustments`, `customer_addresses`, `coupons`, `coupon_usages`, `referrals`, `wallet_transactions`.
- **Status:** **Fully Implemented**

---

### Module 7: Coupon Management
- **Relevant files:** `app/Http/Controllers/Admin/CouponController.php`, `app/Models/{Coupon,CouponUsage}.php`, `app/Services/Commerce/PricingService.php`, `app/Http/Controllers/Public/{CartController,CheckoutController}.php`, `app/Http/Controllers/Customer/OrderController.php`, `resources/views/admin/coupons/{index,form,usages}.blade.php`
- **Implemented functionality:**
  - Admin CRUD, deactivate-instead-of-delete when usage history exists, fixed/percent discounts (`percent` capped at `max:100`), min order, max discount cap, start/expiry dates, total usage limit, per-customer usage limit, product/category restrictions, and Admin Coupon Usage Report (`admin.coupons.usages`).
  - Cart & checkout apply/remove flow with server-side validation and meaningful error messages.
  - `Coupon` row locked at checkout; unpaid customer cancellation releases `CouponUsage`; Razorpay-type orders defer `CouponUsage` until payment capture.
- **Missing functionality:** None major.
- **Potential bugs:** **`Admin\OrderController::updateStatus()`** does not currently release `CouponUsage` when an *admin* cancels an unpaid order (only `Customer\OrderController::cancel()` releases it).
- **Security concerns:** Validation enforces unique uppercase code and `max:100` on percentage type.
- **Database dependencies:** `coupons`, `coupon_usages`, `orders`.
- **Status:** **Partially Implemented** *(minor admin-cancel coupon release gap)*

---

### Module 8: Orders, Service Bookings & Customer Portal
- **Relevant files:** `app/Http/Controllers/Customer/{DashboardController,OrderController,AddressController,FavouriteController,ProfileController,PaymentHistoryController,SettingsController,NotificationController}.php`, `app/Http/Controllers/Public/BookingController.php`, `app/Http/Controllers/Admin/{OrderController,BookingController,CustomerController,AddressController,PaymentController}.php`, `app/Models/{Order,ServiceBooking,CustomerAddress,CustomerFavourite,Payment,PaymentRefund}.php`, `resources/views/customer/*`
- **Implemented functionality:**
  - Customer Orders (`/my-orders`), detail page, printable invoice (`/my-orders/{order}/invoice`), cancellation with stock restore + wallet hold release + coupon release.
  - Service Bookings (`/my-bookings`), lifecycle stepper (`pending → confirmed → technician_assigned → in_progress → completed`), duplicate slot guard, service PIN verification, extra parts proposal & customer digital approve/reject, direct-to-technician / online collection recording.
  - Customer Address CRUD with ownership isolation & default toggle, Favourites toggle, Profile edit (avatar upload/removal), Account Settings & notification preferences, Payment History.
  - Admin Order status transition guards preventing manual override of `razorpay`/`wallet` `payment_status`.
- **Missing functionality:** No standalone `technicians` table or technician self-service portal (technician details are text fields on `service_bookings`).
- **Potential bugs:** Legacy view `resources/views/customer/bookings.blade.php` appears unused (replaced by `customer/bookings/index.blade.php` — candidate for cleanup after verifying no dynamic references).
- **Security concerns:** Strong per-customer ownership checks (`abort_if($order->user_id !== $customer->id, 403)`).
- **Database dependencies:** `orders`, `order_items`, `service_bookings`, `customer_addresses`, `customer_favourites`, `payments`, `payment_refunds`, `payment_webhook_logs`, `shipment_records`.
- **Status:** **Fully Implemented**

---

### Module 9: Events Module
- **Relevant files:** `app/Http/Controllers/Public/EventsController.php`, `app/Http/Controllers/Customer/EventController.php`, `app/Http/Controllers/Admin/{EventBannerController,EventCategoryController,EventPerformerController,EventRequestController}.php`, `app/Models/{EventBanner,EventCategory,EventPerformer,EventRequest,CustomerEvent}.php`, `resources/views/public/events/*`, `resources/views/admin/events/*`
- **Implemented functionality:** Events landing page, event categories, multi-performer selection (`event_request_performers` pivot), event request submission & confirmation page (`MRT-EVT-*`), customer `/my-events` tracking, full admin CRUD for banners, categories, performers, and request status updates.
- **Missing functionality:** None for internal workflow (map pin picker waits on external Google Maps key — excluded from this audit).
- **Potential bugs:** Legacy model **`app/Models/CustomerEvent.php`** (maps to legacy `events` table) is only referenced by `User::events()` (`app/Models/User.php:128`) and is otherwise unused across controllers, services, jobs, views, routes, and seeders (superseded by `EventRequest`).
- **Security concerns:** `EventBannerController::button_link` restricts schemes to `/...` or `http(s)://` and cleans up stored files on delete.
- **Database dependencies:** `event_banners`, `event_categories`, `event_performers`, `event_requests`, `event_request_performers`, legacy `events`.
- **Status:** **Fully Implemented**

---

### Module 10: Referral Programme
- **Relevant files:** `app/Http/Controllers/Customer/ReferralController.php`, `app/Http/Controllers/Admin/ReferralController.php`, `app/Services/ReferralService.php`, `app/Models/{Referral,ReferralRelationship,ReferralTree,ReferralCommission,ReferralCommissionRule,ReferralSetting}.php`, `resources/views/customer/referrals.blade.php`, `resources/views/admin/referrals/*`
- **Implemented functionality:**
  - Unique referral code generation, link capture (`?ref=`), self/invalid/disabled rejection, closure table (`referral_tree`), multi-level commission calculations, duplicate prevention, wallet credit creation (`WalletTransaction::createIdempotent`), audited reversal, prospective-only config updates.
  - **Customer view (`/my-referrals` & `/account/referrals`):** Consolidated **Total Referral Earnings**, **Successful Referrals**, **Available Wallet Balance**, Copy Code/Link, WhatsApp/Share, and simple status-only history — zero level/tree/downline/percentage exposure.
  - **Admin view (`/admin/referrals/*`):** Full level-wise rules, enable/disable toggle, customer tree, member earnings, level-filtered commission ledger, and reversal actions.
- **Missing functionality:** No customer-facing JSON API for referrals (Blade-rendered only).
- **Potential bugs:** Dual route aliases (`referrals.index` at `/my-referrals` and `account.referrals` at `/account/referrals`) point to the same action — harmless, but worth documenting. Verify whether partial `resources/views/customer/partials/referral-tree-branch.blade.php` is still used by Admin views before removing.
- **Security concerns:** Customer backend controller omits all level/tree/downline queries; `Customer\WalletController` masks historical `"Level X referral commission..."` text at display time while preserving DB audit records.
- **Database dependencies:** `referral_settings`, `referral_commission_rules`, `referral_relationships`, `referral_tree`, `referral_commissions`, `referrals`, `wallet_transactions`.
- **Status:** **Fully Implemented**

---

### Module 11: Wallet Ledger
- **Relevant files:** `app/Http/Controllers/Customer/WalletController.php`, `app/Http/Controllers/Admin/WalletTransactionController.php`, `app/Models/WalletTransaction.php`, `resources/views/customer/wallet.blade.php`, `resources/views/admin/wallet/*`
- **Implemented functionality:** Immutable credit/debit ledger, `User::walletBalance()`, idempotent creation via unique composite index `(reference, type, category)` (`uniq_wallet_txn_ref_type_cat`), non-NULL `type`/`category`, zero negative balances, customer credit/debit filtering, admin audit listing.
- **Missing functionality:** None identified.
- **Potential bugs:** None identified.
- **Security concerns:** Atomic `lockForUpdate()` balance checks during checkout and commission reversal prevent overdraft/double-spend races.
- **Database dependencies:** `wallet_transactions`, `users`, `orders`.
- **Status:** **Fully Implemented**

---

### Module 12: In-App Notifications & Customer Support
- **Relevant files:** `app/Services/Notifications/NotificationDispatcher.php`, `app/Http/Controllers/Customer/{NotificationController,SupportController}.php`, `app/Http/Controllers/Admin/{NotificationController,SupportController}.php`, `app/Models/{NotificationLog,NotificationTemplate,SupportTicket,SupportTicketReply}.php`, `resources/views/customer/{notifications,support}/*`, `resources/views/admin/{notifications,support}/*`
- **Implemented functionality:**
  - Centralized `NotificationDispatcher` with post-commit execution, idempotency keys (`notification_logs.idempotency_key`), admin-managed templates (`notification_templates`), category/channel preference enforcement, in-app notification center (`/notifications`) with mark-read / mark-all-read.
  - Ticket-based customer support (`/support`), threaded replies (`support_ticket_replies`), admin reply & status workflow, customer isolation.
- **Missing functionality:** External delivery channels (SMTP, SMS, FCM, WhatsApp) are excluded from this audit.
- **Potential bugs:** None identified in internal DB notification or support ticket workflows.
- **Security concerns:** `NotificationDispatcher` sanitizes action URLs; support tickets enforce owner isolation.
- **Database dependencies:** `notifications`, `notification_logs`, `notification_templates`, `support_tickets`, `support_ticket_replies`.
- **Status:** **Fully Implemented**

---

### Module 13: Policies & Knowledge Base
- **Relevant files:** `app/Http/Controllers/Public/PolicyController.php`, `app/Http/Controllers/Admin/KnowledgeBaseController.php`, `app/Models/AiKnowledgeEntry.php`, `resources/views/public/policies/show.blade.php`, `resources/views/admin/knowledge-base/*`
- **Implemented functionality:** Public `/privacy-policy`, `/terms`, `/refund-policy` pages linked in footer and auth views; Admin CRUD for knowledge entries.
- **Missing functionality:** None identified.
- **Potential bugs:** None identified.
- **Security concerns:** None identified.
- **Database dependencies:** `ai_knowledge_entries`, `settings`.
- **Status:** **Fully Implemented**

---

### Module 14: Voice Assistant (Internal Laravel Architecture Only)
- **Relevant files:** `routes/voice_assistant.php`, `app/Http/Controllers/VoiceAssistant/{VoiceAssistantController,LiveSessionController}.php`, `app/Http/Controllers/Admin/VoiceAssistantLogController.php`, `app/Services/VoiceAssistant/*`, `app/Models/{AiConversation,AiLiveSession,AiMessage,AiPendingAction,AiUsageLog}.php`, `public/assets/js/voice-assistant/*`
- **Implemented functionality:** Conversation context store, tool registry (catalog/order/booking/navigation tools), action payload validator, admin log viewer, daily prune command (`voice-assistant:prune --days=30`). *(External Gemini API integration excluded from this audit.)*
- **Missing functionality:** N/A for excluded API portion.
- **Potential bugs:** Check whether `public/assets/js/voice-assistant/character-3d-controller.js` is actively loaded or superseded by `mascot-animator.js`.
- **Security concerns:** `public/assets/js/voice-assistant/voice-debug-panel.js` uses `.innerHTML` with a local `sanitize()` helper — only loaded when `voice_assistant.debug_mode=true` (must remain `false` in production).
- **Database dependencies:** `ai_conversations`, `ai_live_sessions`, `ai_messages`, `ai_pending_actions`, `ai_usage_logs`, `ai_knowledge_entries`.
- **Status:** **Requires Manual Verification** *(external AI provider excluded; client-side voice/mic requires interactive HTTPS browser testing)*

---

## 3. Dead Code, Unused Assets, Duplicates & Naming Observations

| Type | Path / Item | Finding & Recommendation |
| --- | --- | --- |
| Legacy Model | `app/Models/CustomerEvent.php` | Only referenced by `User::events()` (`app/Models/User.php:128`); `0` references in controllers/services/views/routes/seeders. Superseded by `EventRequest`. Confirm before retiring. |
| Orphaned Partial | `resources/views/customer/partials/referral-tree-branch.blade.php` | `0` references across `app/` and `resources/views/` after removing the tree from the customer referral view. Safe to remove if unused by Admin. |
| Possibly Unused View | `resources/views/customer/bookings.blade.php` | Not referenced by dot-notation in controllers/views (superseded by `customer/bookings/index.blade.php`). Confirm before removing. |
| Possibly Unused JS | `public/assets/js/voice-assistant/character-3d-controller.js` | Not included in `layouts/public.blade.php`. Confirm if superseded by `mascot-animator.js`. |
| Duplicate Route Alias | `GET /my-referrals` & `GET /account/referrals` | Both map to `Customer\ReferralController@index`. Intentional backwards compatibility; document clearly. |
| Legacy Checkout Alias | `POST /cart/checkout` | Delegates to `CheckoutController@store`. Intentional backwards compatibility. |
| Wrapper Service | `app/Services/Shipping/ShiprocketService.php` | Thin wrapper around `app/Services/Integrations/Shiprocket/ShiprocketService.php` (API excluded). |
| Redundant DB Index | `users.users_phone_index` | Non-unique index duplicating `users_phone_unique` on `users.phone`. Safe to drop in a future cleanup migration. |
| Missing Cleanup | `Admin\OrderController::updateStatus()` | Does not release `CouponUsage` when admin cancels an unpaid order (only `Customer\OrderController::cancel()` does). |
| Stale Scratch Export Check | `public/assets/js/maarto-motion.js` | Verify GSAP ScrollTrigger elements always reach `opacity: 1` during rapid scroll/navigation. |

---

## 4. Security Summary (Internal Application Controls)

| Check | Result |
| --- | --- |
| Admin route authentication | **Pass** — `164/164` admin routes protected by `admin.auth` / `admin.guest`. |
| Admin mutation RBAC | **Pass** — all admin mutation routes enforce `permission:` middleware. |
| Blade XSS escaping (`{!! ... !!}`) | **Pass** — `0` unescaped outputs across `134` Blade views. |
| Eloquent mass assignment (`$guarded = []`) | **Pass** — `0` occurrences across `53` models. |
| Raw SQL injection safety | **Pass** — all `4` raw SQL calls are parameterized. |
| Debug/stub code (`dd`, `dump`, `var_dump`, `TODO`, `FIXME`) | **Pass** — `0` occurrences. |
| `env()` calls outside `config/` | **Pass** — `0` occurrences. |
| CSRF protection | **Pass** — exceptions limited strictly to `4` webhook/callback URIs. |
| Referral privacy (backend + UI) | **Pass** — customer referral & wallet views hide level/tree/downline details while Admin retains full audit. |
| Static OTP production guard | **Pass** — hard-blocked when `app()->environment('production')`. |
| Minor hardening item | **Low** — keep `APP_DEBUG=false` and `voice_assistant.debug_mode=false` in staging/production; add unpaid-order `CouponUsage` release in `Admin\OrderController::updateStatus()`. |

---

## 5. Summary Status Matrix

| Status | Count | Modules |
| --- | ---: | --- |
| **Fully Implemented** | 11 | Foundation/Routing, Customer Auth & Onboarding, Admin Auth/RBAC, Catalog/Inventory/Search, Cart/Pricing/Checkout, Orders/Bookings/Portal, Events, Referral Programme, Wallet Ledger, In-App Notifications & Support, Policies & Knowledge Base |
| **Partially Implemented** | 1 | Coupon Management *(minor admin-cancel coupon release gap)* |
| **Requires Manual Verification** | 2 | Homepage/Hero/Header UI *(visual/GSAP scroll check)*, Voice Assistant *(interactive mic/HTTPS check; external AI excluded)* |
| **Not Implemented** | 0 | — *(Proposal/Deals/Bids excluded as out of scope)* |
| **Implemented but Broken** | 0 | — |

---

*Report generated read-only without modifying any application source files, database records, or dependencies.*
