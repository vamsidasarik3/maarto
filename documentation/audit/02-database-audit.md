# Maarto — Comprehensive Database Audit Report (`02-database-audit.md`)

**Audit Date:** 2026-12-29  
**Database Engine:** MySQL (`maarto`, `utf8mb4`)  
**Scope:** Read-only schema, migration, foreign-key, index, constraint, model-alignment, and data-integrity audit.  
**Safety Note:** **Zero database modifications, destructive SQL, or migrations were executed.**

---

## 1. Executive Summary

| Metric | Verified Value |
| --- | ---: |
| **Total Tables** | `70` |
| **Total Migrations** | `40` |
| **Total Foreign Keys** | `73` |
| **Total Eloquent Models** | `53` |
| **Soft-Delete Tables** | `6` (`admin_users`, `brands`, `categories`, `products`, `services`, `users`) |
| **Soft-Delete Trait ↔ Column Mismatches** | **`0`** |
| **Model `$fillable` ↔ DB Column Mismatches** | **`0`** |
| **Float/Double Monetary Columns** | **`0`** (all money columns use `decimal`) |
| **Orphan Records Found (18 checks)** | **`0`** |
| **Duplicate Keys / Slugs / Phones** | **`0`** |
| **Redundant Indexes Found** | **`1`** (`users.users_phone_index`) |
| **Unnormalized Legacy Phone Rows** | **`2`** (`users.id` 2, 3 missing `+91`) |

Overall schema health is **strong**. Every key workflow has proper foreign keys, decimal monetary columns, matching Eloquent soft-delete traits, and zero orphan records. A small set of low/medium constraint hardening and legacy-cleanup items are recommended below.

---

## 2. Module-by-Module Database Support Assessment

| Module | Tables | Model Support | Schema Completeness |
| --- | --- | --- | --- |
| Customers & User Management | `users`, `otp_codes`, `password_reset_tokens`, `sessions` | `User`, `OtpCode` | Supported *(2 legacy unnormalized phones; redundant phone index; legacy `google_id`/`password` retained safely)* |
| Admin & RBAC | `admin_users`, `admin_password_reset_tokens`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `activity_log`, `settings` | `AdminUser`, `Setting` (+ Spatie models) | Fully Supported |
| Categories & Subcategories | `categories` (self-FK `parent_id`) | `Category` (6 relations) | Fully Supported |
| Products, Brands & Inventory | `products`, `brands`, `stock_adjustments` | `Product`, `Brand`, `StockAdjustment` | Fully Supported |
| Services & Service Categories | `services`, `categories` | `Service` (4 relations) | Fully Supported |
| Events & Event Bookings | `event_banners`, `event_categories`, `event_performers`, `event_requests`, `event_request_performers`, legacy `events` | `EventBanner`, `EventCategory`, `EventPerformer`, `EventRequest`, legacy `CustomerEvent` | Supported *(`events` table superseded by `event_requests`)* |
| Cart & Cart Items | `carts`, `cart_items` | `Cart`, `CartItem` | Fully Supported |
| Coupons & Usage | `coupons`, `coupon_usages` | `Coupon`, `CouponUsage` | Supported *(recommend unique index on `coupon_usages.order_id`)* |
| Orders & Order Items | `orders`, `order_items`, `shipment_records` | `Order`, `OrderItem`, `ShipmentRecord` | Fully Supported |
| Payments & Refunds | `payments`, `payment_refunds`, `payment_webhook_logs` | `Payment`, `PaymentRefund`, `PaymentWebhookLog` | Fully Supported |
| Service Bookings | `service_bookings` | `ServiceBooking` | Supported *(text-based technician assignment; no standalone `technicians` table per current scope)* |
| Addresses & Favourites | `customer_addresses`, `customer_favourites` | `CustomerAddress`, `CustomerFavourite` | Fully Supported |
| Reviews & Ratings | `reviews` | `Review` | Fully Supported *(polymorphic `reviewable_id` / `reviewable_type`)* |
| Referral Programme | `referral_settings`, `referral_commission_rules`, `referral_relationships`, `referral_tree`, `referral_commissions`, legacy `referrals` | `ReferralSetting`, `ReferralCommissionRule`, `ReferralRelationship`, `ReferralTree`, `ReferralCommission`, `Referral` | Supported *(recommend unique index on `referrals.referred_id`)* |
| Wallet & Transactions | `wallet_transactions` | `WalletTransaction` | Fully Supported *(composite unique `uniq_wallet_txn_ref_type_cat`)* |
| Support Tickets | `support_tickets`, `support_ticket_replies` | `SupportTicket`, `SupportTicketReply` | Fully Supported |
| Notifications | `notifications`, `notification_logs`, `notification_templates`, `customer_device_tokens` | `NotificationLog`, `NotificationTemplate`, `CustomerDeviceToken` | Fully Supported |
| Homepage & CMS | `banners`, `hero_media_items`, `homepage_sections` | `Banner`, `HeroMediaItem`, `HomepageSection` | Fully Supported |
| AI / Voice Assistant | `ai_conversations`, `ai_knowledge_entries`, `ai_live_sessions`, `ai_messages`, `ai_pending_actions`, `ai_usage_logs` | 6 `Ai*` models | Fully Supported |
| Integration / Ops Logs | `integration_logs`, `sms_logs`, `whatsapp_message_logs`, `identity_verification_records` | 4 corresponding models | Fully Supported |
| Framework / Queue | `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` | Laravel built-in | Fully Supported |

