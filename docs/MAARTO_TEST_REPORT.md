# Maarto — Implementation & Testing Report

**Command Executed:** `php artisan test` (SQLite `:memory:` via `phpunit.xml`)  
**Result:** **72 passed (348 assertions)** | **0 failed** | Duration: **54.53s**

---

## Test Suite Breakdown

| Test Suite | Tests | Status | Coverage |
|---|---|---|---|
| `Unit\ExampleTest` | 1 | Passed | Baseline unit assertion |
| `Feature\ExampleTest` | 1 | Passed | Public homepage (`GET /`) HTTP 200 |
| `Feature\AdminAuthTest` | 9 | Passed | Admin login, throttling, inactive/soft-deleted rejection, guard separation, reset, logout |
| `Feature\AdminCustomerManagementTest` | 5 | Passed | Customer CRUD, suspension session rejection, filters, RBAC, dashboard stats |
| `Feature\AdminRbacTest` | 5 | Passed | Role/permission CRUD, protected roles, direct permissions |
| `Feature\AdminSystemModulesTest` | 4 | Passed | Dashboard stats, profile/password, settings + CSV activity export, idempotent seeders |
| `Feature\AdminUserManagementTest` | 4 | Passed | Admin CRUD, self-protection, privilege escalation prevention, search/filters |
| `Feature\CustomerAuthTest` | 13 | Passed | Email/password registration, verification, reset, mocked Google OAuth, guard separation |
| `Feature\DeploymentModuleTest` | 5 | Passed | `deploy:modules`, `deploy:migrate-module`, `deploy:health-check` |
| `Feature\MobileOtpAuthTest` | 4 | Passed | OTP registration, OTP login, duplicate block, cooldown/expiry/reuse/suspended rejection |
| `Feature\AdminCatalogTest` | 3 | Passed | Categories, subcategories, safe delete protection, services, products, review moderation, RBAC |
| `Feature\PublicDiscoveryAndDetailsTest` | 4 | Passed | Dynamic homepage, search & JSON autocomplete, browse filters/sort, approved-only reviews, 404 |
| `Feature\CustomerAddressAndLocationTest` | 2 | Passed | Onboarding, saved address CRUD, default address toggle, ownership `403` |
| `Feature\SecurityAuditTest` | 12 | Passed | Validation, XSS escaping, SQLi safety, permission revocation, log secret sanitization, guard isolation |

---

## Issues Found & Fixed During Testing
1. **`Undefined array key "slug"` / `"sku"`** in `Admin\CategoryController`, `Admin\ServiceController`, and `Admin\ProductController` when optional fields were omitted from POST/PUT requests → Fixed with `($validated['slug'] ?? null) ?: ...` and verified via `AdminCatalogTest`.
2. **`ExampleTest` missing `RefreshDatabase`** after homepage became database-driven → Added `use RefreshDatabase;` in `tests/Feature/ExampleTest.php`.

---

## Environment Notes
- **MySQL Live Migration/Seeding:** Local XAMPP MySQL (`127.0.0.1:3306`) is currently stopped on this host. When starting XAMPP MySQL, run `php artisan migrate --force && php artisan db:seed --force` to apply the 8 new migrations and `CatalogSeeder` to the live `maarto` MySQL database.
- **External Credentials Pending:** `SMS_DRIVER` (currently `log`), `GOOGLE_CLIENT_ID`/`SECRET`, and `GOOGLE_MAPS_API_KEY` remain unconfigured in `.env` until client credentials are supplied.
