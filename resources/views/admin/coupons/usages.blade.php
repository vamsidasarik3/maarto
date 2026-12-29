@extends('layouts.admin')

@section('title', 'Coupon Usage — ' . $coupon->code)

@section('content')
    <x-admin.page-title :title="'Coupon Usage: ' . $coupon->code" subtitle="Audit orders where this coupon was successfully redeemed.">
        <x-slot:actions>
            <a href="{{ route('admin.coupons.index') }}" class="btn btn-light border btn-sm">Back to Coupons</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="card"><div class="card-body py-2">
                <div class="small text-muted">Total Redemptions</div>
                <div class="h5 fw-bold mb-0">{{ $usages->total() }} / {{ $coupon->usage_limit ?? '∞' }}</div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card"><div class="card-body py-2">
                <div class="small text-muted">Total Discount Given</div>
                <div class="h5 fw-bold mb-0 text-success">₹{{ number_format($totalDiscountGiven, 2) }}</div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card"><div class="card-body py-2">
                <div class="small text-muted">Discount Rule</div>
                <div class="h6 fw-bold mb-0">{{ $coupon->type === 'percent' ? $coupon->value . '%' : '₹' . number_format((float) $coupon->value, 2) }}</div>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card"><div class="card-body py-2">
                <div class="small text-muted">Status</div>
                <span class="badge {{ $coupon->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                    {{ $coupon->is_active ? 'Active' : 'Inactive' }}
                </span>
            </div></div>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Order Status</th>
                        <th class="text-end">Discount Applied</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($usages as $usage)
                        <tr>
                            <td class="small text-muted">{{ $usage->created_at?->format('d M Y, h:i A') }}</td>
                            <td class="small fw-semibold">
                                @if($usage->order)
                                    <a href="{{ route('admin.orders.show', $usage->order) }}" class="text-decoration-none">{{ $usage->order->order_number }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ $usage->user?->name ?? 'Customer' }}</div>
                                <div class="text-muted">{{ $usage->user?->phone ?? $usage->user?->email ?? '' }}</div>
                            </td>
                            <td class="small">
                                @if($usage->order)
                                    <span class="badge bg-light text-dark border text-capitalize">{{ str_replace('_', ' ', $usage->order->status) }}</span>
                                    <span class="badge bg-light text-dark border text-capitalize">{{ $usage->order->payment_status }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-end fw-semibold text-success">₹{{ number_format((float) $usage->discount_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4 small">No redemptions recorded for this coupon yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($usages->hasPages())
            <div class="card-footer">{{ $usages->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
