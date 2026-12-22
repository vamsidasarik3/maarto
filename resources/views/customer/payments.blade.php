@extends('layouts.customer')

@section('title', 'My Payments')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <h1 class="h4 fw-bold mb-1">My Payment History</h1>
        <p class="small text-muted mb-0">Review your Razorpay and order payment transactions.</p>
    </div>

    <div class="maarto-portal-card fade-up">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Gateway / Method</th>
                        <th>Transaction Reference</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-end">Amount</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $pay)
                        <tr>
                            <td class="small fw-semibold">
                                @if($pay->order)
                                    <a href="{{ route('orders.show', $pay->order) }}" class="text-decoration-none" style="color: var(--maarto-brand);">{{ $pay->order->order_number }}</a>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="small text-capitalize">{{ $pay->payment_gateway }} {{ $pay->payment_method ? '(' . $pay->payment_method . ')' : '' }}</td>
                            <td class="small font-monospace">{{ $pay->gateway_payment_id ?: ($pay->gateway_order_id ?: '-') }}</td>
                            <td>
                                <span class="maarto-status-pill {{ $pay->isCaptured() ? 'maarto-status-pill--teal' : ($pay->status === 'failed' ? 'maarto-status-pill--danger' : 'maarto-status-pill--yellow') }}">
                                    {{ str_replace('_', ' ', $pay->status) }}
                                </span>
                            </td>
                            <td class="small text-muted">{{ ($pay->paid_at ?? $pay->created_at)?->format('d M Y, h:i A') }}</td>
                            <td class="text-end fw-semibold">₹{{ number_format((float) $pay->amount, 2) }}</td>
                            <td class="text-end">
                                @if($pay->order && $pay->order->payment_status !== 'paid' && $pay->order->payment_method === 'razorpay')
                                    <a href="{{ route('payments.razorpay.pay', $pay->order) }}" class="btn btn-main-yellow btn-sm rounded-pill">Retry Pay</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center py-4 text-muted small">No gateway payment transactions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($payments->hasPages())
            <div class="mt-3">{{ $payments->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
