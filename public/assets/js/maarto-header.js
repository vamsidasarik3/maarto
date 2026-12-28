/**
 * Maarto Header Interactions — Event-Delegated & Soft-Nav Safe
 *
 * Handles:
 *  - Expandable Search Drawer (smooth toggle, autofocus, Escape/outside close,
 *    live autocomplete powered by existing route('search.autocomplete')).
 *  - Dynamic Location Selection Modal (#mhLocationModal):
 *      * Never hardcodes a default city.
 *      * Auto-opens on first visit when no saved location exists.
 *      * Browser Geolocation -> Google Geocoder -> /api/maps/geocode proxy -> Nominatim fallback.
 *      * Manual search via Google Places Autocomplete -> /api/maps/autocomplete proxy fallback.
 *      * Persists city, locality & postal code via localStorage + cookies, syncs header & voice assistant.
 */
(function (window, document) {
    'use strict';

    if (window.__maartoHeaderInit) {
        return;
    }
    window.__maartoHeaderInit = true;

    const CITY_STORAGE_KEY = 'maarto_preferred_city';
    const META_STORAGE_KEY = 'maarto_preferred_location';
    const DISMISS_SESSION_KEY = 'maarto_location_modal_dismissed';
    const CITY_COOKIE_NAME = 'maarto_city';
    const PIN_COOKIE_NAME = 'maarto_pincode';

    let searchTimer = null;
    let placesTimer = null;
    let googlePlacesPromise = null;
    let googleAutocompleteBoundFor = null;
    let modalInstance = null;

    function getHeader() {
        return document.querySelector('[data-maarto-header]');
    }

    function readCookie(name) {
        try {
            const match = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)'));
            return match ? decodeURIComponent(match[1]) : '';
        } catch (_) {
            return '';
        }
    }

    function readSavedCity() {
        try {
            return (window.localStorage.getItem(CITY_STORAGE_KEY) || readCookie(CITY_COOKIE_NAME) || '').trim();
        } catch (_) {
            return readCookie(CITY_COOKIE_NAME).trim();
        }
    }

    function persistLocation(city, meta = {}) {
        const clean = String(city || '').trim().slice(0, 60);
        if (!clean) return '';
        const pincode = String(meta.postal_code || '').trim().slice(0, 12);
        const locality = String(meta.locality || '').trim().slice(0, 80);

        try {
            window.localStorage.setItem(CITY_STORAGE_KEY, clean);
            window.localStorage.setItem(META_STORAGE_KEY, JSON.stringify({ city: clean, locality, postal_code: pincode }));
        } catch (_) {}
        try {
            document.cookie = `${CITY_COOKIE_NAME}=${encodeURIComponent(clean)}; path=/; max-age=2592000; SameSite=Lax`;
            if (pincode) {
                document.cookie = `${PIN_COOKIE_NAME}=${encodeURIComponent(pincode)}; path=/; max-age=2592000; SameSite=Lax`;
            }
        } catch (_) {}

        applyCityToUi(clean);
        document.dispatchEvent(new CustomEvent('maarto:city-changed', {
            detail: { city: clean, locality, postal_code: pincode },
        }));
        return clean;
    }

    function applyCityToUi(city) {
        const clean = String(city || '').trim();
        const label = clean ? (clean.length > 18 ? clean.slice(0, 17) + '…' : clean) : 'Select Location';
        document.querySelectorAll('[data-mh-city-label]').forEach((el) => {
            el.textContent = label;
        });
        document.querySelectorAll('[data-mh-city-preview]').forEach((el) => {
            el.textContent = clean || 'None yet';
        });
        document.querySelectorAll('[data-mh-city-option]').forEach((btn) => {
            const match = Boolean(clean) && (btn.getAttribute('data-mh-city-option') || '').toLowerCase() === clean.toLowerCase();
            btn.classList.toggle('is-selected', match);
        });
        const vaRoot = document.getElementById('maartoVoiceRoot');
        if (vaRoot && clean) {
            vaRoot.dataset.city = clean;
        }
    }

    // ------------------------------------------------------------------
    // Search Drawer & Live Autocomplete
    // ------------------------------------------------------------------
    function setSearchOpen(open) {
        const drawer = document.getElementById('mhSearchDrawer');
        const toggle = document.getElementById('mhSearchToggle');
        if (!drawer || !toggle) return;

        drawer.classList.toggle('is-open', open);
        drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');

        if (open) {
            const input = drawer.querySelector('#globalSearchInput');
            if (input) setTimeout(() => input.focus(), 60);
        } else {
            const results = drawer.querySelector('#globalSearchResults');
            if (results) results.classList.remove('show');
        }
    }

    function renderSearchResults(container, items) {
        if (!container) return;
        container.innerHTML = '';
        if (!items || !items.length) {
            const empty = document.createElement('div');
            empty.className = 'small text-muted px-2 py-2';
            empty.textContent = 'No matching results found.';
            container.appendChild(empty);
            container.classList.add('show');
            return;
        }

        items.forEach((item) => {
            const link = document.createElement('a');
            link.className = 'dropdown-item';
            link.href = item.url || '#';

            const left = document.createElement('span');
            left.className = 'd-inline-flex align-items-center gap-2 text-truncate';

            const badge = document.createElement('span');
            const isService = String(item.type || '').toLowerCase() === 'service';
            badge.className = 'mh-search-badge' + (isService ? ' mh-search-badge--service' : '');
            badge.textContent = item.type || 'Item';

            const label = document.createElement('span');
            label.className = 'fw-semibold text-truncate';
            label.textContent = item.label || '';

            left.appendChild(badge);
            left.appendChild(label);
            link.appendChild(left);

            if (item.meta) {
                const meta = document.createElement('span');
                meta.className = 'small text-muted flex-shrink-0 ms-2';
                meta.textContent = item.meta;
                link.appendChild(meta);
            }
            container.appendChild(link);
        });
        container.classList.add('show');
    }

    // ------------------------------------------------------------------
    // Dynamic Location Selection Modal (Google Maps / Places + Fallbacks)
    // ------------------------------------------------------------------
    function getModal() {
        const el = document.getElementById('mhLocationModal');
        if (!el) return null;
        if (!modalInstance && window.bootstrap && window.bootstrap.Modal) {
            modalInstance = window.bootstrap.Modal.getOrCreateInstance(el);
        }
        return modalInstance;
    }

    function openLocationModal() {
        setSearchOpen(false);
        setLocationStatus('');
        const modal = getModal();
        if (modal) {
            modal.show();
            ensureGoogleAutocomplete();
            const input = document.getElementById('mhLocationSearchInput');
            if (input) setTimeout(() => input.focus(), 200);
        }
    }

    function closeLocationModal() {
        const modal = getModal();
        if (modal) modal.hide();
        hidePlacesSuggestions();
    }

    function setLocationStatus(msg, tone = '') {
        document.querySelectorAll('[data-mh-location-status]').forEach((el) => {
            el.textContent = msg || '';
            el.classList.remove('is-error', 'is-ok');
            if (tone === 'error') el.classList.add('is-error');
            if (tone === 'ok') el.classList.add('is-ok');
        });
    }

    function hidePlacesSuggestions() {
        const box = document.getElementById('mhPlacesSuggestions');
        if (box) {
            box.hidden = true;
            box.innerHTML = '';
        }
    }

    function loadGooglePlaces(apiKey) {
        if (!apiKey) return Promise.resolve(false);
        if (window.google && window.google.maps && window.google.maps.places) {
            return Promise.resolve(true);
        }
        if (googlePlacesPromise) return googlePlacesPromise;

        googlePlacesPromise = new Promise((resolve) => {
            const existing = document.querySelector('script[src*="maps.googleapis.com/maps/api/js"]');
            if (existing) {
                existing.addEventListener('load', () => resolve(Boolean(window.google && window.google.maps && window.google.maps.places)));
                existing.addEventListener('error', () => resolve(false));
                return;
            }
            const script = document.createElement('script');
            script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&libraries=places`;
            script.async = true;
            script.defer = true;
            script.onload = () => resolve(Boolean(window.google && window.google.maps && window.google.maps.places));
            script.onerror = () => resolve(false);
            document.head.appendChild(script);
        });
        return googlePlacesPromise;
    }

    function extractAddressMeta(components) {
        let city = '';
        let locality = '';
        let postal_code = '';
        (components || []).forEach((c) => {
            const types = c.types || [];
            if (types.includes('locality')) city = c.long_name;
            else if (!city && types.includes('administrative_area_level_2')) city = c.long_name;
            if (!locality && (types.includes('sublocality_level_1') || types.includes('sublocality'))) {
                locality = c.long_name;
            }
            if (!postal_code && types.includes('postal_code')) {
                postal_code = c.long_name;
            }
        });
        return { city: city || locality || '', locality, postal_code };
    }

    async function ensureGoogleAutocomplete() {
        const header = getHeader();
        const input = document.getElementById('mhLocationSearchInput');
        if (!header || !input) return;
        const apiKey = (header.dataset.googleMapsKey || '').trim();
        if (!apiKey || googleAutocompleteBoundFor === input) return;

        const loaded = await loadGooglePlaces(apiKey);
        if (!loaded || !window.google || !window.google.maps || !window.google.maps.places) return;
        googleAutocompleteBoundFor = input;

        const ac = new window.google.maps.places.Autocomplete(input, {
            types: ['geocode'],
            componentRestrictions: { country: 'in' },
            fields: ['address_components', 'name', 'formatted_address'],
        });
        ac.addListener('place_changed', () => {
            const place = ac.getPlace();
            if (!place) return;
            const meta = extractAddressMeta(place.address_components);
            const chosen = meta.city || place.name || '';
            if (chosen) {
                input.value = chosen;
                persistLocation(chosen, meta);
                setLocationStatus(`Location saved: ${chosen}`, 'ok');
                setTimeout(closeLocationModal, 360);
            }
        });
    }

    async function reverseGeocode(lat, lng) {
        const header = getHeader();
        const apiKey = header ? (header.dataset.googleMapsKey || '').trim() : '';
        const geocodeUrl = header ? (header.dataset.geocodeUrl || '').trim() : '';

        // 1. Google Maps JS Geocoder (when browser key configured)
        if (apiKey) {
            const loaded = await loadGooglePlaces(apiKey);
            if (loaded && window.google && window.google.maps && window.google.maps.Geocoder) {
                const geocoder = new window.google.maps.Geocoder();
                const meta = await new Promise((resolve) => {
                    geocoder.geocode({ location: { lat, lng } }, (results, status) => {
                        if (status === 'OK' && results && results[0]) {
                            resolve(extractAddressMeta(results[0].address_components));
                        } else {
                            resolve(null);
                        }
                    });
                });
                if (meta && meta.city) return meta;
            }
        }

        // 2. Existing Laravel Google Maps server proxy (/api/maps/geocode)
        if (geocodeUrl) {
            try {
                const res = await fetch(`${geocodeUrl}?lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`, {
                    headers: { Accept: 'application/json' },
                });
                if (res.ok) {
                    const data = await res.json();
                    const addr = data && (data.address || data.data || data);
                    const city = (addr && (addr.city || addr.locality)) || '';
                    if (city) {
                        return {
                            city,
                            locality: (addr && addr.locality) || '',
                            postal_code: (addr && addr.postal_code) || '',
                        };
                    }
                }
            } catch (_) {}
        }

        // 3. Open fallback when Google Maps key is unavailable
        try {
            const res = await fetch(
                `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}`,
                { headers: { Accept: 'application/json' } }
            );
            if (!res.ok) return null;
            const data = await res.json();
            const addr = data && data.address ? data.address : {};
            const city = addr.city || addr.town || addr.village || addr.state_district || addr.county || '';
            if (!city) return null;
            return {
                city,
                locality: addr.suburb || addr.neighbourhood || '',
                postal_code: addr.postcode || '',
            };
        } catch (_) {
            return null;
        }
    }

    function detectCurrentLocation() {
        if (!navigator.geolocation) {
            setLocationStatus('Geolocation is unavailable in this browser. Search or pick a city below.', 'error');
            return;
        }
        setLocationStatus('Detecting your current location...');
        navigator.geolocation.getCurrentPosition(
            async (pos) => {
                const meta = await reverseGeocode(pos.coords.latitude, pos.coords.longitude);
                if (meta && meta.city) {
                    const input = document.getElementById('mhLocationSearchInput');
                    if (input) input.value = meta.city;
                    persistLocation(meta.city, meta);
                    setLocationStatus(`Location detected: ${meta.city}${meta.postal_code ? ' (' + meta.postal_code + ')' : ''}`, 'ok');
                    setTimeout(closeLocationModal, 520);
                } else {
                    setLocationStatus('Could not resolve your city name. Please search or select manually.', 'error');
                }
            },
            (err) => {
                const msg = err && err.code === 1
                    ? 'Location permission denied. Please search or select your city manually.'
                    : 'Unable to detect location right now. Please select manually.';
                setLocationStatus(msg, 'error');
            },
            { enableHighAccuracy: false, timeout: 9000, maximumAge: 300000 }
        );
    }

    async function fetchServerPlacesSuggestions(query) {
        const header = getHeader();
        const placesUrl = header ? (header.dataset.placesUrl || '').trim() : '';
        const box = document.getElementById('mhPlacesSuggestions');
        if (!placesUrl || !box || (header && (header.dataset.googleMapsKey || '').trim() && googleAutocompleteBoundFor)) {
            return;
        }

        try {
            const res = await fetch(`${placesUrl}?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) return;
            const data = await res.json();
            const preds = (data && (data.predictions || data.results)) || [];
            if (!preds.length) {
                hidePlacesSuggestions();
                return;
            }
            box.innerHTML = '';
            preds.slice(0, 6).forEach((p) => {
                const text = p.description || p.label || p.name || '';
                if (!text) return;
                const cityPart = (p.structured_formatting && p.structured_formatting.main_text) || text.split(',')[0].trim();
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'mh-places-item';
                btn.setAttribute('data-mh-place-pick', cityPart);
                btn.innerHTML = `<i class="fa-solid fa-location-dot" aria-hidden="true"></i><span></span>`;
                btn.querySelector('span').textContent = text;
                box.appendChild(btn);
            });
            box.hidden = false;
        } catch (_) {
            hidePlacesSuggestions();
        }
    }

    // ------------------------------------------------------------------
    // Event Delegation
    // ------------------------------------------------------------------
    document.addEventListener('click', (e) => {
        const searchToggle = e.target.closest('[data-mh-search-toggle]');
        if (searchToggle) {
            const drawer = document.getElementById('mhSearchDrawer');
            setSearchOpen(!(drawer && drawer.classList.contains('is-open')));
            return;
        }

        if (e.target.closest('[data-mh-search-close]')) {
            setSearchOpen(false);
            return;
        }

        if (e.target.closest('[data-mh-location-toggle]')) {
            openLocationModal();
            return;
        }

        if (e.target.closest('[data-mh-location-toggle-mobile]')) {
            const collapse = document.getElementById('mhMobileMenu');
            if (collapse && window.bootstrap && window.bootstrap.Collapse) {
                window.bootstrap.Collapse.getOrCreateInstance(collapse).hide();
            }
            openLocationModal();
            return;
        }

        if (e.target.closest('[data-mh-location-dismiss]')) {
            try { window.sessionStorage.setItem(DISMISS_SESSION_KEY, '1'); } catch (_) {}
            return;
        }

        if (e.target.closest('[data-mh-detect-location]')) {
            detectCurrentLocation();
            return;
        }

        const placePick = e.target.closest('[data-mh-place-pick]');
        if (placePick) {
            const city = placePick.getAttribute('data-mh-place-pick') || '';
            if (city) {
                const input = document.getElementById('mhLocationSearchInput');
                if (input) input.value = city;
                persistLocation(city);
                hidePlacesSuggestions();
                setLocationStatus(`Location saved: ${city}`, 'ok');
                setTimeout(closeLocationModal, 360);
            }
            return;
        }

        const cityChip = e.target.closest('[data-mh-city-option]');
        if (cityChip) {
            const city = cityChip.getAttribute('data-mh-city-option');
            if (city) {
                persistLocation(city);
                const input = document.getElementById('mhLocationSearchInput');
                if (input) input.value = city;
                hidePlacesSuggestions();
                setLocationStatus(`Saved location: ${city}`, 'ok');
                setTimeout(closeLocationModal, 320);
            }
            return;
        }

        if (!e.target.closest('#mhSearchDrawer, [data-mh-search-toggle]')) {
            const drawer = document.getElementById('mhSearchDrawer');
            if (drawer && drawer.classList.contains('is-open')) {
                setSearchOpen(false);
            }
        }
        if (!e.target.closest('#mhPlacesSuggestions, #mhLocationSearchInput')) {
            hidePlacesSuggestions();
        }
    });

    document.addEventListener('input', (e) => {
        if (e.target.id === 'globalSearchInput') {
            const input = e.target;
            const resultsBox = document.getElementById('globalSearchResults');
            if (!resultsBox) return;

            clearTimeout(searchTimer);
            const q = input.value.trim();
            if (q.length < 2) {
                resultsBox.classList.remove('show');
                resultsBox.innerHTML = '';
                return;
            }
            const url = input.dataset.autocompleteUrl;
            if (!url) return;

            searchTimer = setTimeout(async () => {
                try {
                    const res = await fetch(`${url}?q=${encodeURIComponent(q)}`, {
                        headers: { Accept: 'application/json' },
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    renderSearchResults(resultsBox, (data && data.results) || []);
                } catch (_) {}
            }, 220);
            return;
        }

        if (e.target.matches('[data-mh-location-input]')) {
            const q = e.target.value.trim();
            const qLower = q.toLowerCase();
            document.querySelectorAll('[data-mh-city-option]').forEach((chip) => {
                const name = (chip.getAttribute('data-mh-city-option') || '').toLowerCase();
                chip.style.display = (!qLower || name.includes(qLower)) ? '' : 'none';
            });
            clearTimeout(placesTimer);
            if (q.length >= 2) {
                placesTimer = setTimeout(() => fetchServerPlacesSuggestions(q), 260);
            } else {
                hidePlacesSuggestions();
            }
        }
    });

    document.addEventListener('submit', (e) => {
        if (e.target.matches('[data-mh-location-form]')) {
            e.preventDefault();
            const input = e.target.querySelector('[data-mh-location-input]');
            const val = input ? input.value.trim() : '';
            if (!val) {
                setLocationStatus('Please enter or select your city, area, or PIN code.', 'error');
                return;
            }
            const pinMatch = val.match(/\b(\d{6})\b/);
            persistLocation(val, { postal_code: pinMatch ? pinMatch[1] : '' });
            hidePlacesSuggestions();
            setLocationStatus(`Saved location: ${val}`, 'ok');
            setTimeout(closeLocationModal, 320);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            setSearchOpen(false);
            hidePlacesSuggestions();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        const header = getHeader();
        const serverCity = header ? (header.dataset.defaultCity || '').trim() : '';
        const localCity = readSavedCity();
        const effectiveCity = serverCity || localCity;

        if (effectiveCity) {
            applyCityToUi(effectiveCity);
            // Sync local cookie if user had localStorage only
            if (!serverCity && localCity && !readCookie(CITY_COOKIE_NAME)) {
                try {
                    document.cookie = `${CITY_COOKIE_NAME}=${encodeURIComponent(localCity)}; path=/; max-age=2592000; SameSite=Lax`;
                } catch (_) {}
            }
            return;
        }

        // No saved location exists anywhere -> prompt user softly on first visit
        let dismissed = false;
        try { dismissed = window.sessionStorage.getItem(DISMISS_SESSION_KEY) === '1'; } catch (_) {}
        if (!dismissed && document.getElementById('mhLocationModal')) {
            setTimeout(openLocationModal, 450);
        }
    });
})(window, document);
