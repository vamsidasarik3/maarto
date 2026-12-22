@extends('layouts.customer')

@section('title', 'My Events')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h1 class="h4 fw-bold mb-1">My Event Requests</h1>
                <p class="small text-muted mb-0">Track your submitted event enquiries, selected performers, and confirmation status.</p>
            </div>
            <a href="{{ route('events.landing') }}" class="btn btn-main-yellow btn-pill-sm flex-shrink-0">
                <i class="fa-solid fa-plus me-1"></i>New Event Enquiry
            </a>
        </div>
    </div>

    <div class="d-grid gap-3 stagger-children">
        @forelse($eventRequests as $req)
            <div class="maarto-portal-card maarto-portal-card--hover">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-2 mb-2">
                    <div>
                        <div class="small text-muted fw-semibold">{{ $req->request_number }} &middot; {{ $req->category?->name ?? 'Event' }}</div>
                        <h2 class="h6 fw-bold mb-0">{{ $req->event_date?->format('d M Y') }} {{ $req->preferred_time ? '· ' . $req->preferred_time : '' }}</h2>
                    </div>
                    <span class="maarto-status-pill {{ in_array($req->status, ['rejected', 'cancelled']) ? 'maarto-status-pill--danger' : 'maarto-status-pill--teal' }}">
                        {{ $req->status_label }}
                    </span>
                </div>

                <div class="small text-muted mb-2">
                    <i class="fa-solid fa-location-dot me-1"></i>{{ $req->address }}, {{ $req->city }}
                    @if($req->guest_count) &middot; {{ $req->guest_count }} guests @endif
                    @if($req->budget_min || $req->budget_max)
                        &middot; Budget: ₹{{ number_format((float) ($req->budget_min ?? 0), 0) }} – ₹{{ number_format((float) ($req->budget_max ?? 0), 0) }}
                    @endif
                </div>

                @if($req->performers->isNotEmpty())
                    <div class="d-flex flex-wrap gap-1">
                        @foreach($req->performers as $perf)
                            <span class="badge rounded-pill text-bg-light border">{{ $perf->name }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        @empty
            <div class="maarto-portal-card text-center py-5 text-muted">
                <i class="fa-solid fa-champagne-glasses fs-2 mb-2 d-block opacity-50"></i>
                No event requests submitted yet.
                <div class="mt-3">
                    <a href="{{ route('events.landing') }}" class="btn btn-brand-teal btn-pill-sm">Explore Events</a>
                </div>
            </div>
        @endforelse
    </div>

    @if($eventRequests->hasPages())
        <div class="mt-3">{{ $eventRequests->links('pagination::bootstrap-5') }}</div>
    @endif
@endsection
