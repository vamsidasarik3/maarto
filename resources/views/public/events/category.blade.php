@extends('layouts.public')

@section('title', $category->name . ' — Maarto Events')

@section('content')
    <section class="py-4 text-white" style="background: linear-gradient(125deg, #242424 0%, #3A2514 100%);">
        <div class="container maarto-container">
            <nav aria-label="breadcrumb" class="mb-2">
                <ol class="breadcrumb small mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('events.landing') }}" class="text-white-50 text-decoration-none">Events</a></li>
                    <li class="breadcrumb-item active text-white" aria-current="page">{{ $category->name }}</li>
                </ol>
            </nav>
            <div class="row align-items-center g-3">
                <div class="col-12 col-lg-8">
                    <h1 class="h2 fw-bold text-white mb-1">{{ $category->name }}</h1>
                    <p class="small opacity-75 mb-0">{{ $category->description }}</p>
                </div>
            </div>
        </div>
    </section>

    <section class="maarto-section maarto-section--pale py-4">
        <div class="container maarto-container">
            @include('admin.partials.flash-messages')

            @if($errors->any())
                <div class="alert alert-danger rounded-4 small">
                    <strong>Please review the enquiry details below:</strong>
                    <ul class="mb-0 mt-1">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('events.request.store') }}" method="POST" id="eventEnquiryForm">
                @csrf
                <input type="hidden" name="event_category_id" value="{{ $category->id }}">

                <div class="row g-4 align-items-start">
                    {{-- Left: Multi-Performer Selection --}}
                    <div class="col-12 col-lg-7">
                        <div class="maarto-portal-card mb-4">
                            <h2 class="h5 fw-bold mb-1">1. Select Performers &amp; Acts</h2>
                            <p class="small text-muted mb-3">Choose one or more performers. Availability and final pricing will be confirmed by the Maarto Events team over phone.</p>

                            <div class="row g-3" id="performerCards">
                                @foreach($performers as $performer)
                                    @php $isChecked = in_array($performer->id, (array) old('performer_ids', [])); @endphp
                                    <div class="col-12 col-sm-6">
                                        <label class="border rounded-4 p-3 h-100 d-flex flex-column justify-content-between bg-white performer-select-card" style="cursor: pointer;">
                                            <div>
                                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                    <img src="{{ $performer->image_url }}" alt="{{ $performer->name }}" class="rounded-3 object-fit-cover" style="width: 58px; height: 58px;">
                                                    <input type="checkbox" name="performer_ids[]" value="{{ $performer->id }}"
                                                           class="form-check-input performer-checkbox"
                                                           data-name="{{ $performer->name }}"
                                                           @checked($isChecked)>
                                                </div>
                                                @if($performer->category_label)
                                                    <span class="maarto-status-pill maarto-status-pill--teal mb-1">{{ $performer->category_label }}</span>
                                                @endif
                                                <h3 class="h6 fw-bold mb-1">{{ $performer->name }}</h3>
                                                <p class="small text-muted mb-0">{{ \Illuminate\Support\Str::limit($performer->description, 85) }}</p>
                                            </div>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- Selected Performers Summary --}}
                        <div class="maarto-portal-card">
                            <h2 class="h6 fw-bold mb-2">Selected Performers Summary</h2>
                            <div id="selectedPerformersTray" class="d-flex flex-wrap gap-2">
                                <span class="small text-muted">No performers selected yet. Click any card above to add.</span>
                            </div>
                        </div>
                    </div>

                    {{-- Right: Multi-Section Event Enquiry Form --}}
                    <div class="col-12 col-lg-5">
                        <div class="maarto-portal-card">
                            <h2 class="h5 fw-bold mb-3">2. Event &amp; Venue Details</h2>

                            <div class="row g-2 mb-3">
                                <div class="col-12">
                                    <label for="customer_name" class="form-label small fw-semibold">Full Name <span class="text-danger">*</span></label>
                                    <input type="text" name="customer_name" id="customer_name" value="{{ old('customer_name', $customer?->name) }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label for="mobile_number" class="form-label small fw-semibold">Mobile Number <span class="text-danger">*</span></label>
                                    <input type="text" name="mobile_number" id="mobile_number" value="{{ old('mobile_number', $customer?->phone) }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label for="email" class="form-label small fw-semibold">Email</label>
                                    <input type="email" name="email" id="email" value="{{ old('email', $customer?->email) }}" class="form-control form-control-sm">
                                </div>
                                <div class="col-6">
                                    <label for="event_date" class="form-label small fw-semibold">Event Date <span class="text-danger">*</span></label>
                                    <input type="date" name="event_date" id="event_date" min="{{ date('Y-m-d') }}" value="{{ old('event_date') }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label for="preferred_time" class="form-label small fw-semibold">Preferred Time</label>
                                    <input type="text" name="preferred_time" id="preferred_time" value="{{ old('preferred_time') }}" placeholder="e.g. 6:30 PM onwards" class="form-control form-control-sm">
                                </div>
                                <div class="col-4">
                                    <label for="budget_min" class="form-label small fw-semibold">Min Budget (₹)</label>
                                    <input type="number" name="budget_min" id="budget_min" value="{{ old('budget_min') }}" min="0" class="form-control form-control-sm">
                                </div>
                                <div class="col-4">
                                    <label for="budget_max" class="form-label small fw-semibold">Max Budget (₹)</label>
                                    <input type="number" name="budget_max" id="budget_max" value="{{ old('budget_max') }}" min="0" class="form-control form-control-sm">
                                </div>
                                <div class="col-4">
                                    <label for="guest_count" class="form-label small fw-semibold">Guests</label>
                                    <input type="number" name="guest_count" id="guest_count" value="{{ old('guest_count') }}" min="1" class="form-control form-control-sm">
                                </div>
                            </div>

                            <hr class="my-3">
                            <h3 class="h6 fw-bold mb-2">3. Event Venue Location</h3>
                            <p class="small text-muted mb-2">Venue location is used only for this event request and is not added to your saved delivery addresses.</p>

                            <x-location-picker
                                :apiKey="$googleMapsKey"
                                :showAddressFields="true"
                                addressFieldName="address"
                                addressLabel="Event Venue Address"
                                :initialAddress="old('address', '')"
                                :initialLandmark="old('landmark', '')"
                                :initialCity="old('city', $customer?->default_city ?? '')"
                                :initialPostal="old('postal_code', '')"
                                :initialLat="old('latitude', '')"
                                :initialLng="old('longitude', '')"
                                :initialPlaceId="old('google_place_id', '')"
                            />

                            <div class="mt-3 mb-4">
                                <label for="additional_requirements" class="form-label small fw-semibold">Additional Requirements</label>
                                <textarea name="additional_requirements" id="additional_requirements" rows="3" class="form-control form-control-sm" placeholder="Language preference, stage space, or special requests...">{{ old('additional_requirements') }}</textarea>
                            </div>

                            <button type="submit" class="btn btn-main-yellow btn-pill w-100">
                                <i class="fa-solid fa-paper-plane me-1"></i>Submit Event Enquiry
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
<script>
$(function () {
    function renderSelectedTray() {
        const $tray = $('#selectedPerformersTray');
        const $checked = $('.performer-checkbox:checked');
        $tray.empty();

        if (!$checked.length) {
            $tray.html('<span class="small text-muted">No performers selected yet. Click any card above to add.</span>');
            return;
        }

        $checked.each(function () {
            const id = $(this).val();
            const name = $(this).data('name');
            const $chip = $('<span class="badge rounded-pill d-inline-flex align-items-center gap-2 px-3 py-2" style="background-color: rgba(254,118,14,0.12); color: var(--maarto-orange);"></span>');
            $chip.append($('<span>').text(name));
            const $rm = $('<button type="button" class="btn-close" style="font-size: 0.6rem;" aria-label="Remove"></button>');
            $rm.on('click', function () {
                $('.performer-checkbox[value="' + id + '"]').prop('checked', false).trigger('change');
            });
            $chip.append($rm);
            $tray.append($chip);
        });
    }

    $('.performer-checkbox').on('change', function () {
        $(this).closest('.performer-select-card').toggleClass('border-success shadow-sm', $(this).is(':checked'));
        renderSelectedTray();
    });

    renderSelectedTray();
});
</script>
@endpush