---

## 3. Complete Table-by-Table Inventory (All 70 Tables)

### A. Core Auth, Users, Admin & System

| Table Name | Rows | Purpose | Related Model(s) | Foreign Keys & Key Unique Constraints | Soft Delete | Missing Constraints / Notes |
| --- | ---: | --- | --- | --- | :---: | --- |
| `users` | 15 | Customer accounts | `User` (14 rels) | FK: `referred_by -> users.id`; UNI: `email`, `google_id`, `referral_code`, `phone` | Yes | **Low:** Redundant `users_phone_index` duplicates `users_phone_unique`. **Low:** 2 legacy phones lack `+91`. Legacy `google_id`/`password` nullable & preserved. |
| `otp_codes` | 8 | Hashed mobile OTP records | `OtpCode` | — | No | None critical; hashed codes with expiry & attempt limits. |
| `password_reset_tokens` | 0 | Legacy Laravel customer reset tokens | — | — | No | Unused under Mobile OTP-only customer auth. |
| `admin_users` | 2 | Admin accounts (`admin` guard) | `AdminUser` | UNI: `email` | Yes | None. |
| `admin_password_reset_tokens` | 0 | Admin password reset tokens | — | — | No | Framework standard. |
| `roles` | 7 | Spatie RBAC roles | Spatie `Role` | UNI: `(name, guard_name)` | No | Framework standard. |
| `permissions` | 71 | Spatie RBAC permissions | Spatie `Permission` | UNI: `(name, guard_name)` | No | Framework standard. |
| `model_has_roles` | 2 | Polymorphic role assignments | Spatie | FK: `role_id -> roles.id` | No | Polymorphic `model_id` (no FK by design). |
| `model_has_permissions` | 0 | Polymorphic direct permissions | Spatie | FK: `permission_id -> permissions.id` | No | Polymorphic `model_id` (no FK by design). |
| `role_has_permissions` | 134 | Role-permission pivot | Spatie | FK: `permission_id -> permissions.id`, `role_id -> roles.id` | No | None. |
| `activity_log` | 18 | Admin audit trail | Spatie `Activity` | — | No | Polymorphic `subject_id`/`causer_id`. |
| `settings` | 34 | Dynamic app/hero/pricing/integration settings | `Setting` | UNI: `key` | No | None. |
| `sessions` | 8 | Database sessions | Laravel | — | No | `user_id` nullable without FK (Laravel default). |
| `cache` / `cache_locks` | 2 / 0 | Cache & atomic lock tables | Laravel | — | No | Framework standard. |
| `jobs` / `job_batches` / `failed_jobs` | 0 / 0 / 0 | Queue infrastructure | Laravel | UNI: `failed_jobs.uuid` | No | Framework standard. |
| `migrations` | 40 | Migration history | Laravel | — | No | Framework standard. |

