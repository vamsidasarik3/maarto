# Google Maps & Places API Integration

## Purpose
Provide current location detection, interactive map display, Google Places Autocomplete, forward/reverse geocoding, and structured extraction of pincode, city, state, country, latitude, and longitude across Maarto onboarding, addresses, checkout, service booking, and events.

## Account Registration Requirements
- Google Cloud Platform project with billing enabled.
- Enable **Maps JavaScript API**, **Places API**, and **Geocoding API**.

## Credentials Required
- **Browser Key (`GOOGLE_MAPS_API_KEY`):** Restricted via HTTP referrer (`https://www.maarto.com/*`, `https://staging.maarto.com/*`, `https://abhi.vkrishna.in:8443/*`).
- **Server Key (`GOOGLE_MAPS_SERVER_API_KEY`):** Restricted by VPS IP address for server-side Geocoding and Places API proxy routes.

## Environment Variables
```env
GOOGLE_MAPS_API_KEY=
GOOGLE_MAPS_SERVER_API_KEY=
GOOGLE_MAPS_MAP_ID=
```

## Setup Instructions
1. Create two separate restricted API keys in Google Cloud Console (never use one unrestricted key).
2. Add keys to `.env` and run `php artisan config:clear && php artisan config:cache`.
3. The existing `x-location-picker` Blade component and `maarto-location-picker.js` automatically activate when `GOOGLE_MAPS_API_KEY` is set.

## API Endpoints Used
- Browser: `https://maps.googleapis.com/maps/api/js?key=...&libraries=places`
- Server proxy (`GET /api/maps/geocode`): `https://maps.googleapis.com/maps/api/geocode/json`
- Server proxy (`GET /api/maps/autocomplete`): `https://maps.googleapis.com/maps/api/place/autocomplete/json` & `/place/details/json`

## Testing Procedure
- Run `php artisan test --filter=ThirdPartyIntegrationsTest` (mocked geocoding & autocomplete).
- Manual browser test: verify pin drag, current location, and autofill of `postal_code`, `city`, `state`, and `country` on `/addresses` and `/checkout`.

## Production Activation
1. Add `https://www.maarto.com/*` referrer restriction to `GOOGLE_MAPS_API_KEY`.
2. Add production VPS IP restriction to `GOOGLE_MAPS_SERVER_API_KEY`.
3. Set daily budget alerts/quotas in Google Cloud Billing.

## Known Limitations
- Google Maps Platform requires a linked billing account (includes a monthly free usage tier).
- Without keys, Maarto gracefully falls back to manual address entry.
