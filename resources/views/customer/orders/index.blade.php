@extends('layouts.customer')

@section('title', 'My Orders')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h1 class="h4 fw-bold mb-1">My Orders</h1>
                <p class="small text-muted mb-0">Track shipments, view itemized order details, and download invoices.</p>
            </div>
            <a href="{{ route('browse', ['type' => 'products']) }}" class="btn btn-main-yellow btn-pill-sm">
                <i class="fa-solid fa-bag-shopping me-1"></i>Shop Products
            </a>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
            @foreach(['all' => 'All', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'] as $key => $label)
                <a href="{{ route('orders.index', $key === 'all' ? [] : ['status' => $key]) }}"
                   class="btn btn-sm rounded-pill {{ $status === $key ? 'btn-brand-teal' : 'btn-light border' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </div>

    <div class="d-flex flex-column gap-3 stagger-children">
        @forelse($orders as $order)
            <div class="maarto-portal-card maarto-portal-card--hover min-w-0 overflow-hidden">
                <div class="d-flex flex-column flex-md-row justify-content-between gap-3 pb-3 border-bottom">
                    <div>
                        <div class="small text-muted">Order #<strong>{{ $order->order_number }}</strong> &middot; Placed {{ $order->created_at?->format('d M Y, h:i A') }}</div>
                        @if($order->tracking_number)
                            <div class="small mt-1">
                                <i class="fa-solid fa-truck-fast me-1" style="color: var(--maarto-brand);"></i>
                                {{ $order->shipping_carrier ?: 'Courier' }}: <strong>{{ $order->tracking_number }}</strong>
                            </div>
                        @endif
                    </div>
                    <div class="text-md-end">
                        <div class="d-flex flex-wrap gap-1 justify-content-md-end mb-1">
                            <span class="maarto-status-pill {{ $order->status === 'cancelled' ? 'maarto-status-pill--danger' : 'maarto-status-pill--teal' }}">
                                Delivery: {{ str_replace('_', ' ', $order->status) }}
                            </span>
                            <span class="maarto-status-pill maarto-status-pill--yellow">
                                Payment: {{ str_replace('_', ' ', $order->payment_status) }}
                            </span>
                        </div>
                        <div class="h5 fw-bold mb-0">&#8377;{{ number_format((float) $order->total_amount, 2) }}</div>
                    </div>
                </div>

                <div class="py-3 d-flex flex-column gap-2">
                    @forelse($order->items as $item)
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <img src="{{ $item->image_url }}" alt="{{ $item->product_title }}"
                                     class="rounded-3 border object-fit-cover flex-shrink-0" style="width: 56px; height: 56px;">
                                <div class="min-w-0">
                                    <div class="fw-semibold small text-truncate">{{ $item->product_title }}</div>
                                    <div class="small text-muted">
                                        Qty: {{ $item->quantity }}
                                        @if($item->variant) &middot; {{ $item->variant }} @endif
                                    </div>
                                </div>
                            </div>
                            <div class="small fw-semibold flex-shrink-0">&#8377;{{ number_format((float) $item->line_total, 2) }}</div>
                        </div>
                    @empty
                        <div class="small text-muted">Maarto Product Order ({{ $order->order_number }})</div>
                    @endforelse
                </div>

                <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                    <a href="{{ route('orders.show', $order) }}" class="btn btn-brand-teal btn-pill-sm">
                        <i class="fa-regular fa-eye me-1"></i>Order Details &amp; Tracking
                    </a>
                    <a href="{{ route('orders.invoice', $order) }}" class="btn btn-light border btn-pill-sm" target="_blank">
                        <i class="fa-solid fa-file-invoice me-1"></i>Invoice
                    </a>
                </div>
            </div>
        @empty
            <div class="maarto-portal-card text-center py-5 text-muted">
                <i class="fa-solid fa-box-open fs-2 mb-2 d-block opacity-50"></i>
                No product orders found.
                <div class="mt-3">
                    <a href="{{ route('browse', ['type' => 'products']) }}" class="btn btn-main-yellow btn-pill-sm">Browse Products</a>
                </div>
            </div>
        @endforelse
    </div>

    @if($orders->hasPages())
        <div class="mt-4">{{ $orders->links('pagination::bootstrap-5') }}</div>
    @endif
@endsection