### B. Catalog, Services, Homepage & Events

| Table Name | Rows | Purpose | Related Model(s) | Foreign Keys & Key Unique Constraints | Soft Delete | Missing Constraints / Notes |
| --- | ---: | --- | --- | --- | :---: | --- |
| `categories` | 22 | Product/service categories & subcategories | `Category` (6 rels) | FK: `parent_id -> categories.id`; UNI: `slug` | Yes | None. |
| `brands` | 6 | Product brands | `Brand` | UNI: `slug` | Yes | None. |
| `products` | 41 | Storefront products & variants | `Product` (5 rels) | FK: `brand_id`, `category_id`, `subcategory_id`; UNI: `slug`, `sku` | Yes | None. |
| `stock_adjustments` | 0 | Inventory audit ledger | `StockAdjustment` | FK: `admin_user_id -> admin_users.id`, `product_id -> products.id` | No | None. |
| `services` | 20 | Bookable home services | `Service` (4 rels) | FK: `category_id`, `subcategory_id`; UNI: `slug` | Yes | None. |
| `banners` | 9 | Homepage hero/promo banners | `Banner` | — | No | None. |
| `hero_media_items` | 5 | Admin hero videos & gallery images | `HeroMediaItem` | — | No | None. |
| `homepage_sections` | 5 | Configurable homepage sections | `HomepageSection` | — | No | None. |
| `event_banners` | 2 | Events landing banners | `EventBanner` | — | No | None. |
| `event_categories` | 9 | Event categories | `EventCategory` | UNI: `slug` | No | None. |
| `event_performers` | 21 | Performers/acts per event category | `EventPerformer` | FK: `event_category_id -> event_categories.id`; UNI: `slug` | No | None. |
| `event_requests` | 11 | Customer event enquiry submissions | `EventRequest` (4 rels) | FK: `assigned_admin_id`, `event_category_id`, `user_id`; UNI: `request_number`, `confirm_token_hash` | No | None. |
| `event_request_performers` | 22 | Selected performers pivot | Pivot | FK: `event_request_id`, `event_performer_id`; UNI: `evt_req_perf_unique` | No | None. |
| `events` | 1 | **Legacy** event requests table | `CustomerEvent` | FK: `user_id -> users.id` | No | **Low:** Superseded by `event_requests`; archive/retire in future cleanup if unused. |

### C. Cart, Coupons, Orders, Payments, Bookings & Addresses

| Table Name | Rows | Purpose | Related Model(s) | Foreign Keys & Key Unique Constraints | Soft Delete | Missing Constraints / Notes |
| --- | ---: | --- | --- | --- | :---: | --- |
| `carts` | 2 | Persistent guest & customer carts | `Cart` | FK: `user_id -> users.id` | No | None. |
| `cart_items` | 1 | Cart line items | `CartItem` | FK: `cart_id`, `product_id`; UNI: `(cart_id, product_id, variant)` | No | None. |
| `coupons` | 9 | Discount coupon definitions | `Coupon` | UNI: `code` | No | None. |
| `coupon_usages` | 0 | Coupon redemption audit | `CouponUsage` | FK: `coupon_id`, `order_id`, `user_id` | No | **Medium:** Add unique index on `order_id` to guarantee 1 redemption per order at DB level. |
| `customer_addresses` | 15 | Saved delivery/service addresses | `CustomerAddress` | FK: `user_id -> users.id` | No | `place_id` is external Google Places ID string (no FK). |
| `customer_favourites` | 2 | Product/service favourites | `CustomerFavourite` | FK: `user_id -> users.id`; UNI: `cust_fav_unique` | No | Polymorphic `favourable_id` (no FK by design). |
| `orders` | 19 | Product orders | `Order` (4 rels) | FK: `address_id`, `user_id`; UNI: `order_number` | No | Immutable `address_snapshot` JSON present. |
| `order_items` | 25 | Order line items | `OrderItem` | FK: `order_id`, `product_id` | No | None. |
| `payments` | 19 | Gateway payment records | `Payment` | FK: `order_id`, `user_id`; UNI: `gateway_order_id`, `gateway_payment_id` | No | None. |
| `payment_refunds` | 0 | Refund records & wallet restoration | `PaymentRefund` | FK: `admin_user_id`, `order_id`, `payment_id`; UNI: `gateway_refund_id` | No | None. |
| `payment_webhook_logs` | 0 | Idempotent webhook log | `PaymentWebhookLog` | UNI: `event_id` | No | None. |
| `shipment_records` | 0 | Shipment tracking records | `ShipmentRecord` | FK: `order_id -> orders.id`; UNI: `(order_id, provider)` | No | `courier_id` is external ID string. |
| `service_bookings` | 6 | Service bookings & lifecycle | `ServiceBooking` | FK: `address_id`, `service_id`, `user_id`; UNI: `booking_number` | No | Text-based technician fields (no `technicians` table per current scope). |
| `reviews` | 50 | Product/service ratings & reviews | `Review` | FK: `user_id -> users.id` | No | Polymorphic `reviewable_id` / `reviewable_type`. |

