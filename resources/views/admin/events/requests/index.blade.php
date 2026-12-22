@extends('layouts.admin')

@section('title', 'Event Requests')

@section('content')
    <x-admin.page-title title="Event Enquiries &amp; Requests" subtitle="Review customer event requests, assign coordinators, and track confirmation status." />

    <div class="card mb-4">
        <div class="card-body">
            <form action="{{ route('admin.events.requests.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label small fw-semibold">Search Request / Customer / Mobile / City</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="MRT-EVT-..., name, phone, city...">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        @foreach(\App\Models\EventRequest::STATUSES as $k => $lbl)
                            <option value="{{ $k }}" @selected($status === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                    <a href="{{ route('admin.events.requests.index') }}" class="btn btn-light border btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Request #</th>
                        <th>Customer</th>
                        <th>Category &amp; Performers</th>
                        <th>Event Date</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th class="text-end">Manage</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $req)
                        <tr>
                            <td>
                                <div class="fw-semibold small">{{ $req->request_number }}</div>
                                <div class="small text-muted">{{ $req->created_at?->format('d M Y') }}</div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ $req->customer_name }}</div>
                                <div class="text-muted">{{ $req->mobile_number }}</div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ $req->category?->name ?? '-' }}</div>
                                <div class="text-muted">{{ $req->performers->pluck('name')->implode(', ') }}</div>
                            </td>
                            <td class="small">{{ $req->event_date?->format('d M Y') }}</td>
                            <td class="small text-muted">{{ $req->city }}</td>
                            <td>
                                <span class="badge bg-primary-subtle text-primary">{{ $req->status_label }}</span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('admin.events.requests.show', $req) }}" class="btn btn-outline-primary btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No event requests found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($requests->hasPages())
            <div class="card-footer">{{ $requests->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
