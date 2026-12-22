# Maarto — Database Design

## Core Authentication & RBAC Tables
- `admin_users` — Internal administrators (`admin` guard, `SoftDeletes`).
- `admin_password_reset_tokens` — Separate admin reset tokens.
- `users` — Customers (`web` guard, `SoftDeletes`, `phone`, `phone_verified_at`, `google_id`, `avatar`, `auth_provider`, `default_city`, `onboarding_completed_at`, `status`).
- `password_reset_tokens` — Customer reset tokens.
- `otp_codes` — Hashed 6-digit OTPs (`phone`, `purpose`, `code_hash`, `attempts`, `max_attempts`, `expires_at`, `verified_at`, `ip_address`).
- `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` — Spatie Permission (`guard_name = 'admin'`).
- `settings`, `activity_log`, `notifications`, `sessions`, `cache`, `jobs`.

## Catalog, Discovery, Reviews & Location Tables
- `categories` — Self-referencing `parent_id` for categories & subcategories, `slug` (unique), `image`, `icon`, `sort_order`, `is_active`, `is_featured`, `SoftDeletes`.
- `services` — `category_id` (restrict delete), `subcategory_id` (null on delete), `title`, `slug` (unique), `starting_price`, `duration_minutes`, `included_features` (JSON), `addons` (JSON), `is_featured`, `is_trending`, `is_active`, `rating_avg`, `rating_count`, `SoftDeletes`.
- `products` — `category_id` (restrict delete), `subcategory_id` (null on delete), `title`, `slug` (unique), `sku` (unique), `price`, `compare_at_price`, `stock_qty`, `specifications` (JSON), `variants` (JSON), `is_featured`, `is_trending`, `is_active`, `rating_avg`, `rating_count`, `SoftDeletes`.
- `reviews` — Polymorphic (`reviewable_type`, `reviewable_id`), `user_id` (cascade delete), `rating` (1–5), `title`, `comment`, `is_approved`.
- `banners` — `title`, `subtitle`, `cta_text`, `cta_url`, `image`, `placement`, `sort_order`, `is_active`.
- `customer_addresses` — `user_id` (cascade delete), `label`, `recipient_name`, `phone`, `address_line_1`, `address_line_2`, `city`, `state`, `postal_code`, `country`, `latitude`, `longitude`, `place_id`, `is_default`.
