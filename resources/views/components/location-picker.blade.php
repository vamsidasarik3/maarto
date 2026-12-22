@props([
    'apiKey' => config('services.google_maps.api_key'),
    'mapId' => config('services.google_maps.map_id'),
    'readonly' => false,
    'showAddressFields' => true,
    'addressFieldName' => 'address_line_1',
    'addressLabel' => 'Address Line 1',
    'required' => true,
    'initialAddress' => '',
    'initialLine2' => '',
    'initialLandmark' => '',
    'initialLocality' => '',
    'initialCity' => '',
    'initialState' => '',
    'initialPostal' => '',
    'initialCountry' => 'India',
    'initialLat' => '',
    'initialLng' => '',
    'initialPlaceId' => '',
])

<div class="maarto-location-picker" data-maarto-location-picker data-map-id="{{ $mapId }}" data-readonly="{{ $readonly ? '1' : '0' }}">
    <input type="hidden" name="latitude" value="{{ $initialLat }}" data-lp-lat>
    <input type="hidden" name="longitude" value="{{ $initialLng }}" data-lp-lng>
    <input type="hidden" name="{{ $addressFieldName === 'address' ? 'google_place_id' : 'place_id' }}" value="{{ $initialPlaceId }}" data-lp-place-id>

    @if(! $readonly)
        <div class="mb-2">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <label class="form-label small fw-semibold mb-0">
                    <i class="fa-solid fa-magnifying-glass-location me-1" style="color: var(--maarto-brand);"></i>Search Location
                </label>
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" style="color: var(--maarto-brand);" data-lp-detect>
                    <i class="fa-solid fa-location-crosshairs me-1"></i>Use Current Location
                </button>
            </div>
            <input type="text" class="form-control form-control-sm" data-lp-search
                   placeholder="{{ $apiKey ? 'Search area, street, or landmark via Google Places...' : 'Enter address details manually below (Google Maps key not configured)' }}">
            <div class="form-text small" data-lp-status></div>
        </div>
    @endif

    <div class="rounded-4 border overflow-hidden mb-2 {{ $apiKey ? '' : 'd-none' }}" style="height: 210px; background-color: var(--maarto-pale);" data-lp-map></div>

    @if(! $readonly && $apiKey)
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
            <span class="small text-muted">Click map or drag pin to refine location</span>
            <button type="button" class="btn btn-brand-teal btn-sm rounded-pill px-3" data-lp-confirm>
                <i class="fa-solid fa-check me-1"></i>Confirm Location
            </button>
        </div>
    @endif

    <div class="alert alert-success small py-2 px-3 rounded-3 d-none mb-2" data-lp-preview>
        <i class="fa-solid fa-location-dot me-1"></i><span data-lp-preview-text></span>
    </div>

    @if($showAddressFields)
        <div class="row g-2">
            <div class="col-12">
                <label class="form-label small fw-semibold">{{ $addressLabel }} @if($required)<span class="text-danger">*</span>@endif</label>
                <input type="text" name="{{ $addressFieldName }}" value="{{ $initialAddress }}" class="form-control form-control-sm" data-lp-line1 {{ $required ? 'required' : '' }}>
            </div>
            @if($addressFieldName !== 'address')
                <div class="col-12">
                    <label class="form-label small fw-semibold">Flat / House / Building (Line 2)</label>
                    <input type="text" name="address_line_2" value="{{ $initialLine2 }}" class="form-control form-control-sm">
                </div>
            @endif
            <div class="col-6">
                <label class="form-label small fw-semibold">Landmark</label>
                <input type="text" name="landmark" value="{{ $initialLandmark }}" class="form-control form-control-sm" placeholder="Near park, temple, mall...">
            </div>
            <div class="col-6">
                <label class="form-label small fw-semibold">Locality / Area</label>
                <input type="text" name="locality" value="{{ $initialLocality }}" class="form-control form-control-sm" data-lp-locality>
            </div>
            <div class="col-6">
                <label class="form-label small fw-semibold">City @if($required)<span class="text-danger">*</span>@endif</label>
                <input type="text" name="city" value="{{ $initialCity }}" class="form-control form-control-sm" data-lp-city {{ $required ? 'required' : '' }}>
            </div>
            <div class="col-6">
                <label class="form-label small fw-semibold">PIN Code</label>
                <input type="text" name="postal_code" value="{{ $initialPostal }}" class="form-control form-control-sm" data-lp-postal>
            </div>
            @if($addressFieldName !== 'address')
                <div class="col-6">
                    <label class="form-label small fw-semibold">State</label>
                    <input type="text" name="state" value="{{ $initialState }}" class="form-control form-control-sm" data-lp-state>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Country</label>
                    <input type="text" name="country" value="{{ $initialCountry ?: 'India' }}" class="form-control form-control-sm" data-lp-country>
                </div>
            @endif
        </div>
    @endif
</div>

@once
    @push('scripts')
        <script src="{{ asset('assets/js/maarto-location-picker.js') }}?v={{ filemtime(public_path('assets/js/maarto-location-picker.js')) }}"></script>
        @if($apiKey)
            <script async defer src="https://maps.googleapis.com/maps/api/js?key={{ urlencode($apiKey) }}&libraries=places&callback=initMaartoLocationPickers"></script>
        @endif
    @endpush
@endonce
