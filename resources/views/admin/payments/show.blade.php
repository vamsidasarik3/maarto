@extends('layouts.admin')

@section('title', 'Payment #' . $payment->id)

@section('content')
    <x-admin.page-title :title="'Payment #' . $payment->id" subtitle="Transaction details, gateway reconciliation, and refund history.">
        <x-slot:actions>
            <a href="{{ route('admin.payments.index') }}" class="btn btn-light border btn-sm">Back to Payments</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-4">
        <div class="col-12 col-lg-7">
            <div class="card mb-4">
                <div class="card-header">Transaction Metadata</div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-4 text-muted">Order</dt>
                        <dd class="col-8 fw-semibold">
                            @if($payment->order)
                                <a href="{{ route('admin.orders.show', $payment->order) }}">{{ $payment->order->order_number }}</a>
                            @else
                                -
                            @endif
                        </dd>

                        <dt class="col-4 text-muted">Customer</dt>
                        <dd class="col-8">{{ $payment->user?->name ?? '-' }} ({{ $payment->user?->email ?? '-' }})</dd>

                        <dt class="col-4 text-muted">Gateway / Method</dt>
                        <dd class="col-8 text-capitalize">{{ $payment->payment_gateway }} {{ $payment->payment_method ? '(' . $payment->payment_method . ')' : '' }}</dd>

                        <dt class="col-4 text-muted">Razorpay Order ID</dt>
                        <dd class="col-8 font-monospace">{{ $payment->gateway_order_id ?: '-' }}</dd>

                        <dt class="col-4 text-muted">Razorpay Payment ID</dt>
                        <dd class="col-8 font-monospace">{{ $payment->gateway_payment_id ?: '-' }}</dd>

                        <dt class="col-4 text-muted">Signature Verified</dt>
                        <dd class="col-8">{{ $payment->signature_verified ? 'Yes (HMAC-SHA256)' : 'No' }}</dd>

                        <dt class="col-4 text-muted">Amount / Refunded</dt>
                        <dd class="col-8 fw-semibold">₹{{ number_format((float) $payment->amount, 2) }} / ₹{{ number_format((float) $payment->refunded_amount, 2) }}</dd>

                        <dt class="col-4 text-muted">Status</dt>
                        <dd class="col-8 text-capitalize fw-semibold">{{ str_replace('_', ' ', $payment->status) }}</dd>

                        @if($payment->failure_reason)
                            <dt class="col-4 text-muted">Failure Reason</dt>
                            <dd class="col-8 text-danger">{{ $payment->failure_reason }}</dd>
                        @endif
                    </dl>
                </div>
            </div>

            <div class="card">
                <div class="card-header">Refund History</div>
                <div class="card-body">
                    @forelse($payment->refunds as $ref)
                        <div class="d-flex justify-content-between py-2 border-bottom small">
                            <div>
                                <div class="fw-semibold font-monospace">{{ $ref->gateway_refund_id }}</div>
                                <div class="text-muted">{{ $ref->reason }} &middot; By {{ $ref->adminUser?->name ?? 'System' }}</div>
                            </div>
                            <div class="text-end">
                                <div class="fw-bold">₹{{ number_format((float) $ref->amount, 2) }}</div>
                                <div class="text-muted text-capitalize">{{ $ref->status }}</div>
                            </div>
                        </div>
                    @empty
                        <p class="small text-muted mb-0">No refunds issued for this payment.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            @can('payments.reconcile')
                @if(! $payment->isCaptured())
                    <div class="card mb-4">
                        <div class="card-header">Gateway Reconciliation</div>
                        <div class="card-body">
                            <p class="small text-muted">Query Razorpay API directly to verify whether this payment was captured or failed.</p>
                            <form action="{{ route('admin.payments.reconcile', $payment) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary btn-sm w-100">Reconcile with Razorpay</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endcan

            @can('payments.refund')
                @if($payment->status === 'refunded' && $payment->order && (float) $payment->order->wallet_applied > 0 && $payment->order->wallet_status === 'committed')
                    <div class="card border-warning mb-4">
                        <div class="card-header bg-warning-subtle fw-semibold">Manual Wallet Restoration Review</div>
                        <div class="card-body">
                            <p class="small text-muted mb-2">
                                This payment is fully refunded, and <strong>&#8377;{{ number_format((float) $payment->order->wallet_applied, 2) }}</strong>
                                of applied wallet balance is still marked <code>committed</code> (for example after an orphan webhook refund).
                                Only restore if the refund policy authorizes returning wallet funds.
                            </p>
                            <form action="{{ route('admin.payments.restore-wallet', $payment) }}" method="POST" onsubmit="return confirm('Restore the applied wallet balance to this customer?');">
                                @csrf
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Authorization Reason <span class="text-danger">*</span></label>
                                    <input type="text" name="reason" class="form-control form-control-sm" placeholder="Confirmed full cancellation refund..." required>
                                </div>
                                <button type="submit" class="btn btn-warning btn-sm w-100">Restore Applied Wallet Balance</button>
                            </form>
                        </div>
                    </div>
                @endif

                @if($payment->isCaptured() && $payment->refundableAmount() > 0)
                    <div class="card">
                        <div class="card-header">Initiate Refund ({{ strtoupper(config('services.razorpay.mode', 'sandbox')) }} Mode)</div>
                        <div class="card-body">
                            <form action="{{ route('admin.payments.refund', $payment) }}" method="POST">
                                @csrf
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Refund Amount (₹ max {{ number_format($payment->refundableAmount(), 2) }})</label>
                                    <input type="number" name="amount" step="0.01" min="0.01" max="{{ $payment->refundableAmount() }}"
                                           value="{{ $payment->refundableAmount() }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Reason <span class="text-danger">*</span></label>
                                    <input type="text" name="reason" class="form-control form-control-sm" placeholder="Customer requested cancellation..." required>
                                </div>
                                <div class="form-check mb-3">
                                    <input type="checkbox" class="form-check-input" name="restore_wallet" id="restore_wallet" value="1" checked>
                                    <label class="form-check-label small" for="restore_wallet">Restore applied wallet balance on full refund</label>
                                </div>
                                <button type="submit" class="btn btn-danger btn-sm w-100">Process Refund via Razorpay</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endcan
        </div>
    </div>
@endsection
