(function (window, $) {
    'use strict';

    window.MaartoLocationPickers = window.MaartoLocationPickers || [];

    function extractAddressComponents(components) {
        const result = {
            streetNumber: '',
            route: '',
            sublocality: '',
            city: '',
            state: '',
            postalCode: '',
            country: ''
        };

        (components || []).forEach(function (comp) {
            const types = comp.types || [];
            if (types.includes('street_number')) result.streetNumber = comp.long_name;
            if (types.includes('route')) result.route = comp.long_name;
            if (types.includes('sublocality_level_1') || types.includes('sublocality') || types.includes('neighborhood')) {
                if (!result.sublocality) result.sublocality = comp.long_name;
            }
            if (types.includes('locality') || types.includes('administrative_area_level_2')) {
                if (!result.city) result.city = comp.long_name;
            }
            if (types.includes('administrative_area_level_1')) result.state = comp.long_name;
            if (types.includes('postal_code')) result.postalCode = comp.long_name;
            if (types.includes('country')) result.country = comp.long_name;
        });

        return result;
    }

    function initPicker($root) {
        if ($root.data('maartoPickerReady')) return;
        $root.data('maartoPickerReady', true);

        const $search = $root.find('[data-lp-search]');
        const $detectBtn = $root.find('[data-lp-detect]');
        const $confirmBtn = $root.find('[data-lp-confirm]');
        const $status = $root.find('[data-lp-status]');
        const $preview = $root.find('[data-lp-preview]');
        const $mapCanvas = $root.find('[data-lp-map]');

        const $lat = $root.find('[data-lp-lat]');
        const $lng = $root.find('[data-lp-lng]');
        const $placeId = $root.find('[data-lp-place-id]');
        const $line1 = $root.find('[data-lp-line1]');
        const $locality = $root.find('[data-lp-locality]');
        const $city = $root.find('[data-lp-city]');
        const $state = $root.find('[data-lp-state]');
        const $postal = $root.find('[data-lp-postal]');
        const $country = $root.find('[data-lp-country]');

        const mapId = ($root.attr('data-map-id') || '').trim();
        const readonlyMap = $root.attr('data-readonly') === '1';

        let map = null;
        let marker = null;
        let geocoder = null;

        function setStatus(msg, isError) {
            $status.text(msg || '')
                .toggleClass('text-danger', Boolean(isError))
                .toggleClass('text-muted', !isError);
        }

        function setPreview(text) {
            if (!$preview.length) return;
            if (text) {
                $preview.removeClass('d-none').find('[data-lp-preview-text]').text(text);
            } else {
                $preview.addClass('d-none');
            }
        }

        function applyGeocodeResult(place) {
            if (!place) return;
            if (place.place_id) $placeId.val(place.place_id);

            const formatted = place.formatted_address || '';
            const comps = extractAddressComponents(place.address_components || []);
            const street = [comps.streetNumber, comps.route].filter(Boolean).join(' ');

            if ($line1.length && (street || formatted)) {
                $line1.val(street || formatted);
            }
            if ($locality.length && comps.sublocality) $locality.val(comps.sublocality);
            if ($city.length && comps.city) $city.val(comps.city);
            if ($state.length && comps.state) $state.val(comps.state);
            if ($postal.length && comps.postalCode) $postal.val(comps.postalCode);
            if ($country.length && comps.country) $country.val(comps.country);

            setPreview(formatted || [$line1.val(), $city.val(), $postal.val()].filter(Boolean).join(', '));
        }

        function reverseGeocode(lat, lng) {
            if (!geocoder) {
                setPreview('Selected coordinates: ' + lat.toFixed(5) + ', ' + lng.toFixed(5));
                return;
            }
            setStatus('Resolving selected coordinates to address...');
            geocoder.geocode({ location: { lat: lat, lng: lng } }, function (results, status) {
                if (status === 'OK' && results && results[0]) {
                    applyGeocodeResult(results[0]);
                    setStatus('Address resolved from map location. Review or confirm below.');
                } else {
                    setStatus('Coordinates captured (' + lat.toFixed(5) + ', ' + lng.toFixed(5) + '). Please fill any missing address fields manually.', false);
                }
            });
        }

        function moveMarker(lat, lng, shouldReverseGeocode) {
            $lat.val(Number(lat).toFixed(7));
            $lng.val(Number(lng).toFixed(7));
            if (map && marker) {
                const pos = { lat: Number(lat), lng: Number(lng) };
                marker.setPosition(pos);
                map.panTo(pos);
            }
            if (shouldReverseGeocode) {
                reverseGeocode(Number(lat), Number(lng));
            }
        }

        function attachGoogleMaps() {
            if (!window.google || !window.google.maps) return;

            geocoder = new window.google.maps.Geocoder();

            const initLat = parseFloat($lat.val()) || 17.385044;
            const initLng = parseFloat($lng.val()) || 78.486671;
            const hasCoords = Boolean($lat.val() && $lng.val());

            if ($mapCanvas.length && $mapCanvas[0]) {
                const mapOptions = {
                    center: { lat: initLat, lng: initLng },
                    zoom: hasCoords ? 16 : 12,
                    mapTypeControl: false,
                    streetViewControl: false
                };
                if (mapId) {
                    mapOptions.mapId = mapId;
                }
                map = new window.google.maps.Map($mapCanvas[0], mapOptions);
                marker = new window.google.maps.Marker({
                    position: { lat: initLat, lng: initLng },
                    map: map,
                    draggable: !readonlyMap
                });

                if (!readonlyMap) {
                    map.addListener('click', function (e) {
                        if (e && e.latLng) {
                            moveMarker(e.latLng.lat(), e.latLng.lng(), true);
                        }
                    });
                    marker.addListener('dragend', function (e) {
                        if (e && e.latLng) {
                            moveMarker(e.latLng.lat(), e.latLng.lng(), true);
                        }
                    });
                }
            }

            if (!readonlyMap && $search.length && window.google.maps.places) {
                const autocomplete = new window.google.maps.places.Autocomplete($search[0], {
                    fields: ['address_components', 'formatted_address', 'geometry', 'place_id', 'name']
                });
                autocomplete.addListener('place_changed', function () {
                    const place = autocomplete.getPlace();
                    if (!place) return;
                    if (place.geometry && place.geometry.location) {
                        moveMarker(place.geometry.location.lat(), place.geometry.location.lng(), false);
                        if (map) map.setZoom(16);
                    }
                    applyGeocodeResult(place);
                    setStatus('Place selected. Adjust the map pin or confirm location below.');
                });
            }
        }

        if (!readonlyMap && $detectBtn.length) {
            $detectBtn.on('click', function () {
                if (!navigator.geolocation) {
                    setStatus('Geolocation is not supported by your browser. Please enter your address manually.', true);
                    return;
                }
                setStatus('Detecting your current location...');
                navigator.geolocation.getCurrentPosition(
                    function (pos) {
                        const lat = pos.coords.latitude;
                        const lng = pos.coords.longitude;
                        moveMarker(lat, lng, true);
                        if (map) map.setZoom(16);
                    },
                    function (err) {
                        let msg = 'Unable to detect your location. Please enter your address manually.';
                        if (err && err.code === 1) {
                            msg = 'Location permission denied. Enable browser location access or enter your address manually.';
                        } else if (err && err.code === 3) {
                            msg = 'Location request timed out. Please try again or enter your address manually.';
                        }
                        setStatus(msg, true);
                    },
                    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                );
            });
        }

        if (!readonlyMap && $confirmBtn.length) {
            $confirmBtn.on('click', function () {
                const summary = [$line1.val(), $locality.val(), $city.val(), $postal.val()].filter(Boolean).join(', ');
                if (!summary && !$lat.val()) {
                    setStatus('Please detect, search, or enter an address before confirming.', true);
                    return;
                }
                setPreview(summary || ('Confirmed coordinates: ' + $lat.val() + ', ' + $lng.val()));
                setStatus('Location confirmed.');
                $root.trigger('maarto:location-confirmed', [{
                    address: summary,
                    latitude: $lat.val(),
                    longitude: $lng.val(),
                    place_id: $placeId.val()
                }]);
            });
        }

        window.MaartoLocationPickers.push({ attachGoogleMaps: attachGoogleMaps, root: $root });
        if (window.google && window.google.maps) {
            attachGoogleMaps();
        }
    }

    window.initMaartoLocationPickers = function () {
        (window.MaartoLocationPickers || []).forEach(function (instance) {
            instance.attachGoogleMaps();
        });
    };

    $(function () {
        $('[data-maarto-location-picker]').each(function () {
            initPicker($(this));
        });
    });

    window.MaartoInitPickerElement = function (el) {
        initPicker($(el));
    };
})(window, jQuery);
