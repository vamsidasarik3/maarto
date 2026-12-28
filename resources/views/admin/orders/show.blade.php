@extends('layouts.admin')

@section('title', 'Order ' . $order->order_number)

@section('content')
    <x-admin.page-title :title="'Order ' . $order->order_number" subtitle="Order items, pricing breakdown, delivery snapshot, and fulfillment status.">
        <x-slot:actions>
            <a href="{{ route('admin.orders.index') }}" class="btn btn-light border btn-sm">Back to Orders</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-4">
        <div class="col-12 col-lg-7">
            <div class="card mb-4">
                <div class="card-header">Items &amp; Financial Breakdown</div>
                <div class="card-body">
                    @foreach($order->items as $item)
                        <div class="d-flex justify-content-between py-2 border-bottom small">
                            <span>{{ $item->product_title }} &times; {{ $item->quantity }}</span>
                            <span class="fw-semibold">₹{{ number_format((float) $item->line_total, 2) }}</span>
                        </div>
                    @endforeach

                    <dl class="row small mt-3 mb-0">
                        <dt class="col-6 text-muted">Subtotal</dt>
                        <dd class="col-6 text-end">₹{{ number_format((float) $order->subtotal, 2) }}</dd>
                        <dt class="col-6 text-muted">Coupon Discount</dt>
                        <dd class="col-6 text-end">-₹{{ number_format((float) $order->discount_amount, 2) }}</dd>
                        <dt class="col-6 text-muted">Referral Benefit</dt>
                        <dd class="col-6 text-end">-₹{{ number_format((float) $order->referral_discount, 2) }}</dd>
                        <dt class="col-6 text-muted">Tax (GST)</dt>
                        <dd class="col-6 text-end">₹{{ number_format((float) $order->tax_amount, 2) }}</dd>
                        <dt class="col-6 text-muted">Delivery</dt>
                        <dd class="col-6 text-end">₹{{ number_format((float) $order->delivery_charge, 2) }}</dd>
                        <dt class="col-6 text-muted">Wallet Applied ({{ $order->wallet_status }})</dt>
                        <dd class="col-6 text-end">-₹{{ number_format((float) $order->wallet_applied, 2) }}</dd>
                        <dt class="col-6 fw-bold">Total Order Value</dt>
                        <dd class="col-6 text-end fw-bold">₹{{ number_format((float) $order->total_amount, 2) }}</dd>
                        <dt class="col-6 fw-bold">Net Payable ({{ strtoupper($order->payment_method ?? 'cod') }})</dt>
                        <dd class="col-6 text-end fw-bold mb-0">₹{{ number_format((float) $order->payable_amount, 2) }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card mb-4">
                <div class="card-header">Update Fulfillment</div>
                <div class="card-body">
                    <form action="{{ route('admin.orders.status', $order) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Order Status</label>
                            <select name="status" class="form-select form-select-sm">
                                @foreach(['pending', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'] as $st)
                                    <option value="{{ $st }}" @selected($order->status === $st)>{{ ucfirst($st) }}</option>
                                @endforeach
                            </select>
                        </div>
                        @php $paymentManagedByLedger = in_array($order->payment_method, ['razorpay', 'wallet'], true); @endphp
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Payment Status</label>
                            @if($paymentManagedByLedger)
                                <input type="hidden" name="payment_status" value="{{ $order->payment_status }}">
                                <div class="form-control form-control-sm bg-light text-capitalize">{{ str_replace('_', ' ', $order->payment_status) }}</div>
                                <div class="form-text small">
                                    Managed by {{ strtoupper($order->payment_method) }} ledger.
                                    @if($order->payment_method === 'razorpay')
                                        <a href="{{ route('admin.payments.index', ['search' => $order->order_number]) }}">Open Payments</a> to reconcile or refund.
                                    @endif
                                </div>
                            @else
                                <select name="payment_status" class="form-select form-select-sm">
                                    @foreach(['pending', 'paid', 'failed'] as $ps)
                                        <option value="{{ $ps }}" @selected($order->payment_status === $ps)>{{ ucfirst($ps) }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Carrier</label>
                            <input type="text" name="shipping_carrier" value="{{ $order->shipping_carrier }}" class="form-control form-control-sm">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Tracking Number</label>
                            <input type="text" name="tracking_number" value="{{ $order->tracking_number }}" class="form-control form-control-sm">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100">Save Update</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
