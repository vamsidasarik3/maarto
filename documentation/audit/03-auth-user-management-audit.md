# Maarto — Authentication & User Management Audit (`03-auth-user-management-audit.md`)

**Audit Date:** 2026-12-29  
**Scope:** Read-only audit of Customer Authentication, Admin Authentication, OTP logic, Sessions, RBAC, Middleware Isolation, Profile Management, and User Activation/Deactivation.  
**Safety Note:** **Zero existing files or database records were modified.**

---

## 1. Business Rule Compliance Matrix

| Expected Business Rule | Actual Implementation | Compliant? | Evidence |
| --- | --- | :---: | --- |
| Customer auth uses **Mobile Number + OTP only** | Unified Mobile + OTP form on `GET /login` and `GET /login/otp`. No email/password customer login or Google OAuth routes exist. | **Yes** | `routes/web.php`, `Customer\Auth\LoginController`, `OtpAuthController` |
| **No separate customer signup page** | No `POST /register` route or signup view exists. | **Yes** | `routes/web.php` |
| `/register` redirects to mobile OTP flow | `Customer\Auth\RegisterController@showRegistrationForm` redirects to `route('login')` while preserving `?ref=`. | **Yes** | `app/Http/Controllers/Customer/Auth/RegisterController.php` |
| New customer created **only after successful OTP verification** | `OtpAuthController::send()` creates only an `otp_codes` row. `User::create()` executes strictly inside `OtpAuthController::verify()` inside a locked transaction. | **Yes** | `app/Http/Controllers/Customer/Auth/OtpAuthController.php` |
| Existing customer logged in without duplicates | `OtpService::findUserByPhone()` matches canonical E.164 and legacy 10-digit formats (`lockForUpdate()`); `users_phone_unique` + `UniqueConstraintViolationException` fallback prevent duplicates. | **Yes** | `app/Services/Auth/OtpService.php`, `OtpAuthController::verify()` |
| Profile completion / onboarding after OTP if required | Redirects to `onboarding.show` when `$isNew \|\| $user->needsOnboarding()`; otherwise `redirect()->intended(route('dashboard'))`. | **Yes** | `OtpAuthController.php:260-265` |
| Separate admin authentication | Dedicated `admin` guard, `admin_users` provider, `admin_password_reset_tokens` broker, and `AdminAuthenticate` / `AdminGuest` middleware. | **Yes** | `config/auth.php`, `app/Http/Middleware/AdminAuthenticate.php` |

---

## 2. Actual Authentication Workflow Diagram

```mermaid
flowchart TD
    A["Visitor opens /register"] -->|"302 redirect (preserves ?ref=)"| B["GET /login or /login/otp"]
    B --> C["Customer enters Country Code + Mobile Number"]
    C --> D["POST /login/otp/send (throttle:6,1)"]
    D --> E{"Valid number & active/not trashed?"}
    E -- "No" --> B
    E -- "Yes" --> F["RateLimiter (5/phone/15m, 15/IP/15m) & 60s cooldown"]
    F --> G["Invalidate previous unverified OTPs & hash new OTP into otp_codes"]
    G --> H{"OTP_DELIVERY_MODE"}
    H -- "static (blocked in production)" --> I["Skip SMS API; show Testing Mode banner"]
    H -- "sms" --> J["Dispatch via SmsService (invalidate OTP if send fails)"]
    I --> K["Customer enters OTP"]
    J --> K
    K --> L["POST /login/otp/verify (throttle:10,1)"]
    L --> M{"Valid hash, not expired, attempts < max?"}
    M -- "No" --> N["Increment attempts / IP rate limit; reject"]
    M -- "Yes" --> O["DatabaseRetry::transaction + lockForUpdate on otp_codes & users"]
    O --> P{"Existing user by phone?"}
    P -- "Yes (inactive/trashed)" --> Q["Consume OTP; reject login"]
    P -- "Yes (active)" --> R["Verify phone, upgrade legacy format, consume OTP"]
    P -- "No" --> S["Create User (auth_provider=otp), consume OTP, attribute referral"]
    R --> T["Auth::guard('web')->login($user, true) + session()->regenerate()"]
    S --> T
    T --> U["Merge guest cart + record last_login_at/ip"]
    U --> V{"isNew or needsOnboarding()?"}
    V -- "Yes" --> W["Redirect -> /onboarding"]
    V -- "No" --> X["Redirect -> intended / /dashboard"]
```

---

## 3. Detailed Security & Component Audit

### 3.1 OTP Generation, Verification, Expiry, Reuse & Rate Limiting
- **Storage & Hashing:** Plaintext OTP codes are **never stored** in `otp_codes` and **never logged**; `code_hash` uses `Hash::make()`.
- **Expiry:** Default `5` minutes (`config('integrations.sms.otp_expiry', 300)`), checked via `$otp->isExpired()`.
- **Reuse Prevention:** Calling `send()` invalidates prior unverified OTPs (`verified_at = now()`); `verify()` locks the `otp_codes` row (`lockForUpdate()`) inside `DatabaseRetry::transaction()` and rejects already-consumed rows.
- **Attempt Limits:** Default `5` attempts per OTP (`max_attempts`), incremented on mismatch.
- **Rate Limiting:**
  - Route throttle: `throttle:6,1` on `/login/otp/send` and `/login/otp/resend`; `throttle:10,1` on `/login/otp/verify`.
  - Application `RateLimiter`: `5` sends/phone per `15` min, `15` sends/IP per `15` min, `60s` resend cooldown, `10` verify failures/IP+phone per `10` min.
- **Static Testing Mode Guard:** `OtpService::isStaticOtpActive()` unconditionally returns `false` when `app()->environment('production')`.

