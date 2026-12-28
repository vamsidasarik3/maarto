@extends('layouts.customer')

@section('title', 'Order ' . $order->order_number)

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="small text-muted">Order Placed {{ $order->created_at?->format('d M Y, h:i A') }}</div>
                <h1 class="h4 fw-bold mb-0">{{ $order->order_number }}</h1>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if(in_array($order->status, ['pending', 'confirmed'], true))
                    <form action="{{ route('orders.cancel', $order) }}" method="POST" onsubmit="return confirm('Cancel this order?');">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger btn-pill-sm">
                            <i class="fa-solid fa-xmark me-1"></i>Cancel Order
                        </button>
                    </form>
                @endif
                <a href="{{ route('orders.invoice', $order) }}" class="btn btn-main-yellow btn-pill-sm" target="_blank">
                    <i class="fa-solid fa-file-invoice me-1"></i>View / Print Invoice
                </a>
                <a href="{{ route('orders.index') }}" class="btn btn-light border btn-pill-sm">
                    <i class="fa-solid fa-arrow-left me-1"></i>All Orders
                </a>
            </div>
        </div>
    </div>

    @php
        $orderStages = ['pending', 'confirmed', 'packed', 'shipped', 'delivered'];
        $stageLabels = ['Order Placed', 'Confirmed', 'Packed', 'Shipped', 'Delivered'];
        $idx = array_search($order->status, $orderStages, true);
    @endphp

    <div class="maarto-portal-card fade-up mb-4">
        <h2 class="h6 fw-bold mb-3">Delivery Status &amp; Shipment Tracking</h2>
        @if($idx !== false)
            <div class="maarto-stepper mb-3">
                @foreach($stageLabels as $stepIndex => $label)
                    <div class="maarto-step-item {{ $stepIndex < $idx ? 'is-done' : ($stepIndex === $idx ? 'is-current' : '') }}">
                        <div class="maarto-step-dot">
                            @if($stepIndex <= $idx)
                                <i class="fa-solid fa-check"></i>
                            @else
                                {{ $stepIndex + 1 }}
                            @endif
                        </div>
                        <div class="maarto-step-label">{{ $label }}</div>
                    </div>
                @endforeach
            </div>
        @else
            <span class="maarto-status-pill maarto-status-pill--danger">{{ str_replace('_', ' ', $order->status) }}</span>
        @endif

        @if($order->tracking_number)
            <div class="p-3 rounded-4 small" style="background-color: var(--maarto-pale);">
                <strong>Carrier:</strong> {{ $order->shipping_carrier ?: 'Maarto Logistics' }} &middot;
                <strong>Tracking Number:</strong> {{ $order->tracking_number }}
            </div>
        @endif
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-8">
            <div class="maarto-portal-card fade-up">
                <h2 class="h6 fw-bold mb-3">Ordered Items</h2>
                @forelse($order->items as $item)
                    <div class="d-flex justify-content-between align-items-center gap-3 py-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                        <div class="d-flex align-items-center gap-3">
                            <img src="{{ $item->image_url }}" alt="{{ $item->product_title }}"
                                 class="rounded-3 border object-fit-cover" style="width: 64px; height: 64px;">
                            <div>
                                <div class="fw-semibold">{{ $item->product_title }}</div>
                                <div class="small text-muted">
                                    Qty: {{ $item->quantity }} &times; &#8377;{{ number_format((float) $item->unit_price, 2) }}
                                    @if($item->variant) &middot; {{ $item->variant }} @endif
                                </div>
                            </div>
                        </div>
                        <div class="fw-bold">&#8377;{{ number_format((float) $item->line_total, 2) }}</div>
                    </div>
                @empty
                    <p class="small text-muted mb-0">Item summary unavailable.</p>
                @endforelse
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="maarto-portal-card fade-up mb-4">
                <h2 class="h6 fw-bold mb-3">Price Breakdown</h2>
                <div class="d-flex justify-content-between small mb-2">
                    <span class="text-muted">Subtotal</span>
                    <span>&#8377;{{ number_format((float) $order->subtotal, 2) }}</span>
                </div>
                @if((float) $order->discount_amount > 0)
                    <div class="d-flex justify-content-between small mb-2 text-success">
                        <span>Coupon Discount {{ $order->coupon_code ? '(' . $order->coupon_code . ')' : '' }}</span>
                        <span>-&#8377;{{ number_format((float) $order->discount_amount, 2) }}</span>
                    </div>
                @endif
                @if((float) $order->referral_discount > 0)
                    <div class="d-flex justify-content-between small mb-2 text-success">
                        <span>Referral Benefit</span>
                        <span>-&#8377;{{ number_format((float) $order->referral_discount, 2) }}</span>
                    </div>
                @endif
                <div class="d-flex justify-content-between small mb-2">
                    <span class="text-muted">Taxes (GST)</span>
                    <span>&#8377;{{ number_format((float) $order->tax_amount, 2) }}</span>
                </div>
                <div class="d-flex justify-content-between small mb-2">
                    <span class="text-muted">Delivery</span>
                    <span>{{ (float) $order->delivery_charge > 0 ? '₹' . number_format((float) $order->delivery_charge, 2) : 'FREE' }}</span>
                </div>
                @if((float) $order->other_charges > 0)
                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-muted">Other Charges</span>
                        <span>&#8377;{{ number_format((float) $order->other_charges, 2) }}</span>
                    </div>
                @endif
                @if((float) $order->wallet_applied > 0)
                    <div class="d-flex justify-content-between small mb-2 text-success">
                        <span>Wallet Applied</span>
                        <span>-&#8377;{{ number_format((float) $order->wallet_applied, 2) }}</span>
                    </div>
                @endif
                <div class="d-flex justify-content-between fw-bold border-top pt-2 mb-2">
                    <span>Total Order Value</span>
                    <span>&#8377;{{ number_format((float) $order->total_amount, 2) }}</span>
                </div>
                <div class="d-flex justify-content-between small fw-semibold mb-2">
                    <span>Net Payable ({{ strtoupper($order->payment_method ?? 'cod') }})</span>
                    <span>&#8377;{{ number_format((float) $order->payable_amount, 2) }}</span>
                </div>
                <div class="small text-muted">
                    Payment Status: <strong class="text-capitalize text-dark">{{ str_replace('_', ' ', $order->payment_status) }}</strong>
                </div>
            </div>

            @php
                $orderRefunds = $order->payments->flatMap->refunds;
            @endphp
            @if($orderRefunds->isNotEmpty())
                <div class="maarto-portal-card fade-up mb-4">
                    <h2 class="h6 fw-bold mb-2">Refund Status</h2>
                    @foreach($orderRefunds as $ref)
                        <div class="d-flex justify-content-between align-items-center small py-1 {{ !$loop->last ? 'border-bottom' : '' }}">
                            <div>
                                <div class="fw-semibold font-monospace">{{ $ref->gateway_refund_id }}</div>
                                @if((float) $ref->wallet_restored > 0)
                                    <div class="text-success">Wallet restored: &#8377;{{ number_format((float) $ref->wallet_restored, 2) }}</div>
                                @endif
                            </div>
                            <div class="text-end">
                                <div class="fw-bold">&#8377;{{ number_format((float) $ref->amount, 2) }}</div>
                                <span class="badge text-bg-light border text-capitalize">{{ $ref->status }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if(!empty($order->address_snapshot) || $order->address)
                <div class="maarto-portal-card fade-up">
                    <h2 class="h6 fw-bold mb-2">Delivery Address</h2>
                    <div class="small fw-semibold">
                        {{ $order->address_snapshot['recipient_name'] ?? $order->address?->recipient_name }}
                        ({{ $order->address_snapshot['label'] ?? $order->address?->label }})
                    </div>
                    <div class="small text-muted">{{ $order->address_snapshot['formatted_address'] ?? $order->address?->formatted_address }}</div>
                    <div class="small text-muted mt-1">{{ $order->address_snapshot['phone'] ?? $order->address?->phone }}</div>
                </div>
            @endif
        </div>
    </div>
@endsection
