@extends('layouts.admin')

@section('title', 'Coupons')

@section('content')
    <x-admin.page-title title="Coupon Management" subtitle="Create discount codes, usage limits, and category/product restrictions.">
        <x-slot:actions>
            @can('coupons.manage')
                <a href="{{ route('admin.coupons.create') }}" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-plus me-1"></i>Create Coupon
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Discount</th>
                        <th>Min Order</th>
                        <th>Usage</th>
                        <th>Validity</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($coupons as $coupon)
                        <tr>
                            <td class="fw-bold">{{ $coupon->code }}</td>
                            <td class="small">
                                {{ $coupon->type === 'percent' ? $coupon->value . '%' : '₹' . number_format((float) $coupon->value, 2) }}
                                @if($coupon->max_discount_amount)
                                    <span class="text-muted">(max ₹{{ number_format((float) $coupon->max_discount_amount, 0) }})</span>
                                @endif
                            </td>
                            <td class="small">₹{{ number_format((float) $coupon->min_order_amount, 2) }}</td>
                            <td class="small">
                                <a href="{{ route('admin.coupons.usages', $coupon) }}" class="text-decoration-none fw-semibold">
                                    {{ $coupon->usages_count }} / {{ $coupon->usage_limit ?? '∞' }}
                                </a>
                            </td>
                            <td class="small text-muted">
                                {{ $coupon->starts_at?->format('d M Y') ?? 'Now' }} – {{ $coupon->expires_at?->format('d M Y') ?? 'No Expiry' }}
                            </td>
                            <td>
                                <span class="badge {{ $coupon->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                    {{ $coupon->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('admin.coupons.usages', $coupon) }}" class="btn btn-outline-secondary btn-sm">Usages</a>
                                @can('coupons.manage')
                                    <a href="{{ route('admin.coupons.edit', $coupon) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                                    <form action="{{ route('admin.coupons.destroy', $coupon) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete or deactivate this coupon?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Delete</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No coupons configured yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($coupons->hasPages())
            <div class="card-footer">{{ $coupons->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
