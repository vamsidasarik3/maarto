@extends('layouts.admin')

@section('title', 'Customer Addresses')

@section('content')
    <x-admin.page-title title="Customer Addresses" subtitle="Inspect saved customer delivery and service locations (read-only audit view)." />

    <div class="card mb-4">
        <div class="card-body">
            <form action="{{ route('admin.addresses.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label for="search" class="form-label small fw-semibold">Search Customer / Mobile / Street</label>
                    <input type="text" name="search" id="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Name, phone, email, or street...">
                </div>
                <div class="col-12 col-md-4">
                    <label for="city" class="form-label small fw-semibold">Filter by City</label>
                    <select name="city" id="city" class="form-select form-select-sm">
                        <option value="">All Cities</option>
                        @foreach($cities as $c)
                            <option value="{{ $c }}" @selected($city === $c)>{{ $c }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Apply</button>
                    <a href="{{ route('admin.addresses.index') }}" class="btn btn-light border btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Type</th>
                        <th>Contact</th>
                        <th>Address</th>
                        <th>City</th>
                        <th>Coordinates</th>
                        <th class="text-end">Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($addresses as $addr)
                        <tr>
                            <td>
                                <div class="fw-semibold small">{{ $addr->user?->name ?? '-' }}</div>
                                <div class="small text-muted">{{ $addr->user?->email ?? '' }}</div>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">{{ $addr->label }}</span>
                                @if($addr->is_default)<span class="badge bg-success-subtle text-success ms-1">Default</span>@endif
                            </td>
                            <td class="small">
                                <div>{{ $addr->recipient_name }}</div>
                                <div class="text-muted">{{ $addr->phone }}</div>
                            </td>
                            <td class="small text-muted" style="max-width: 280px;">{{ $addr->formatted_address }}</td>
                            <td class="small">{{ $addr->city }}</td>
                            <td class="small text-muted">
                                @if($addr->latitude && $addr->longitude)
                                    {{ $addr->latitude }}, {{ $addr->longitude }}
                                @else
                                    -
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('admin.addresses.show', $addr) }}" class="btn btn-outline-primary btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No customer addresses found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($addresses->hasPages())
            <div class="card-footer">{{ $addresses->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
