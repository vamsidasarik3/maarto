@extends('layouts.customer')

@section('title', 'Booking ' . $booking->booking_number)

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="small text-muted">Service Booking Reference</div>
                <h1 class="h4 fw-bold mb-0">{{ $booking->booking_number }}</h1>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if(in_array($booking->status, ['pending', 'confirmed', 'technician_assigned'], true))
                    <form action="{{ route('bookings.cancel', $booking) }}" method="POST" onsubmit="return confirm('Cancel this service booking?');">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger btn-pill-sm">
                            <i class="fa-solid fa-xmark me-1"></i>Cancel Booking
                        </button>
                    </form>
                @endif
                <a href="{{ route('bookings.index') }}" class="btn btn-light border btn-pill-sm">
                    <i class="fa-solid fa-arrow-left me-1"></i>Back to Bookings
                </a>
            </div>
        </div>
    </div>

    @php
        $stages = [
            'Booking Received',
            'Booking Confirmed',
            'Technician Assigned',
            'Service In Progress',
            'Service Completed',
        ];
        $currentIdx = $booking->timelineStageIndex();
    @endphp

    <div class="maarto-portal-card fade-up mb-4">
        <h2 class="h6 fw-bold mb-3">Service Progress Timeline</h2>
        @if($currentIdx >= 0)
            <div class="maarto-stepper">
                @foreach($stages as $idx => $stageLabel)
                    <div class="maarto-step-item {{ $idx < $currentIdx ? 'is-done' : ($idx === $currentIdx ? 'is-current' : '') }}">
                        <div class="maarto-step-dot">
                            @if($idx <= $currentIdx)
                                <i class="fa-solid fa-check"></i>
                            @else
                                {{ $idx + 1 }}
                            @endif
                        </div>
                        <div class="maarto-step-label">{{ $stageLabel }}</div>
                    </div>
                @endforeach
            </div>
        @else
            <span class="maarto-status-pill maarto-status-pill--danger">{{ str_replace('_', ' ', $booking->status) }}</span>
        @endif
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-7">
            <div class="maarto-portal-card h-100 fade-up">
                <h2 class="h6 fw-bold mb-3">Service &amp; Schedule</h2>
                <div class="d-flex gap-3 mb-3">
                    <img src="{{ $booking->service?->image_url ?? asset('assets/images/placeholder-service.svg') }}"
                         alt="{{ $booking->service?->title ?? 'Service' }}"
                         class="rounded-4 border object-fit-cover" style="width: 84px; height: 84px;">
                    <div>
                        <h3 class="h6 fw-bold mb-1">{{ $booking->service?->title ?? 'Home Service' }}</h3>
                        <div class="small text-muted">Scheduled: {{ $booking->scheduled_date?->format('d M Y') }} &middot; {{ $booking->scheduled_slot }}</div>
                        <div class="fw-bold mt-1">&#8377;{{ number_format((float) $booking->total_amount, 2) }}</div>
                    </div>
                </div>

                @if(!empty($booking->selected_addons))
                    <div class="mb-3">
                        <div class="small fw-semibold">Selected Add-ons</div>
                        <div class="small text-muted">{{ implode(', ', $booking->selected_addons) }}</div>
                    </div>
                @endif

                @if($booking->requirements)
                    <div>
                        <div class="small fw-semibold">Notes &amp; Requirements</div>
                        <div class="small text-muted">{{ $booking->requirements }}</div>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="maarto-portal-card h-100 fade-up">
                <h2 class="h6 fw-bold mb-3">Technician, Address &amp; Verification</h2>
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Status</dt>
                    <dd class="col-7 text-capitalize fw-semibold">{{ str_replace('_', ' ', $booking->status) }}</dd>

                    <dt class="col-5 text-muted">Payment</dt>
                    <dd class="col-7 text-capitalize">{{ str_replace('_', ' ', $booking->payment_status ?? 'pending') }}</dd>

                    <dt class="col-5 text-muted">Technician</dt>
                    <dd class="col-7">{{ $booking->technician_name ?: 'Awaiting assignment' }}</dd>

                    @if($booking->technician_phone)
                        <dt class="col-5 text-muted">Tech Phone</dt>
                        <dd class="col-7">{{ $booking->technician_phone }}</dd>
                    @endif

                    @if($booking->verification_pin)
                        <dt class="col-5 text-muted">OTP / PIN</dt>
                        <dd class="col-7">
                            <span class="badge rounded-pill" style="background-color: var(--maarto-action); color: var(--maarto-dark-text);">
                                {{ $booking->verification_pin }}
                            </span>
                            @if($booking->pin_verified_at)
                                <span class="badge rounded-pill text-bg-success ms-1">Verified</span>
                            @endif
                        </dd>
                    @endif

                    @if($booking->payment_method)
                        <dt class="col-5 text-muted">Payment Mode</dt>
                        <dd class="col-7 text-capitalize">{{ str_replace('_', ' ', $booking->payment_method) }}</dd>
                    @endif

                    <dt class="col-5 text-muted">Address</dt>
                    <dd class="col-7 mb-0">{{ $booking->address_snapshot['formatted_address'] ?? $booking->address?->formatted_address ?? 'Default profile address' }}</dd>
                </dl>
            </div>
        </div>
    </div>

    @if(!empty($booking->extra_parts))
        <div class="maarto-portal-card fade-up mt-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h6 fw-bold mb-0">Additional Parts &amp; Charges</h2>
                <span class="badge rounded-pill {{ $booking->extra_parts_status === 'approved' ? 'text-bg-success' : ($booking->extra_parts_status === 'rejected' ? 'text-bg-danger' : 'text-bg-warning') }}">
                    {{ ucfirst($booking->extra_parts_status) }}
                </span>
            </div>
            <ul class="list-group list-group-flush mb-3">
                @foreach($booking->extra_parts as $part)
                    <li class="list-group-item d-flex justify-content-between px-0 small">
                        <span>{{ $part['name'] }}</span>
                        <strong>&#8377;{{ number_format((float) $part['amount'], 2) }}</strong>
                    </li>
                @endforeach
                <li class="list-group-item d-flex justify-content-between px-0 fw-bold">
                    <span>Extra Parts Total</span>
                    <span>&#8377;{{ number_format((float) $booking->extra_parts_total, 2) }}</span>
                </li>
            </ul>

            @if($booking->extra_parts_status === 'pending')
                <form action="{{ route('bookings.extra-parts.respond', $booking) }}" method="POST" class="d-flex flex-wrap gap-2">
                    @csrf
                    <button type="submit" name="decision" value="approve" class="btn btn-brand-teal btn-pill-sm">
                        <i class="fa-solid fa-check me-1"></i>Approve Extra Parts
                    </button>
                    <button type="submit" name="decision" value="reject" class="btn btn-outline-danger btn-pill-sm">
                        <i class="fa-solid fa-xmark me-1"></i>Decline
                    </button>
                </form>
            @endif
        </div>
    @endif
@endsection
