@extends('layouts.admin')

@section('title', 'Payment Transactions')

@section('content')
    <x-admin.page-title title="Payment Transactions" subtitle="Monitor Razorpay gateway transactions, failures, and refunds." />

    <div class="card mb-4">
        <div class="card-body">
            <form action="{{ route('admin.payments.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Search Order / Customer / Razorpay Ref</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="MRT-ORD-..., rzp_..., email...">
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label small fw-semibold">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        @foreach(\App\Models\Payment::STATUSES as $st)
                            <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold">From</label>
                    <input type="date" name="from_date" value="{{ $fromDate }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold">To</label>
                    <input type="date" name="to_date" value="{{ $toDate }}" class="form-control form-control-sm">
                </div>
                <div class="col-12 col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                    <a href="{{ route('admin.payments.index') }}" class="btn btn-light border btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>ID / Order #</th>
                        <th>Customer</th>
                        <th>Gateway / Method</th>
                        <th>Razorpay Reference</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-end">Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $pay)
                        <tr>
                            <td class="small">
                                <div class="fw-semibold">#{{ $pay->id }}</div>
                                <div class="text-muted">{{ $pay->order?->order_number ?? '-' }}</div>
                            </td>
                            <td class="small">{{ $pay->user?->name ?? '-' }}</td>
                            <td class="small text-capitalize">{{ $pay->payment_gateway }} {{ $pay->payment_method ? '(' . $pay->payment_method . ')' : '' }}</td>
                            <td class="small font-monospace">{{ $pay->gateway_payment_id ?: ($pay->gateway_order_id ?: '-') }}</td>
                            <td class="fw-semibold">₹{{ number_format((float) $pay->amount, 2) }}</td>
                            <td class="small text-capitalize">{{ str_replace('_', ' ', $pay->status) }}</td>
                            <td class="small text-muted">{{ ($pay->paid_at ?? $pay->created_at)?->format('d M Y, h:i A') }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.payments.show', $pay) }}" class="btn btn-outline-primary btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty-state">No payment transactions found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($payments->hasPages())
            <div class="card-footer">{{ $payments->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