### D. Referral Programme, Wallet, Support & Notifications

| Table Name | Rows | Purpose | Related Model(s) | Foreign Keys & Key Unique Constraints | Soft Delete | Missing Constraints / Notes |
| --- | ---: | --- | --- | --- | :---: | --- |
| `referral_settings` | 1 | Referral programme config | `ReferralSetting` | — | No | Single-row settings table. |
| `referral_commission_rules` | 3 | Level-wise commission rules | `ReferralCommissionRule` | UNI: `level` | No | None. |
| `referral_relationships` | 6 | Direct parent-child referral edges | `ReferralRelationship` | FK: `referred_user_id`, `referrer_user_id`; UNI: `referred_user_id` | No | None. |
| `referral_tree` | 11 | Closure table for ancestors/descendants | `ReferralTree` | FK: `ancestor_id`, `descendant_id`; UNI: `uniq_referral_tree_pair` | No | None. |
| `referral_commissions` | 11 | Level-wise commission ledger | `ReferralCommission` (5 rels) | FK: `beneficiary_user_id`, `referral_relationship_id`, `referred_user_id`, `reversed_by_admin_id`, `wallet_transaction_id`; UNI: `uniq_ref_comm_beneficiary_referred_level` | No | None. |
| `referrals` | 13 | Legacy invite & checkout benefit table | `Referral` | FK: `checkout_order_id`, `referred_id`, `referrer_id`; UNI: `code` | No | **Medium:** Add unique index on `referred_id` to match `referral_relationships`. |
| `wallet_transactions` | 21 | Immutable wallet ledger | `WalletTransaction` | FK: `order_id`, `user_id`; UNI: `uniq_wallet_txn_ref_type_cat` `(reference, type, category)` | No | Zero NULL `type`/`category`; zero negative balances. |
| `support_tickets` | 1 | Customer support tickets | `SupportTicket` | FK: `user_id -> users.id`; UNI: `ticket_number` | No | None. |
| `support_ticket_replies` | 3 | Ticket conversation thread | `SupportTicketReply` | FK: `admin_user_id`, `support_ticket_id`, `user_id` | No | None. |
| `notifications` | 16 | Laravel database notifications | Laravel | — | No | Polymorphic `notifiable_id` (Laravel default). |
| `notification_logs` | 0 | Multi-channel delivery audit | `NotificationLog` | FK: `user_id -> users.id`; UNI: `uniq_notif_log_idempotency` | No | None. |
| `notification_templates` | 71 | Admin-managed templates | `NotificationTemplate` | UNI: `uniq_notif_tpl_event_channel` | No | None. |
| `customer_device_tokens` | 0 | Push device tokens | `CustomerDeviceToken` | FK: `user_id -> users.id`; UNI: `token_hash` | No | None. |

### E. AI / Voice Assistant & Integration Logs

