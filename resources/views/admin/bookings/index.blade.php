@extends('layouts.admin')

@section('title', 'Service Bookings')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Service Bookings']]])
@endsection

@section('content')
    <x-admin.page-title title="Service Bookings" subtitle="Review and update customer service booking requests." />

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Booking #</th>
                        <th>Customer</th>
                        <th>Service</th>
                        <th>Schedule</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th class="text-end">Update</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($bookings as $booking)
                        <tr>
                            <td class="fw-semibold small">
                                <a href="{{ route('admin.bookings.show', $booking) }}" class="text-decoration-none">{{ $booking->booking_number }}</a>
                            </td>
                            <td class="small">{{ $booking->user?->name ?? '-' }}</td>
                            <td class="small">{{ $booking->service?->title ?? '-' }}</td>
                            <td class="small">{{ $booking->scheduled_date?->format('d M Y') }} &middot; {{ $booking->scheduled_slot }}</td>
                            <td class="fw-semibold">₹{{ number_format((float) $booking->total_amount, 0) }}</td>
                            <td><span class="badge badge-soft-primary text-capitalize">{{ str_replace('_', ' ', $booking->status) }}</span></td>
                            <td class="text-end">
                                @can('bookings.update_status')
                                    <form action="{{ route('admin.bookings.status', $booking) }}" method="POST" class="d-inline-flex gap-1">
                                        @csrf
                                        @method('PATCH')
                                        <select name="status" class="form-select form-select-sm">
                                            @foreach(['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'] as $st)
                                                <option value="{{ $st }}" @selected($booking->status === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No service bookings yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($bookings->hasPages())
            <div class="card-footer">{{ $bookings->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
