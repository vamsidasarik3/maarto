/**
 * Maarto Header Interactions — Event-Delegated & Soft-Nav Safe
 *
 * Handles:
 *  - Expandable Search Drawer (smooth toggle, autofocus, Escape/outside close,
 *    live autocomplete powered by existing route('search.autocomplete')).
 *  - Location Selector Popover (detect current location via Geolocation +
 *    Google Geocoder / Nominatim fallback, lazy Google Places Autocomplete when
 *    API key exists, city filtering, persistent save via localStorage + cookie,
 *    live sync into header label and #maartoVoiceRoot[data-city]).
 */
(function (window, document) {
    'use strict';

    if (window.__maartoHeaderInit) {
        return;
    }
    window.__maartoHeaderInit = true;

    const CITY_STORAGE_KEY = 'maarto_preferred_city';
    const CITY_COOKIE_NAME = 'maarto_city';
    let searchTimer = null;
    let googlePlacesPromise = null;
    let googleAutocompleteBoundFor = null;

    function getHeader() {
        return document.querySelector('[data-maarto-header]');
    }

    function readSavedCity() {
        try {
            return window.localStorage.getItem(CITY_STORAGE_KEY) || '';
        } catch (_) {
            return '';
        }
    }

    function persistCity(city) {
        const clean = String(city || '').trim().slice(0, 60);
        if (!clean) return '';
        try {
            window.localStorage.setItem(CITY_STORAGE_KEY, clean);
        } catch (_) {}
        try {
            document.cookie = `${CITY_COOKIE_NAME}=${encodeURIComponent(clean)}; path=/; max-age=2592000; SameSite=Lax`;
        } catch (_) {}
        applyCityToUi(clean);
        document.dispatchEvent(new CustomEvent('maarto:city-changed', { detail: { city: clean } }));
        return clean;
    }

    function applyCityToUi(city) {
        if (!city) return;
        document.querySelectorAll('[data-mh-city-label]').forEach((el) => {
            const limit = el.classList.contains('d-xl-none') ? 9 : 14;
            el.textContent = city.length > limit ? city.slice(0, limit - 1) + '…' : city;
        });
        document.querySelectorAll('[data-mh-city-preview]').forEach((el) => {
            el.textContent = city;
        });
        document.querySelectorAll('[data-mh-city-option]').forEach((btn) => {
            const match = (btn.getAttribute('data-mh-city-option') || '').toLowerCase() === city.toLowerCase();
            btn.classList.toggle('is-selected', match);
        });
        const vaRoot = document.getElementById('maartoVoiceRoot');
        if (vaRoot) {
            vaRoot.dataset.city = city;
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
            setLocationOpen(false);
            const input = drawer.querySelector('#globalSearchInput');
            if (input) {
                setTimeout(() => input.focus(), 60);
            }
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
    // Location Selector & Lazy Google Maps Places Integration
    // ------------------------------------------------------------------
    function setLocationStatus(msg, tone = '') {
        const el = document.querySelector('[data-mh-location-status]');
        if (!el) return;
        el.textContent = msg || '';
        el.classList.remove('is-error', 'is-ok');
        if (tone === 'error') el.classList.add('is-error');
        if (tone === 'ok') el.classList.add('is-ok');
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

    function extractCityFromComponents(components) {
        let city = '';
        let sublocality = '';
        (components || []).forEach((c) => {
            const types = c.types || [];
            if (types.includes('locality')) city = c.long_name;
            else if (!city && types.includes('administrative_area_level_2')) city = c.long_name;
            if (!sublocality && (types.includes('sublocality_level_1') || types.includes('sublocality'))) {
                sublocality = c.long_name;
            }
        });
        return city || sublocality || '';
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
            types: ['(cities)'],
            componentRestrictions: { country: 'in' },
            fields: ['address_components', 'name', 'formatted_address'],
        });
        ac.addListener('place_changed', () => {
            const place = ac.getPlace();
            if (!place) return;
            const city = extractCityFromComponents(place.address_components) || place.name || '';
            if (city) {
                input.value = city;
                persistCity(city);
                setLocationStatus(`Location updated to ${city}.`, 'ok');
            }
        });
    }

    function setLocationOpen(open) {
        const pop = document.getElementById('mhLocationPopover');
        const toggle = document.getElementById('mhLocationToggle');
        if (!pop || !toggle) return;

        pop.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');

        if (open) {
            setSearchOpen(false);
            setLocationStatus('');
            ensureGoogleAutocomplete();
            const input = pop.querySelector('[data-mh-location-input]');
            if (input) setTimeout(() => input.focus(), 60);
        }
    }

    async function reverseGeocodeCity(lat, lng) {
        const header = getHeader();
        const apiKey = header ? (header.dataset.googleMapsKey || '').trim() : '';

        if (apiKey) {
            const loaded = await loadGooglePlaces(apiKey);
            if (loaded && window.google && window.google.maps && window.google.maps.Geocoder) {
                const geocoder = new window.google.maps.Geocoder();
                const city = await new Promise((resolve) => {
                    geocoder.geocode({ location: { lat, lng } }, (results, status) => {
                        if (status === 'OK' && results && results[0]) {
                            resolve(extractCityFromComponents(results[0].address_components));
                        } else {
                            resolve('');
                        }
                    });
                });
                if (city) return city;
            }
        }

        // Open fallback when Google Maps key is absent or unavailable
        try {
            const res = await fetch(
                `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}`,
                { headers: { Accept: 'application/json' } }
            );
            if (!res.ok) return '';
            const data = await res.json();
            const addr = data && data.address ? data.address : {};
            return addr.city || addr.town || addr.village || addr.state_district || addr.county || '';
        } catch (_) {
            return '';
        }
    }

    function detectCurrentLocation() {
        if (!navigator.geolocation) {
            setLocationStatus('Geolocation is unavailable in this browser. Pick a city below.', 'error');
            return;
        }
        setLocationStatus('Detecting your current location...');
        navigator.geolocation.getCurrentPosition(
            async (pos) => {
                const city = await reverseGeocodeCity(pos.coords.latitude, pos.coords.longitude);
                if (city) {
                    const input = document.getElementById('mhLocationSearchInput');
                    if (input) input.value = city;
                    persistCity(city);
                    setLocationStatus(`Location detected: ${city}`, 'ok');
                } else {
                    setLocationStatus('Could not resolve city name. Please choose a city below.', 'error');
                }
            },
            (err) => {
                const msg = err && err.code === 1
                    ? 'Location permission denied. Please choose your city below.'
                    : 'Unable to detect location right now. Please select manually.';
                setLocationStatus(msg, 'error');
            },
            { enableHighAccuracy: false, timeout: 9000, maximumAge: 300000 }
        );
    }

    // ------------------------------------------------------------------
    // Event Delegation (works cleanly across full loads & voice soft-nav)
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

        const locToggle = e.target.closest('[data-mh-location-toggle]');
        if (locToggle) {
            const pop = document.getElementById('mhLocationPopover');
            setLocationOpen(Boolean(pop && pop.hidden));
            return;
        }

        if (e.target.closest('[data-mh-location-toggle-mobile]')) {
            const collapse = document.getElementById('mhMobileMenu');
            if (collapse && window.bootstrap && window.bootstrap.Collapse) {
                window.bootstrap.Collapse.getOrCreateInstance(collapse).hide();
            }
            setLocationOpen(true);
            return;
        }

        if (e.target.closest('[data-mh-location-close]')) {
            setLocationOpen(false);
            return;
        }

        if (e.target.closest('[data-mh-detect-location]')) {
            detectCurrentLocation();
            return;
        }

        const cityChip = e.target.closest('[data-mh-city-option]');
        if (cityChip) {
            const city = cityChip.getAttribute('data-mh-city-option');
            if (city) {
                persistCity(city);
                const input = document.getElementById('mhLocationSearchInput');
                if (input) input.value = city;
                setLocationStatus(`Saved location: ${city}`, 'ok');
                setTimeout(() => setLocationOpen(false), 320);
            }
            return;
        }

        // Close open search/location drawers when clicking outside
        if (!e.target.closest('#mhSearchDrawer, [data-mh-search-toggle]')) {
            const drawer = document.getElementById('mhSearchDrawer');
            if (drawer && drawer.classList.contains('is-open')) {
                setSearchOpen(false);
            }
        }
        if (!e.target.closest('#mhLocationPopover, [data-mh-location-toggle], [data-mh-location-toggle-mobile], .pac-container')) {
            const pop = document.getElementById('mhLocationPopover');
            if (pop && !pop.hidden) {
                setLocationOpen(false);
            }
        }
    });

    document.addEventListener('input', (e) => {
        // Expandable header search autocomplete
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

        // Filter popular city chips while typing in location selector
        if (e.target.matches('[data-mh-location-input]')) {
            const q = e.target.value.trim().toLowerCase();
            document.querySelectorAll('[data-mh-city-option]').forEach((chip) => {
                const name = (chip.getAttribute('data-mh-city-option') || '').toLowerCase();
                chip.style.display = (!q || name.includes(q)) ? '' : 'none';
            });
        }
    });

    document.addEventListener('submit', (e) => {
        if (e.target.matches('[data-mh-location-form]')) {
            e.preventDefault();
            const input = e.target.querySelector('[data-mh-location-input]');
            const val = input ? input.value.trim() : '';
            if (!val) {
                setLocationStatus('Please enter or select a city first.', 'error');
                return;
            }
            persistCity(val);
            setLocationStatus(`Saved location: ${val}`, 'ok');
            setTimeout(() => setLocationOpen(false), 320);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            setSearchOpen(false);
            setLocationOpen(false);
        }
    });

    // Apply saved city preference on initial load
    document.addEventListener('DOMContentLoaded', () => {
        const saved = readSavedCity();
        if (saved) {
            applyCityToUi(saved);
        }
    });
})(window, document);
