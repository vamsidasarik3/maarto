@extends('layouts.customer')

@section('title', 'My Service Bookings')

@section('content')
    <x-admin.page-title title="My Service Bookings" subtitle="Track your submitted service booking requests.">
        <x-slot:actions>
            <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-primary btn-sm">
                <i class="fa-solid fa-plus me-1"></i>Book Another Service
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Booking #</th>
                        <th>Service</th>
                        <th>Date &amp; Slot</th>
                        <th>Add-ons</th>
                        <th>Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($bookings as $booking)
                        <tr>
                            <td class="fw-semibold small">{{ $booking->booking_number }}</td>
                            <td class="small">{{ $booking->service?->title ?? '-' }}</td>
                            <td class="small">{{ $booking->scheduled_date?->format('d M Y') }} &middot; {{ $booking->scheduled_slot }}</td>
                            <td class="small text-muted">{{ !empty($booking->selected_addons) ? implode(', ', $booking->selected_addons) : 'None' }}</td>
                            <td class="fw-semibold">₹{{ number_format((float) $booking->total_amount, 0) }}</td>
                            <td><span class="badge badge-soft-primary text-capitalize">{{ str_replace('_', ' ', $booking->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">You have no service bookings yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($bookings->hasPages())
            <div class="card-footer">{{ $bookings->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
