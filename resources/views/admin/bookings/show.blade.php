@extends('layouts.admin')

@section('title', 'Booking ' . $booking->booking_number)

@section('content')
    <x-admin.page-title title="Service Booking {{ $booking->booking_number }}" subtitle="Manage technician assignment, service OTP PIN verification, extra parts approval, and payment collection.">
        <x-slot:actions>
            <a href="{{ route('admin.bookings.index') }}" class="btn btn-outline-secondary btn-sm">&larr; All Bookings</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-4">
        <div class="col-12 col-lg-7">
            {{-- Booking Summary & Status --}}
            <div class="card mb-4">
                <div class="card-header"><h3 class="h6 fw-bold mb-0">Booking &amp; Technician Assignment</h3></div>
                <div class="card-body">
                    <dl class="row small mb-3">
                        <dt class="col-4 text-muted">Customer</dt>
                        <dd class="col-8 fw-semibold">{{ $booking->user?->name }} ({{ $booking->user?->phone ?? $booking->user?->email }})</dd>
                        <dt class="col-4 text-muted">Service</dt>
                        <dd class="col-8">{{ $booking->service?->title }}</dd>
                        <dt class="col-4 text-muted">Schedule</dt>
                        <dd class="col-8">{{ $booking->scheduled_date?->format('d M Y') }} &middot; {{ $booking->scheduled_slot }}</dd>
                        <dt class="col-4 text-muted">Total Amount</dt>
                        <dd class="col-8 fw-bold">&#8377;{{ number_format((float) $booking->total_amount, 2) }}</dd>
                        <dt class="col-4 text-muted">Address</dt>
                        <dd class="col-8 mb-0">{{ $booking->address_snapshot['formatted_address'] ?? $booking->address?->formatted_address ?? 'Default address' }}</dd>
                    </dl>

                    @can('bookings.update_status')
                        <form action="{{ route('admin.bookings.status', $booking) }}" method="POST" class="row g-2 border-top pt-3">
                            @csrf
                            @method('PATCH')
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Status</label>
                                <select name="status" class="form-select form-select-sm">
                                    @foreach(['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'] as $st)
                                        <option value="{{ $st }}" @selected($booking->status === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Technician Name</label>
                                <input type="text" name="technician_name" value="{{ old('technician_name', $booking->technician_name) }}" class="form-control form-control-sm" placeholder="Technician name">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Technician Phone</label>
                                <input type="text" name="technician_phone" value="{{ old('technician_phone', $booking->technician_phone) }}" class="form-control form-control-sm" placeholder="Mobile number">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary btn-sm">Update Booking &amp; Technician</button>
                            </div>
                        </form>
                    @endcan
                </div>
            </div>

            {{-- Extra Parts & Charges --}}
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 class="h6 fw-bold mb-0">Additional Parts &amp; Customer Approval</h3>
                    <span class="badge bg-light text-dark border text-capitalize">{{ str_replace('_', ' ', $booking->extra_parts_status ?? 'none') }}</span>
                </div>
                <div class="card-body">
                    @if(!empty($booking->extra_parts))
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
                    @else
                        <p class="small text-muted mb-3">No additional spare parts proposed yet.</p>
                    @endif

                    @can('bookings.update_status')
                        <form action="{{ route('admin.bookings.extra-parts', $booking) }}" method="POST" class="row g-2 border-top pt-3">
                            @csrf
                            <div class="col-md-7">
                                <input type="text" name="part_name" class="form-control form-control-sm" placeholder="Part / extra work description" required>
                            </div>
                            <div class="col-md-3">
                                <input type="number" step="0.01" min="1" name="part_amount" class="form-control form-control-sm" placeholder="Amount (₹)" required>
                            </div>
                            <div class="col-md-2 d-grid">
                                <button type="submit" class="btn btn-outline-primary btn-sm">Propose</button>
                            </div>
                        </form>
                    @endcan
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            {{-- Service OTP / PIN Verification --}}
            <div class="card mb-4">
                <div class="card-header"><h3 class="h6 fw-bold mb-0">Service OTP / PIN Verification</h3></div>
                <div class="card-body">
                    @if($booking->pin_verified_at)
                        <div class="alert alert-success small mb-0">
                            <i class="fa-solid fa-circle-check me-1"></i>
                            Customer PIN verified on {{ $booking->pin_verified_at->format('d M Y, h:i A') }}.
                        </div>
                    @else
                        <p class="small text-muted">Enter the 4-digit PIN shared by the customer on arrival to start service.</p>
                        @can('bookings.update_status')
                            <form action="{{ route('admin.bookings.verify-pin', $booking) }}" method="POST" class="d-flex gap-2">
                                @csrf
                                <input type="text" name="pin" class="form-control form-control-sm" placeholder="Enter customer PIN" required maxlength="10">
                                <button type="submit" class="btn btn-success btn-sm text-nowrap">Verify PIN</button>
                            </form>
                        @endcan
                    @endif
                </div>
            </div>

            {{-- Technician Direct / Online Payment Collection --}}
            <div class="card">
                <div class="card-header"><h3 class="h6 fw-bold mb-0">Payment Collection Status</h3></div>
                <div class="card-body">
                    <dl class="row small mb-3">
                        <dt class="col-5 text-muted">Payment Status</dt>
                        <dd class="col-7 fw-semibold text-capitalize">{{ str_replace('_', ' ', $booking->payment_status ?? 'pending') }}</dd>
                        <dt class="col-5 text-muted">Method</dt>
                        <dd class="col-7 text-capitalize">{{ str_replace('_', ' ', $booking->payment_method ?? 'Not recorded') }}</dd>
                        <dt class="col-5 text-muted">Collected</dt>
                        <dd class="col-7 fw-bold">&#8377;{{ number_format((float) ($booking->payment_collected_amount ?? 0), 2) }}</dd>
                    </dl>

                    @can('bookings.update_status')
                        <form action="{{ route('admin.bookings.record-payment', $booking) }}" method="POST" class="row g-2 border-top pt-3">
                            @csrf
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Payment Method</label>
                                <select name="payment_method" class="form-select form-select-sm">
                                    <option value="technician_direct" @selected($booking->payment_method === 'technician_direct')>Direct to Technician (Cash / UPI)</option>
                                    <option value="online" @selected($booking->payment_method === 'online')>Online Payment</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Status</label>
                                <select name="payment_status" class="form-select form-select-sm">
                                    @foreach(['pending', 'paid', 'refunded'] as $ps)
                                        <option value="{{ $ps }}" @selected($booking->payment_status === $ps)>{{ ucfirst($ps) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Amount (&#8377;)</label>
                                <input type="number" step="0.01" min="0" name="payment_collected_amount" value="{{ old('payment_collected_amount', $booking->payment_collected_amount ?: $booking->total_amount) }}" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary btn-sm">Record Payment</button>
                            </div>
                        </form>
                    @endcan
                </div>
            </div>
        </div>
    </div>
@endsection
