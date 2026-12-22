@extends('layouts.public')

@section('title', 'Shopping Cart — ' . config('app.name', 'Maarto'))

@section('content')
    <section class="maarto-section maarto-section--pale py-4">
        <div class="container maarto-container">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h1 class="h3 fw-bold mb-1">Your Shopping Cart</h1>
                    <p class="text-muted small mb-0">Review product quantities, taxes, delivery charges, and delivery address.</p>
                </div>
                @if($cart && $cart->items->isNotEmpty())
                    <form action="{{ route('cart.clear') }}" method="POST" onsubmit="return confirm('Clear all items from your cart?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-pill-sm">
                            <i class="fa-regular fa-trash-can me-1"></i>Clear Cart
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </section>

    <section class="maarto-section py-4">
        <div class="container maarto-container">
            @include('admin.partials.flash-messages')

            @if(!empty($pricing['warnings']))
                @foreach($pricing['warnings'] as $warn)
                    <div class="alert {{ in_array($warn['type'], ['unavailable', 'variant_unavailable', 'stock']) ? 'alert-danger' : 'alert-warning' }} small rounded-4 py-2 mb-2">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $warn['message'] }}
                    </div>
                @endforeach
            @endif

            @if(! $cart || $cart->items->isEmpty())
                <div class="maarto-portal-card text-center py-5">
                    <i class="fa-solid fa-cart-shopping fs-1 mb-3 d-block opacity-50" style="color: var(--maarto-brand);"></i>
                    <h2 class="h5 fw-bold mb-1">Your shopping cart is empty</h2>
                    <p class="small text-muted mb-4">Explore home care essentials and add products to see live GST and delivery calculations.</p>
                    <a href="{{ route('browse', ['type' => 'products']) }}" class="btn btn-main-yellow btn-pill">Browse Products</a>
                </div>
            @else
                <div class="row g-4 align-items-start">
                    {{-- Left: Cart Items --}}
                    <div class="col-12 col-lg-8">
                        <div class="maarto-portal-card p-0 overflow-hidden">
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Product</th>
                                            <th>Unit Price</th>
                                            <th>Quantity</th>
                                            <th>Subtotal</th>
                                            <th class="text-end">Remove</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($cart->items as $item)
                                            @php
                                                $bd = $pricing['item_breakdowns'][$item->id] ?? null;
                                                $available = $bd['available'] ?? false;
                                                $livePrice = $bd['live_unit_price'] ?? (float) $item->unit_price;
                                                $lineTotal = $bd['line_total'] ?? ($livePrice * $item->quantity);
                                            @endphp
                                            <tr class="{{ ! $available ? 'table-danger' : '' }}">
                                                <td>
                                                    <div class="d-flex align-items-center gap-3">
                                                        <img src="{{ $item->product?->image_url ?? asset('assets/images/placeholder-product.svg') }}"
                                                             alt="{{ $item->product?->title ?? 'Product' }}"
                                                             class="rounded-3 border object-fit-cover flex-shrink-0" style="width: 56px; height: 56px;">
                                                        <div>
                                                            @if($item->product && $available)
                                                                <a href="{{ route('products.show', $item->product->slug) }}" class="fw-semibold small text-dark text-decoration-none">
                                                                    {{ $item->product->title }}
                                                                </a>
                                                            @else
                                                                <div class="fw-semibold small">{{ $item->product?->title ?? 'Unavailable Product' }}</div>
                                                            @endif
                                                            @if($item->variant)
                                                                <div class="small text-muted">Variant: {{ $item->variant }}</div>
                                                            @endif
                                                            @if($item->product && $available)
                                                                <div class="small text-muted">Stock: {{ $item->product->stock_qty }} &middot; GST {{ number_format($bd['tax_rate'] ?? 18, 0) }}%</div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="small">
                                                    <div class="fw-semibold">₹{{ number_format($livePrice, 2) }}</div>
                                                    @if(!empty($bd['price_changed']))
                                                        <span class="badge bg-warning-subtle text-dark">Price updated</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <form action="{{ route('cart.update', $item) }}" method="POST" class="d-inline-flex gap-1 align-items-center">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="number" name="quantity" value="{{ $item->quantity }}" min="1" max="{{ max(1, (int) ($item->product?->stock_qty ?? 50)) }}" class="form-control form-control-sm" style="width: 68px;" {{ ! $available ? 'disabled' : '' }}>
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm" {{ ! $available ? 'disabled' : '' }}>Update</button>
                                                    </form>
                                                </td>
                                                <td class="fw-bold small">₹{{ number_format($lineTotal, 2) }}</td>
                                                <td class="text-end">
                                                    <form action="{{ route('cart.remove', $item) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill" title="Remove item">
                                                            <i class="fa-regular fa-trash-can"></i>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    {{-- Right: Price Breakdown, Coupon & Checkout --}}
                    <div class="col-12 col-lg-4">
                        <div class="maarto-portal-card mb-3">
                            <h2 class="h6 fw-bold mb-3">Coupon Code</h2>
                            @if($pricing['applied_coupon'])
                                <div class="d-flex justify-content-between align-items-center p-2 px-3 rounded-3 mb-0" style="background-color: var(--maarto-pale);">
                                    <span class="small fw-semibold" style="color: var(--maarto-brand);">
                                        <i class="fa-solid fa-tag me-1"></i>{{ $pricing['applied_coupon']->code }} applied
                                    </span>
                                    <form action="{{ route('cart.coupon.remove') }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-link btn-sm text-danger p-0 text-decoration-none">Remove</button>
                                    </form>
                                </div>
                            @else
                                <form action="{{ route('cart.coupon.apply') }}" method="POST" class="input-group input-group-sm">
                                    @csrf
                                    <input type="text" name="coupon_code" class="form-control @error('coupon_code') is-invalid @enderror" placeholder="Enter coupon code" value="{{ old('coupon_code') }}">
                                    <button type="submit" class="btn btn-brand-teal">Apply</button>
                                </form>
                                @error('coupon_code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @endif
                        </div>

                        <div class="maarto-portal-card">
                            <h2 class="h5 fw-bold mb-3">Price Summary</h2>

                            @if($pricing['amount_to_free_delivery'] > 0)
                                <div class="alert alert-info small py-2 px-3 rounded-3 mb-3">
                                    Add <strong>₹{{ number_format($pricing['amount_to_free_delivery'], 2) }}</strong> more for <strong>FREE delivery</strong>.
                                </div>
                            @elseif($pricing['subtotal'] > 0 && $pricing['delivery_charge'] == 0)
                                <div class="alert alert-success small py-2 px-3 rounded-3 mb-3">
                                    <i class="fa-solid fa-truck-fast me-1"></i>You unlocked <strong>FREE delivery</strong>!
                                </div>
                            @endif

                            <div class="d-flex justify-content-between small mb-2">
                                <span class="text-muted">Items Subtotal ({{ $cart->total_quantity }})</span>
                                <span>₹{{ number_format($pricing['subtotal'], 2) }}</span>
                            </div>
                            @if($pricing['item_savings'] > 0)
                                <div class="d-flex justify-content-between small mb-2 text-success">
                                    <span>Catalog Savings</span>
                                    <span>-₹{{ number_format($pricing['item_savings'], 2) }}</span>
                                </div>
                            @endif
                            @if($pricing['coupon_discount'] > 0)
                                <div class="d-flex justify-content-between small mb-2 text-success">
                                    <span>Coupon Discount</span>
                                    <span>-₹{{ number_format($pricing['coupon_discount'], 2) }}</span>
                                </div>
                            @endif
                            <div class="d-flex justify-content-between small mb-2">
                                <span class="text-muted">Taxable Amount</span>
                                <span>₹{{ number_format($pricing['taxable_amount'], 2) }}</span>
                            </div>
                            <div class="d-flex justify-content-between small mb-2">
                                <span class="text-muted">GST / Taxes</span>
                                <span>₹{{ number_format($pricing['tax_amount'], 2) }}</span>
                            </div>
                            <div class="d-flex justify-content-between small mb-2">
                                <span class="text-muted">Delivery Charge</span>
                                <span>{{ $pricing['delivery_charge'] > 0 ? '₹' . number_format($pricing['delivery_charge'], 2) : 'FREE' }}</span>
                            </div>
                            @if($pricing['other_charges'] > 0)
                                <div class="d-flex justify-content-between small mb-2">
                                    <span class="text-muted">Handling / Other Charges</span>
                                    <span>₹{{ number_format($pricing['other_charges'], 2) }}</span>
                                </div>
                            @endif

                            <hr>
                            <div class="d-flex justify-content-between fw-bold fs-5 mb-3">
                                <span>Final Payable</span>
                                <span style="color: var(--maarto-brand);">₹{{ number_format($pricing['total_amount'], 2) }}</span>
                            </div>

                            @auth('web')
                                <a href="{{ route('checkout.index') }}" class="btn btn-main-yellow btn-pill w-100 mb-2 {{ !empty($pricing['has_blocking_issues']) ? 'disabled' : '' }}">
                                    <i class="fa-solid fa-lock me-1"></i>Proceed to Checkout
                                </a>
                            @else
                                <a href="{{ route('login') }}" class="btn btn-main-yellow btn-pill w-100 mb-2">Sign In to Checkout</a>
                            @endauth

                            <a href="{{ route('browse', ['type' => 'products']) }}" class="btn btn-outline-secondary btn-pill-sm w-100">Continue Shopping</a>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </section>
@endsection
