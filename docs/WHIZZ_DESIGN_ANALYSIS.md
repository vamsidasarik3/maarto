# Whizz.com.au — Reference Design Analysis

**Inspected URL:** `https://whizz.com.au/`  
**Inspected Stylesheet:** `https://cdn.prod.website-files.com/605987dd1506e4defb53645f/css/whizz.webflow.shared.d80efb58b.css`  
**Inspection Method:** Direct HTTP HTML & CSS extraction (`96,466` bytes HTML, `428,748` bytes CSS). *(Note: Live Chrome DevTools computed-style inspection was unavailable because Chrome remote debugging is not enabled on this host; all font families, HEX values, radii, shadows, and breakpoints below are directly verified from Whizz's live HTML & CSS.)*

---

## 1. Typography Specification

Extracted from `WebFont.load` in `whizz.com.au` HTML and `font-family` declarations in the production stylesheet:

| Role | Font Family | Weights | Source |
|---|---|---|---|
| Display / Headings (`h1`–`h4`) | **Manrope**, sans-serif | 300, 400, 500, 600, 700 | Google Fonts (open-source, OFL) |
| Body / UI / Buttons | **Roboto**, sans-serif | 300, 400, 500, 600, 700 | Google Fonts (open-source, Apache 2.0) |
| Navigation | **Manrope** / **Roboto**, sans-serif | 500, 600 | Google Fonts |
| Icons | Font Awesome 5 (`Font Awesome 6` in Maarto) | 400, 900 | Locally hosted in Maarto |

- **Base Typography Scale (from `whizz.webflow.shared.d80efb58b.css`):**
  - `body`: `14px`–`16px`, `line-height: 1.5` (`20px`–`24px`)
  - `h1`: `38px`–`48px` desktop, `line-height: 1.15` (`44px`), `font-weight: 700`
  - `h2`: `32px`, `line-height: 1.15` (`36px`), `font-weight: 700`
  - `h3`: `24px`, `line-height: 1.25` (`30px`), `font-weight: 600`

---

## 2. Verified Colour Palette

| Token Role | Verified HEX | Usage in Whizz CSS |
|---|---|---|
| Primary Brand Teal | `#1a87a4` | Primary links, headings, brand accents (26 occurrences) |
| Bright Cyan Accent | `#6dc9df` | Highlights, icons, hover states (26 occurrences) |
| Interactive Cyan | `#47bbd0` | Primary CTAs and pill buttons |
| Soft Ice Tint | `#cbf7ff` | Hero/feature tinted backgrounds, icon wells |
| Off-White Surface | `#f9fbfb` | Alternating section backgrounds |
| Deep Teal-Navy | `#0f2b30` | Dark contrast sections, strong headings, dark buttons |
| Deep Ocean | `#040f1a` | Footer background |
| Primary Text | `#222222` / `#333333` | Body copy |
| Muted Slate | `#6e889a` / `#a1b3b7` | Secondary text, captions, borders |
| Pure White | `#ffffff` | Cards, navbar, primary page background |

---

## 3. Layout, Spacing, Radii & Shadows

- **Containers:** `1140px` primary container; `940px` narrow content container.
- **Responsive Breakpoints:** `991px` (tablet), `767px` (mobile landscape), `479px` (mobile portrait).
- **Border Radii:**
  - Pill CTAs / badges: `50px` / `100px`
  - Feature / service / review cards: `20px` (primary), `12px` (compact)
  - Form inputs / small controls: `8px`–`10px`
- **Shadows:**
  - Soft diffused card shadow: `14px 14px 40px rgba(118, 126, 173, 0.08)`
  - Elevated card shadow: `1px 1px 60px -8px rgba(161, 179, 183, 0.56)`
- **Button Specifications:**
  - Pill shape (`border-radius: 50px`), generous padding (`12px 28px` / `15px 30px`), `font-weight: 500`–`600`, smooth background/transform hover transitions.
- **Page Structure Observed:**
  - Clean sticky white header with brand logo left, navigation links center/right, and pill CTA buttons.
  - High-impact hero section with bold `Manrope` headline, clear value proposition, primary pill CTA, and service visual/trust indicators.
  - Alternating `#ffffff` and `#f9fbfb` / `#cbf7ff` sections: Service Categories, How It Works (3 steps), Featured Services, Trust & Statistics, Customer Reviews, Provider CTA, and `#040f1a` / `#0f2b30` dark ocean footer.
