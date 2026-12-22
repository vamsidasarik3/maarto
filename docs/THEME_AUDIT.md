# Maarto — `public/theme/` Directory Audit

**Inspected Directory:** `public/theme/` (untouched, read-only audit)  
**Contents:** Single exported Webflow theme (`whizz.webflow.io` / Whizz.com.au snapshot) containing `74` `.html` pages, `23` CSS files (`public/theme/assets/css/`), `7` JS files (`public/theme/assets/js/`), `36` local font files (`public/theme/assets/css/fonts/`), and `419` image/SVG assets (`public/theme/assets/images/`).

---

## 1. Theme Inventory & Pages

| Item | Details |
|---|---|
| **Theme Name** | Whizz Webflow Theme (`whizz.webflow.io`) |
| **Available Pages (`74` HTML)** | `index.html`, `about.html`, `booking-page.html`, `booking-page-home-clean.html`, `booking-page-end-of-lease-clean.html`, `commercial.html`, `commercial-cleaning.html`, `clean-with-us.html`, `contact.html`, `air-bnb-co-host.html`, `air-bnb-hobbyist.html`, `careers-*.html`, `faq-*.html` |
| **Core Stylesheets** | `style_b627b4b71ac5.css` (440 KB main Webflow layout/components), `style_edf2452733f3.css` (34 KB Manrope & Roboto `@font-face`), `style_41ce2509fa99.css` (7.5 KB tooltips), plus page/widget styles |
| **Font Families** | Headings: `Manrope` (300–700); Body/UI: `Roboto` (300–700) |
| **Colour Palette** | Primary Teal `#1a87a4`, Bright Cyan `#6dc9df`, CTA Cyan `#47bbd0`, Soft Ice `#cbf7ff`, Off-White `#f9fbfb`, Deep Teal-Navy `#0f2b30`, Deep Ocean Footer `#040f1a`, Text `#222222` / `#6e889a` |
| **Design Characteristics** | `1140px` container, generous `5rem` alternating sections (`#ffffff` / `#f9fbfb` / `#cbf7ff`), `50px` pill CTAs, `20px` rounded cards with soft diffused shadows (`14px 14px 40px rgba(118, 126, 173, 0.08)`), sticky white navbar, dark ocean footer |
| **Strengths** | Exact match to the Whizz reference visual language, clear typography scale, strong whitespace & hierarchy, clean pill buttons and card elevations |
| **Weaknesses (for direct drop-in)** | Built as static Webflow HTML/CSS with Australian cleaning copy, hashed asset names (`style_*.css`, `img_*.png`), and Webflow JS (`w-mod-js`) incompatible with Laravel Blade + Bootstrap 5 forms/validation/pagination |
| **Recommended Approach** | **Extract & centralize** its exact design tokens, typography (`Manrope` + `Roboto`), pill buttons, card system, alternating sections, header/footer structure, and subtle motion into Maarto's `admin-theme.css` + `maarto-public.css` and reusable Blade components, without copying Whizz branding/copy or Webflow runtime bloat |
