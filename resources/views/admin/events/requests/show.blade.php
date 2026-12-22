@extends('layouts.admin')

@section('title', 'Event Request ' . $eventRequest->request_number)

@section('content')
    <x-admin.page-title :title="'Event Request ' . $eventRequest->request_number" subtitle="Review customer requirements, performers, venue coordinates, and status.">
        <x-slot:actions>
            <a href="{{ route('admin.events.requests.index') }}" class="btn btn-light border btn-sm">Back to Requests</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-4">
        <div class="col-12 col-lg-7">
            <div class="card mb-4">
                <div class="card-header">Customer &amp; Event Details</div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-4 text-muted">Customer</dt>
                        <dd class="col-8 fw-semibold">{{ $eventRequest->customer_name }} &middot; {{ $eventRequest->mobile_number }}</dd>

                        <dt class="col-4 text-muted">Email</dt>
                        <dd class="col-8">{{ $eventRequest->email ?: '-' }}</dd>

                        <dt class="col-4 text-muted">Category</dt>
                        <dd class="col-8">{{ $eventRequest->category?->name ?? '-' }}</dd>

                        <dt class="col-4 text-muted">Event Date &amp; Time</dt>
                        <dd class="col-8">{{ $eventRequest->event_date?->format('d M Y') }} {{ $eventRequest->preferred_time ? '· ' . $eventRequest->preferred_time : '' }}</dd>

                        <dt class="col-4 text-muted">Budget &amp; Guests</dt>
                        <dd class="col-8">
                            ₹{{ number_format((float) ($eventRequest->budget_min ?? 0), 0) }} – ₹{{ number_format((float) ($eventRequest->budget_max ?? 0), 0) }}
                            @if($eventRequest->guest_count) &middot; {{ $eventRequest->guest_count }} guests @endif
                        </dd>

                        <dt class="col-4 text-muted">Selected Performers</dt>
                        <dd class="col-8">
                            @foreach($eventRequest->performers as $perf)
                                <span class="badge bg-light text-dark border me-1">{{ $perf->name }}</span>
                            @endforeach
                        </dd>

                        <dt class="col-4 text-muted">Venue Address</dt>
                        <dd class="col-8">{{ $eventRequest->address }} {{ $eventRequest->landmark ? '(' . $eventRequest->landmark . ')' : '' }}, {{ $eventRequest->city }} {{ $eventRequest->postal_code }}</dd>

                        <dt class="col-4 text-muted">Requirements</dt>
                        <dd class="col-8 mb-0">{{ $eventRequest->additional_requirements ?: 'None provided' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card">
                <div class="card-header">Venue Map Location</div>
                <div class="card-body">
                    @if($googleMapsKey && $eventRequest->latitude && $eventRequest->longitude)
                        <x-location-picker
                            :apiKey="$googleMapsKey"
                            :readonly="true"
                            :showAddressFields="false"
                            :initialLat="$eventRequest->latitude"
                            :initialLng="$eventRequest->longitude"
                        />
                    @else
                        <div class="small text-muted">
                            Coordinates: {{ $eventRequest->latitude && $eventRequest->longitude ? "{$eventRequest->latitude}, {$eventRequest->longitude}" : 'Not captured' }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card">
                <div class="card-header">Coordinator Follow-Up &amp; Status</div>
                <div class="card-body">
                    <form action="{{ route('admin.events.requests.update', $eventRequest) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Request Status</label>
                            <select name="status" class="form-select form-select-sm" required>
                                @foreach(\App\Models\EventRequest::STATUSES as $k => $lbl)
                                    <option value="{{ $k }}" @selected($eventRequest->status === $k)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Assigned Coordinator</label>
                            <select name="assigned_admin_id" class="form-select form-select-sm">
                                <option value="">Unassigned</option>
                                @foreach($admins as $adm)
                                    <option value="{{ $adm->id }}" @selected($eventRequest->assigned_admin_id == $adm->id)>{{ $adm->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Contacted At</label>
                            <input type="datetime-local" name="contacted_at"
                                   value="{{ $eventRequest->contacted_at?->format('Y-m-d\TH:i') }}"
                                   class="form-control form-control-sm">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Internal Admin Notes (not visible to customer)</label>
                            <textarea name="admin_notes" rows="4" class="form-control form-control-sm">{{ old('admin_notes', $eventRequest->admin_notes) }}</textarea>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm w-100">Save Request Update</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
