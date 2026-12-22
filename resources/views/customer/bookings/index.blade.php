@extends('layouts.customer')

@section('title', 'My Service Bookings')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h1 class="h4 fw-bold mb-1">My Service Bookings</h1>
                <p class="small text-muted mb-0">Track technician assignments, booking stages, and service PINs.</p>
            </div>
            <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-main-yellow btn-pill-sm flex-shrink-0">
                <i class="fa-solid fa-plus me-1"></i>Book Another Service
            </a>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
            @foreach(['all' => 'All', 'pending' => 'Received', 'confirmed' => 'Confirmed', 'technician_assigned' => 'Technician Assigned', 'in_progress' => 'In Progress', 'completed' => 'Completed'] as $key => $label)
                <a href="{{ route('bookings.index', $key === 'all' ? [] : ['status' => $key]) }}"
                   class="btn btn-sm rounded-pill {{ $status === $key ? 'btn-brand-teal' : 'btn-light border' }}">
                    {{ $label }}
                </a>
            @endforeach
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
    @endphp

    <div class="d-grid gap-3 stagger-children">
        @forelse($bookings as $booking)
            @php $currentIdx = $booking->timelineStageIndex(); @endphp
            <div class="maarto-portal-card maarto-portal-card--hover">
                <div class="d-flex flex-column flex-md-row gap-3 justify-content-between">
                    <div class="d-flex gap-3">
                        <img src="{{ $booking->service?->image_url ?? asset('assets/images/placeholder-service.svg') }}"
                             alt="{{ $booking->service?->title ?? 'Service' }}"
                             class="rounded-4 border object-fit-cover flex-shrink-0" style="width: 78px; height: 78px;">
                        <div>
                            <div class="small text-muted fw-semibold">{{ $booking->booking_number }}</div>
                            <h2 class="h6 fw-bold mb-1">{{ $booking->service?->title ?? 'Home Service' }}</h2>
                            <div class="small text-muted">
                                <i class="fa-regular fa-calendar me-1"></i>{{ $booking->scheduled_date?->format('d M Y') }} &middot; {{ $booking->scheduled_slot }}
                            </div>
                            @if($booking->address)
                                <div class="small text-muted mt-1">
                                    <i class="fa-solid fa-location-dot me-1"></i>{{ $booking->address->label }} ({{ $booking->address->city }})
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="text-md-end flex-shrink-0">
                        <div class="d-flex flex-wrap gap-1 justify-content-md-end mb-2">
                            <span class="maarto-status-pill {{ $booking->status === 'cancelled' ? 'maarto-status-pill--danger' : 'maarto-status-pill--teal' }}">
                                {{ str_replace('_', ' ', $booking->status) }}
                            </span>
                            <span class="maarto-status-pill maarto-status-pill--neutral">
                                Payment: {{ str_replace('_', ' ', $booking->payment_status ?? 'pending') }}
                            </span>
                        </div>
                        <div class="h5 fw-bold mb-2">&#8377;{{ number_format((float) $booking->total_amount, 2) }}</div>
                        <a href="{{ route('bookings.show', $booking) }}" class="btn btn-brand-teal btn-pill-sm">View Progress</a>
                    </div>
                </div>

                @if($booking->technician_name || $booking->verification_pin)
                    <div class="mt-3 p-3 rounded-4 d-flex flex-wrap justify-content-between align-items-center gap-2" style="background-color: var(--maarto-pale);">
                        @if($booking->technician_name)
                            <div class="small">
                                <i class="fa-solid fa-user-gear me-1" style="color: var(--maarto-brand);"></i>
                                <strong>Technician:</strong> {{ $booking->technician_name }}
                                @if($booking->technician_phone)
                                    ({{ $booking->technician_phone }})
                                @endif
                            </div>
                        @endif
                        @if($booking->verification_pin)
                            <div class="small">
                                <span class="badge rounded-pill" style="background-color: var(--maarto-action); color: var(--maarto-dark-text);">
                                    <i class="fa-solid fa-shield-halved me-1"></i>Service PIN: {{ $booking->verification_pin }}
                                </span>
                            </div>
                        @endif
                    </div>
                @endif

                @if($currentIdx >= 0)
                    <div class="maarto-stepper mt-4 pt-3 border-top">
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
                @endif
            </div>
        @empty
            <div class="maarto-portal-card text-center py-5 text-muted">
                <i class="fa-regular fa-calendar-check fs-2 mb-2 d-block opacity-50"></i>
                No service bookings found.
                <div class="mt-3">
                    <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-main-yellow btn-pill-sm">Browse Services</a>
                </div>
            </div>
        @endforelse
    </div>

    @if($bookings->hasPages())
        <div class="mt-4">{{ $bookings->links('pagination::bootstrap-5') }}</div>
    @endif
@endsection