| Table Name | Rows | Purpose | Related Model(s) | Foreign Keys & Key Unique Constraints | Soft Delete | Notes |
| --- | ---: | --- | --- | --- | :---: | --- |
| `ai_conversations` | 12 | Voice/AI sessions | `AiConversation` | FK: `user_id`; UNI: `uuid` | No | None. |
| `ai_knowledge_entries` | 12 | Admin KB entries | `AiKnowledgeEntry` | FK: `updated_by_admin_id`; UNI: `slug` | No | None. |
| `ai_live_sessions` | 15 | Live voice sessions | `AiLiveSession` | FK: `ai_conversation_id`, `user_id`; UNI: `uuid` | No | None. |
| `ai_messages` | 72 | Conversation turns | `AiMessage` | FK: `ai_conversation_id` | No | None. |
| `ai_pending_actions` | 0 | Pending confirmed actions | `AiPendingAction` | FK: `ai_conversation_id`, `user_id`; UNI: `token` | No | None. |
| `ai_usage_logs` | 94 | Usage telemetry | `AiUsageLog` | FK: `ai_conversation_id`, `user_id` | No | None. |
| `integration_logs` | 4 | External API audit log | `IntegrationLog` | — | No | Operational log table. |
| `sms_logs` | 4 | SMS dispatch audit log | `SmsLog` | — | No | No OTP values stored. |
| `whatsapp_message_logs` | 0 | WhatsApp message audit | `WhatsAppMessageLog` | FK: `user_id`; UNI: `wamid` | No | Operational log table. |
| `identity_verification_records` | 0 | KYC verification audit | `IdentityVerificationRecord` | FK: `user_id`; UNI: `reference_id` | No | Operational log table. |

---

## 4. Integrity Check Results (All 18 Checks)

| Check | Count | Status |
| --- | ---: | --- |
| Orphan `customer_addresses` → `users` | `0` | Pass |
| Orphan `cart_items` → `carts` / `products` | `0` / `0` | Pass |
| Orphan `order_items` → `orders` | `0` | Pass |
| Orphan `service_bookings` → `users` / `services` | `0` / `0` | Pass |
| Orphan `event_request_performers` → `event_requests` | `0` | Pass |
| Orphan `reviews` → `users` | `0` | Pass |
| Orphan `referral_relationships` (`referrer` / `referred`) | `0` / `0` | Pass |
| Orphan `referral_tree` (`ancestor` / `descendant`) | `0` / `0` | Pass |
| Orphan `referral_commissions` → `users` | `0` | Pass |
| Orphan `wallet_transactions` → `users` | `0` | Pass |
| Orphan `support_ticket_replies` → `support_tickets` | `0` | Pass |
| Orphan `categories.parent_id` → `categories.id` | `0` | Pass |
| Orphan `products.category_id` / `services.category_id` | `0` / `0` | Pass |
| Duplicate `users.phone` / `coupons.code` / `referral_commissions` key | `0` / `0` / `0` | Pass |
| Negative `coupon_usages.discount_amount` | `0` | Pass |
| Unnormalized `users.phone` (missing `+` prefix) | **`2`** | Low (auto-upgraded on OTP login) |

---

## 5. Recommended Corrections (Non-Destructive Future Migrations)

1. **Medium — Add unique index on `coupon_usages.order_id`:** Ensures database-level enforcement of at most one coupon redemption per order even under concurrent webhooks/callbacks.
2. **Medium — Add unique index on `referrals.referred_id`:** Matches `referral_relationships_referred_user_id_unique` so legacy referral benefit records can never duplicate for the same referred user.
3. **Low — Drop redundant index `users_phone_index`:** Already covered by `users_phone_unique` on `users.phone`.
4. **Low — Normalize 2 legacy phone rows (`users.id` 2, 3):** Prefix with `+91` during scheduled maintenance (safe today because `OtpService::findUserByPhone()` already matches 10-digit legacy rows).
5. **Low — Retire legacy `events` table (`1` row) & `CustomerEvent` model:** Only after confirming the single legacy row is migrated/archived and removing `User::events()`.
6. **Low — Verify unused `password_reset_tokens` table:** Retain or drop in a later cleanup cycle if customer password login remains permanently retired.

---

*Read-only database audit complete. No SQL writes, DDL statements, or migrations were executed.*
