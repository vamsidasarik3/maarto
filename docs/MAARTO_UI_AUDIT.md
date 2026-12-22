# Maarto Existing UI & Architecture Audit

**Application URL:** `http://abhi.vkrishna.in:8084/`  
**Framework:** Laravel `12.77.0` | PHP `8.4.16` | Bootstrap `5.3.3` | jQuery `3.7.1` | Font Awesome `6.5.2` | Chart.js `4.4.4`

---

## 1. Existing Layouts & Shared Components

| Type | File | Current State |
|---|---|---|
| Admin Shell Layout | `resources/views/layouts/admin.blade.php` | Bootstrap 5 + `admin-theme.css` + `admin.css`; system font stack |
| Admin Auth Layout | `resources/views/layouts/admin-auth.blade.php` | Dark slate wrapper, centered card |
| Customer Auth Layout | `resources/views/layouts/customer-auth.blade.php` | Uses `auth-wrapper--landing`, centered card |
| Customer Portal Layout | `resources/views/layouts/customer.blade.php` | Top navbar + container + footer |
| Public Homepage | `resources/views/welcome.blade.php` | Minimal centered auth card (`Service Marketplace Platform`) — needs full Whizz-style marketplace homepage |
| Admin Partials | `resources/views/admin/partials/{header,sidebar,footer,breadcrumbs,flash-messages}.blade.php` | Functional; uses generic `#2563eb` blue instead of Whizz `#1a87a4` / `#6dc9df` |
| Reusable Components | `resources/views/components/admin/{confirm-modal,page-title,stat-card,status-badge}.blade.php` | Clean; no hardcoded colors |

---

## 2. Existing Pages Inventory (43 Blade Views)

- **Public:** `welcome.blade.php` (Homepage). *(Note: Marketplace catalog/booking/product/event/provider modules are future phases in `config/deployment-modules.php` and do not exist in routes/controllers yet — we will NOT invent fake routes/controllers, and will build a rich, authentic Maarto homepage with real links to existing customer/admin entrypoints and reusable category/service/review/stat components.)*
- **Customer Auth (5 views):** `customer/auth/{login,register,forgot-password,reset-password,verify-email}.blade.php`
- **Customer Account (2 views):** `customer/{dashboard,profile}.blade.php`
- **Admin Auth (3 views):** `admin/auth/{login,forgot-password,reset-password}.blade.php`
- **Admin Panel (18 views):**
  - `admin/dashboard/index.blade.php`
  - `admin/users/{index,create,edit,show}.blade.php`
  - `admin/customers/{index,create,edit,show}.blade.php`
  - `admin/roles/{index,create,edit,_permission-matrix}.blade.php`
  - `admin/permissions/{index,create,edit}.blade.php`
  - `admin/profile/edit.blade.php`
  - `admin/settings/index.blade.php`
  - `admin/activity-logs/index.blade.php`

---

## 3. Design Inconsistencies Identified

1. **Typography:** Currently uses OS system fonts (`-apple-system, BlinkMacSystemFont, "Segoe UI"...`) instead of Whizz's **Manrope** (headings/display) + **Roboto** (body/UI).
2. **Colour Palette:** Currently uses generic SaaS blue (`#2563eb`) and slate (`#0f172a`) instead of Whizz's `#1a87a4` / `#6dc9df` / `#0f2b30` / `#f9fbfb` / `#cbf7ff` palette.
3. **Public Homepage:** `welcome.blade.php` is currently a single login-redirect card rather than a full Whizz-inspired home-services marketplace landing page (navbar, hero, service categories, how-it-works, featured services, trust stats, reviews, provider CTA, dark footer).
4. **Public vs. Auth vs. Customer Consistency:** Buttons are rectangular (`8px` radius) rather than Whizz's signature `50px` pill CTAs on public/customer pages, and cards use `12px` rather than `20px` soft-shadowed surfaces.
5. **Animations:** No subtle scroll-reveal or `prefers-reduced-motion` rules exist yet.
