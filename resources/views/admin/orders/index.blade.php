@extends('layouts.admin')

@section('title', 'Customer Orders')

@section('content')
    <x-admin.page-title title="Customer Orders" subtitle="Track product orders, payment methods, coupons, wallet usage, and delivery status." />

    <div class="card mb-4">
        <div class="card-body">
            <form action="{{ route('admin.orders.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label small fw-semibold">Search Order # / Customer</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="MRT-ORD-..., customer name, email...">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Order Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        @foreach(['pending', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'] as $st)
                            <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-light border btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Payment</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th class="text-end">View</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr>
                            <td>
                                <div class="fw-semibold small">{{ $order->order_number }}</div>
                                <div class="small text-muted">{{ $order->created_at?->format('d M Y') }}</div>
                            </td>
                            <td class="small">{{ $order->user?->name ?? '-' }}</td>
                            <td class="small text-uppercase">
                                {{ $order->payment_method ?? 'cod' }}
                                <span class="text-muted text-capitalize">({{ $order->payment_status }})</span>
                            </td>
                            <td class="fw-semibold">₹{{ number_format((float) $order->total_amount, 2) }}</td>
                            <td class="small text-capitalize">{{ $order->status }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-outline-primary btn-sm">Manage</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">No orders found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($orders->hasPages())
            <div class="card-footer">{{ $orders->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
