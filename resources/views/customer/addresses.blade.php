@extends('layouts.customer')

@section('title', 'My Addresses')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="h4 fw-bold mb-1">My Saved Addresses</h1>
                <p class="small text-muted mb-0">Detect your current location, search Google Places, pick a pin on the map, and manage saved addresses.</p>
            </div>
        </div>
    </div>

    <div class="row g-4">
        {{-- Add Address Form --}}
        <div class="col-12 col-xl-5">
            <div class="maarto-portal-card fade-up">
                <h2 class="h6 fw-bold mb-3">Add New Address</h2>

                <form action="{{ route('addresses.store') }}" method="POST">
                    @csrf

                    <div class="mb-2">
                        <span class="form-label small fw-semibold d-block">Address Type <span class="text-danger">*</span></span>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            @foreach(['Home', 'Work', 'Other'] as $preset)
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill addr-type-pill" data-label="{{ $preset }}">{{ $preset }}</button>
                            @endforeach
                        </div>
                        <input type="text" name="label" id="label" value="{{ old('label', 'Home') }}" class="form-control form-control-sm @error('label') is-invalid @enderror" required>
                        @error('label')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label for="recipient_name" class="form-label small fw-semibold">Contact Name <span class="text-danger">*</span></label>
                            <input type="text" name="recipient_name" id="recipient_name" value="{{ old('recipient_name', $customer->name) }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label for="phone" class="form-label small fw-semibold">Mobile Number <span class="text-danger">*</span></label>
                            <input type="text" name="phone" id="phone" value="{{ old('phone', $customer->phone) }}" class="form-control form-control-sm" required>
                        </div>
                    </div>

                    <x-location-picker
                        :apiKey="$googleMapsKey"
                        :showAddressFields="true"
                        :initialAddress="old('address_line_1', '')"
                        :initialLine2="old('address_line_2', '')"
                        :initialLandmark="old('landmark', '')"
                        :initialLocality="old('locality', '')"
                        :initialCity="old('city', $customer->default_city ?? '')"
                        :initialState="old('state', '')"
                        :initialPostal="old('postal_code', '')"
                        :initialCountry="old('country', 'India')"
                        :initialLat="old('latitude', '')"
                        :initialLng="old('longitude', '')"
                        :initialPlaceId="old('place_id', '')"
                    />

                    <div class="form-check my-3">
                        <input class="form-check-input" type="checkbox" name="is_default" id="is_default" value="1">
                        <label class="form-check-label small" for="is_default">Set as default service &amp; delivery address</label>
                    </div>

                    <button type="submit" class="btn btn-main-yellow btn-pill-sm w-100">
                        <i class="fa-solid fa-floppy-disk me-1"></i>Save Address
                    </button>
                </form>
            </div>
        </div>

        {{-- Saved Addresses List --}}
        <div class="col-12 col-xl-7">
            <div class="row g-3 stagger-children">
                @forelse($addresses as $addr)
                    <div class="col-12">
                        <div class="maarto-portal-card maarto-portal-card--hover">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <span class="maarto-status-pill maarto-status-pill--teal me-1">{{ $addr->label }}</span>
                                    @if($addr->is_default)
                                        <span class="maarto-status-pill maarto-status-pill--yellow">Default</span>
                                    @endif
                                    <h3 class="h6 fw-bold mt-2 mb-0">{{ $addr->recipient_name }} &middot; {{ $addr->phone }}</h3>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    @if(! $addr->is_default)
                                        <form action="{{ route('addresses.default', $addr) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-outline-secondary btn-sm rounded-pill">Set Default</button>
                                        </form>
                                    @endif
                                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill edit-address-btn"
                                            data-bs-toggle="modal" data-bs-target="#editAddressModal"
                                            data-action="{{ route('addresses.update', $addr) }}"
                                            data-label="{{ $addr->label }}"
                                            data-recipient="{{ $addr->recipient_name }}"
                                            data-phone="{{ $addr->phone }}"
                                            data-line1="{{ $addr->address_line_1 }}"
                                            data-line2="{{ $addr->address_line_2 }}"
                                            data-landmark="{{ $addr->landmark }}"
                                            data-locality="{{ $addr->locality }}"
                                            data-city="{{ $addr->city }}"
                                            data-state="{{ $addr->state }}"
                                            data-postal="{{ $addr->postal_code }}"
                                            data-country="{{ $addr->country }}"
                                            data-default="{{ $addr->is_default ? '1' : '0' }}">
                                        <i class="fa-regular fa-pen-to-square"></i> Edit
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill delete-address-btn"
                                            data-bs-toggle="modal" data-bs-target="#deleteAddressModal"
                                            data-action="{{ route('addresses.destroy', $addr) }}"
                                            data-label="{{ $addr->label }} — {{ $addr->city }}">
                                        <i class="fa-regular fa-trash-can"></i>
                                    </button>
                                </div>
                            </div>
                            <p class="small text-muted mb-1">{{ $addr->formatted_address }}</p>
                            @if($addr->latitude && $addr->longitude)
                                <div class="small text-muted opacity-75">
                                    <i class="fa-solid fa-map-pin me-1"></i>{{ $addr->latitude }}, {{ $addr->longitude }}
                                </div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="col-12">
                        <div class="maarto-portal-card text-center py-5 text-muted">
                            <i class="fa-solid fa-location-dot fs-2 mb-2 d-block opacity-50"></i>
                            No saved addresses yet. Add your home or office address on the left.
                        </div>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Edit Address Modal --}}
    <div class="modal fade" id="editAddressModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow">
                <form id="editAddressForm" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="modal-header border-0 pb-0">
                        <h2 class="h6 fw-bold mb-0">Edit Address</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Type</label>
                                <input type="text" name="label" id="edit_label" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Contact Name</label>
                                <input type="text" name="recipient_name" id="edit_recipient" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Mobile Number</label>
                                <input type="text" name="phone" id="edit_phone" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Address Line 1</label>
                                <input type="text" name="address_line_1" id="edit_line1" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Line 2</label>
                                <input type="text" name="address_line_2" id="edit_line2" class="form-control form-control-sm">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Landmark</label>
                                <input type="text" name="landmark" id="edit_landmark" class="form-control form-control-sm">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Locality</label>
                                <input type="text" name="locality" id="edit_locality" class="form-control form-control-sm">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">City</label>
                                <input type="text" name="city" id="edit_city" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">State</label>
                                <input type="text" name="state" id="edit_state" class="form-control form-control-sm">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">PIN Code</label>
                                <input type="text" name="postal_code" id="edit_postal" class="form-control form-control-sm">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Country</label>
                                <input type="text" name="country" id="edit_country" class="form-control form-control-sm">
                            </div>
                            <div class="col-12 mt-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_default" id="edit_default" value="1">
                                    <label class="form-check-label small" for="edit_default">Set as default address</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light border btn-pill-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-main-yellow btn-pill-sm">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Delete Confirmation Modal --}}
    <div class="modal fade" id="deleteAddressModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content rounded-4 border-0 shadow">
                <form id="deleteAddressForm" method="POST">
                    @csrf
                    @method('DELETE')
                    <div class="modal-body text-center p-4">
                        <div class="text-danger fs-2 mb-2"><i class="fa-regular fa-trash-can"></i></div>
                        <h2 class="h6 fw-bold mb-1">Delete Address?</h2>
                        <p class="small text-muted mb-3" id="deleteAddressSummary">Are you sure you want to remove this saved address?</p>
                        <div class="d-flex justify-content-center gap-2">
                            <button type="button" class="btn btn-light border btn-sm rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger btn-sm rounded-pill px-3">Delete</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
$(function () {
    $('.addr-type-pill').on('click', function () {
        $('#label').val($(this).data('label'));
    });

    $('.edit-address-btn').on('click', function () {
        const $btn = $(this);
        $('#editAddressForm').attr('action', $btn.data('action'));
        $('#edit_label').val($btn.data('label'));
        $('#edit_recipient').val($btn.data('recipient'));
        $('#edit_phone').val($btn.data('phone'));
        $('#edit_line1').val($btn.data('line1'));
        $('#edit_line2').val($btn.data('line2'));
        $('#edit_landmark').val($btn.data('landmark'));
        $('#edit_locality').val($btn.data('locality'));
        $('#edit_city').val($btn.data('city'));
        $('#edit_state').val($btn.data('state'));
        $('#edit_postal').val($btn.data('postal'));
        $('#edit_country').val($btn.data('country'));
        $('#edit_default').prop('checked', String($btn.data('default')) === '1');
    });

    $('.delete-address-btn').on('click', function () {
        $('#deleteAddressForm').attr('action', $(this).data('action'));
        $('#deleteAddressSummary').text('Remove "' + $(this).data('label') + '" from your saved addresses?');
    });
});
</script>
@endpush
