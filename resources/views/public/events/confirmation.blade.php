@extends('layouts.public')

@section('title', 'Event Enquiry Confirmed — ' . $eventRequest->request_number)

@section('content')
    <section class="maarto-section maarto-section--pale py-5">
        <div class="container maarto-container">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-8">
                    @include('admin.partials.flash-messages')

                    <div class="maarto-portal-card text-center p-4 p-md-5">
                        <div class="maarto-auth-icon mx-auto mb-3">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                        <div class="small text-uppercase fw-bold text-muted mb-1">Enquiry Request Number</div>
                        <h1 class="h3 fw-bold mb-2">{{ $eventRequest->request_number }}</h1>
                        @php
                            $rawPhone = preg_replace('/\D/', '', (string) $eventRequest->mobile_number);
                            $displayPhone = ($isAdmin ?? false) || ($isOwner ?? false)
                                ? $eventRequest->mobile_number
                                : (strlen($rawPhone) > 4 ? str_repeat('•', max(4, strlen($rawPhone) - 4)) . substr($rawPhone, -4) : '••••');
                        @endphp
                        <p class="small text-muted mb-4">
                            Thank you, <strong>{{ $eventRequest->customer_name }}</strong>. No payment is required now — our Maarto Events coordinator will call <strong>{{ $displayPhone }}</strong> to confirm performer availability and final pricing.
                        </p>

                        <div class="text-start border rounded-4 p-3 p-md-4 mb-4" style="background-color: var(--maarto-pale);">
                            <dl class="row small mb-0">
                                <dt class="col-sm-4 text-muted">Category</dt>
                                <dd class="col-sm-8 fw-semibold">{{ $eventRequest->category?->name ?? 'Event' }}</dd>

                                <dt class="col-sm-4 text-muted">Event Date</dt>
                                <dd class="col-sm-8">{{ $eventRequest->event_date?->format('d M Y') }} {{ $eventRequest->preferred_time ? '· ' . $eventRequest->preferred_time : '' }}</dd>

                                <dt class="col-sm-4 text-muted">Venue</dt>
                                <dd class="col-sm-8">{{ $eventRequest->address }}, {{ $eventRequest->city }}</dd>

                                <dt class="col-sm-4 text-muted">Selected Performers</dt>
                                <dd class="col-sm-8 mb-0">
                                    @foreach($eventRequest->performers as $perf)
                                        <span class="badge rounded-pill text-bg-light border me-1">{{ $perf->name }}</span>
                                    @endforeach
                                </dd>
                            </dl>
                        </div>

                        <div class="d-flex flex-wrap justify-content-center gap-2">
                            <a href="{{ route('events.landing') }}" class="btn btn-brand-teal btn-pill-sm">Back to Events</a>
                            @auth('web')
                                <a href="{{ route('events.index') }}" class="btn btn-main-yellow btn-pill-sm">View My Event Requests</a>
                            @endauth
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