### 3.2 Duplicate Mobile Numbers & Concurrency
- **DB constraint:** `users.phone` has unique index `users_phone_unique`.
- **Legacy normalization:** `OtpService::findUserByPhone()` matches E.164, 10-digit, `0`-prefixed, and formatted variants and safely upgrades to E.164 on login when no conflict exists.
- **Race safety:** `OtpAuthController::verify()` uses `DatabaseRetry::transaction()` (bounded deadlock retry) and catches `UniqueConstraintViolationException` to authenticate the single created customer row.
- **Observed data note:** `2` legacy user rows (`id: 2`, `id: 3`) store 10-digit numbers without `+91` (safe today, recommended to normalize).

### 3.3 Session Management, Remember Me & Logout
- **Session regeneration:** Both `OtpAuthController::verify()` and `Admin\Auth\LoginController::login()` call `$request->session()->regenerate()`.
- **Logout:** Customer (`POST /logout`) and Admin (`POST /admin/logout`) log out their respective guard, call `$request->session()->invalidate()`, and call `$request->session()->regenerateToken()`.
- **No-cache headers:** Both `AdminAuthenticate` and `CustomerAuthenticate` send `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`, `Pragma: no-cache`, and `Expires` headers so browser Back buttons cannot display stale authenticated pages.
- **Remember Me:**
  - **Customer:** `OtpAuthController::verify()` always passes `remember: true` (standard mobile-app-like persistence; no checkbox shown).
  - **Admin:** Optional checkbox (`$request->boolean('remember')`).

### 3.4 Admin Authentication, Password Reset & RBAC
- **Guard:** `admin` (`App\Models\AdminUser`, `admin_users` table, soft deletes enabled).
- **Login:** Email + password with `status => 'active'` check, soft-delete check, throttle (`5` attempts / `60s` per key), `last_login_at` recording, activity log entry.
- **Password Reset:** Dedicated `admin_password_reset_tokens` table (`expire: 60`, `throttle: 60`) via `Admin\Auth\PasswordResetController`.
- **RBAC:** Spatie Permission (`guard_name = 'admin'`), `7` roles, `71` permissions, `134` role-permission grants. All `164` admin routes sit under `admin.auth` / `admin.guest`, and all mutation routes enforce `permission:` middleware.

### 3.5 Cross-Guard Isolation (Customer vs Admin)
- **Can customers access admin routes?** **No.** `AdminAuthenticate` checks `Auth::guard('admin')->check()` exclusively and calls `Auth::shouldUse('admin')`; a `web`-authenticated customer is redirected to `/admin/login` (or `401` JSON). Verified in `AdminAuthTest` and `SecurityAuditTest`.
- **Can admins accidentally access customer-only routes?** **No.** `CustomerAuthenticate` checks `Auth::guard('web')->check()` exclusively and calls `Auth::shouldUse('web')`; an `admin`-only session is redirected to `/login` (or `401` JSON).
- **Dual-session note:** Because both guards share one browser session cookie, a developer logged in as *both* admin and customer in the same browser will have both guard keys in the session; logging out of either calls `session()->invalidate()`, which cleanly terminates both sessions.

### 3.6 Customer Profile Management & Activation/Deactivation
- **Profile:** `Customer\ProfileController` manages profile edits, avatar upload/removal, and phone uniqueness.
- **Activation / Deactivation:** Checked in `OtpAuthController::send()`, `OtpAuthController::verify()`, and on every authenticated request in `CustomerAuthenticate` (and `AdminAuthenticate` for admins). Inactive or soft-deleted users are immediately logged out and invalidated.

---

## 4. Deviations & Minor Issues Identified

| # | Severity | Location | Finding / Deviation |
| --- | --- | --- | --- |
| 1 | **Medium (UX Bug)** | `app/Http/Middleware/CustomerAuthenticate.php:36` | When an active customer is deactivated/suspended mid-session, `CustomerAuthenticate` redirects to `route('login')` with error key **`'email'`** instead of **`'phone'`**. Because `resources/views/customer/auth/otp.blade.php` displays `@error('phone')` and `@error('country_code')`, the user will not see the suspension message on screen. |
| 2 | **Low (Legacy Remnant)** | `config/auth.php:32-37`, `routes/web.php` | Legacy `passwords.users` broker (`password_reset_tokens`) and `EmailVerificationController` routes (`email/verify*`) remain defined even though customer auth is strictly Mobile + OTP (nullable email). |
| 3 | **Low (UX Note)** | `app/Http/Controllers/Customer/Auth/OtpAuthController.php:249` | `Auth::guard('web')->login($user, true)` always sets a remember-me cookie without a user-facing toggle. Confirm whether persistent login is desired on shared devices. |
| 4 | **Low (Data/Index)** | `users` table | `2` legacy phone values (`id: 2`, `id: 3`) lack `+91` prefix, and redundant index `users_phone_index` duplicates `users_phone_unique`. |
| 5 | **Low (Naming/Routes)** | `routes/web.php` | Both `GET /login` (`login`) and `GET /login/otp` (`login.otp`) render the same OTP view. Harmless, though `login.otp` acts as the redirect target during verification/resend. |

---

## 5. Summary Assessment

The Maarto authentication and user management architecture is **well-engineered and compliant with the Mobile + OTP-only business rule**. Cross-guard isolation between `web` and `admin`, OTP hashing/expiry/reuse/rate-limiting, deadlock retry, session regeneration, no-cache headers, and Spatie RBAC are all properly implemented. Only **1 minor UX bug** (`CustomerAuthenticate` flashing `'email'` instead of `'phone'`) and minor legacy remnants (`EmailVerificationController`, `passwords.users`, 2 unnormalized phones, redundant phone index) warrant follow-up.

*Read-only audit complete. No existing files or database records were modified.*
