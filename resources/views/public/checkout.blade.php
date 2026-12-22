@extends('layouts.public')

@section('title', 'Checkout — ' . config('app.name', 'Maarto'))

@section('content')
    <section class="maarto-section maarto-section--pale py-4">
        <div class="container maarto-container">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h1 class="h3 fw-bold mb-1">Checkout</h1>
                    <p class="text-muted small mb-0">Select your delivery address, apply eligible benefits, and choose a payment method.</p>
                </div>
                <a href="{{ route('cart.index') }}" class="btn btn-light border btn-pill-sm">
                    <i class="fa-solid fa-arrow-left me-1"></i>Back to Cart
                </a>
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

            <div class="row g-4 align-items-start">
                {{-- Left: Benefits (outside main order form) + Main Checkout Form --}}
                <div class="col-12 col-lg-8">
                    {{-- Benefits: Coupon, Referral, Wallet --}}
                    <div class="maarto-portal-card mb-4">
                        <h2 class="h5 fw-bold mb-3">Coupons, Referral &amp; Wallet Benefits</h2>

                        {{-- Coupon Form --}}
                        <div class="mb-3 pb-3 border-bottom">
                            <label class="form-label small fw-semibold">Promo / Coupon Code</label>
                            @if($pricing['applied_coupon'])
                                <div class="d-flex justify-content-between align-items-center p-2 px-3 rounded-3" style="background-color: var(--maarto-pale);">
                                    <span class="small fw-semibold" style="color: var(--maarto-brand);">
                                        <i class="fa-solid fa-tag me-1"></i>{{ $pricing['applied_coupon']->code }} applied (-₹{{ number_format($pricing['coupon_discount'], 2) }})
                                    </span>
                                    <form action="{{ route('checkout.preferences') }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="coupon_action" value="remove">
                                        <button type="submit" class="btn btn-link btn-sm text-danger p-0 text-decoration-none">Remove</button>
                                    </form>
                                </div>
                            @else
                                <form action="{{ route('checkout.preferences') }}" method="POST" class="input-group input-group-sm" style="max-width: 380px;">
                                    @csrf
                                    <input type="hidden" name="coupon_action" value="apply">
                                    <input type="text" name="coupon_code" class="form-control @error('coupon_code') is-invalid @enderror" placeholder="Enter coupon code" value="{{ old('coupon_code') }}">
                                    <button type="submit" class="btn btn-brand-teal">Apply Coupon</button>
                                </form>
                                @error('coupon_code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @endif
                        </div>

                        {{-- Referral & Wallet Toggles --}}
                        <form action="{{ route('checkout.preferences') }}" method="POST" class="d-grid gap-3">
                            @csrf
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold small">Apply Maarto Wallet Balance</div>
                                    <div class="small text-muted">Available balance: <strong>₹{{ number_format($pricing['wallet_balance'], 2) }}</strong></div>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" name="apply_wallet" id="prefApplyWallet" value="1"
                                           @checked($cart->apply_wallet) @disabled(! $pricing['wallet_enabled'] || $pricing['wallet_balance'] <= 0)>
                                </div>
                            </div>

                            @if($pricing['eligible_referral'])
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="fw-semibold small">Apply Eligible Referral Benefit</div>
                                        <div class="small text-muted">
                                            @if($pricing['potential_referral_discount'] > 0)
                                                Save <strong>₹{{ number_format($pricing['potential_referral_discount'], 2) }}</strong> on this order
                                            @else
                                                Requires minimum order of ₹{{ number_format($pricing['referral_min_order'], 2) }}
                                            @endif
                                        </div>
                                    </div>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" name="apply_referral" id="prefApplyReferral" value="1"
                                               @checked($cart->apply_referral) @disabled($pricing['potential_referral_discount'] <= 0)>
                                    </div>
                                </div>
                            @endif

                            <div>
                                <button type="submit" class="btn btn-outline-secondary btn-pill-sm">
                                    <i class="fa-solid fa-rotate me-1"></i>Recalculate Benefits
                                </button>
                            </div>
                        </form>
                    </div>

                    {{-- Main Order Form --}}
                    <form action="{{ route('checkout.store') }}" method="POST" id="mainCheckoutForm">
                        @csrf
                        <input type="hidden" name="apply_wallet" value="{{ $cart->apply_wallet ? '1' : '0' }}">
                        <input type="hidden" name="apply_referral" value="{{ $cart->apply_referral ? '1' : '0' }}">

                        <div class="maarto-portal-card mb-4">
                            <h2 class="h5 fw-bold mb-3">1. Delivery Address</h2>
                            <x-address-selector :addresses="$addresses" :customer="$customer" />
                            @error('address_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="maarto-portal-card">
                            <h2 class="h5 fw-bold mb-3">2. Payment Method</h2>
                            <div class="d-grid gap-2">
                                @if($pricing['payment_options']['cod'])
                                    <label class="border rounded-4 p-3 d-flex align-items-center gap-3 bg-white" style="cursor: pointer;">
                                        <input type="radio" name="payment_method" value="cod" class="form-check-input mt-0" @checked(old('payment_method', 'cod') === 'cod') required>
                                        <div>
                                            <div class="fw-semibold small">Cash on Delivery (COD)</div>
                                            <div class="small text-muted">
                                                @if($pricing['wallet_applied'] > 0)
                                                    Pay ₹{{ number_format($pricing['payable_amount'], 2) }} on delivery after ₹{{ number_format($pricing['wallet_applied'], 2) }} wallet deduction.
                                                @else
                                                    Pay ₹{{ number_format($pricing['payable_amount'], 2) }} via cash or UPI upon delivery.
                                                @endif
                                            </div>
                                        </div>
                                    </label>
                                @endif

                                @if($pricing['payment_options']['wallet'])
                                    <label class="border rounded-4 p-3 d-flex align-items-center gap-3 bg-white" style="cursor: pointer;">
                                        <input type="radio" name="payment_method" value="wallet" class="form-check-input mt-0" @checked(old('payment_method') === 'wallet')>
                                        <div>
                                            <div class="fw-semibold small">Pay Fully via Maarto Wallet</div>
                                            <div class="small text-muted">Deduct ₹{{ number_format($pricing['total_amount'], 2) }} from your wallet balance (₹{{ number_format($pricing['wallet_balance'], 2) }}).</div>
                                        </div>
                                    </label>
                                @endif

                                @if($pricing['payment_options']['razorpay'])
                                    <label class="border rounded-4 p-3 d-flex align-items-center gap-3 bg-white" style="cursor: pointer;">
                                        <input type="radio" name="payment_method" value="razorpay" class="form-check-input mt-0" @checked(old('payment_method') === 'razorpay')>
                                        <div>
                                            <div class="fw-semibold small">Razorpay Online Payment</div>
                                            <div class="small text-muted">Pay ₹{{ number_format($pricing['payable_amount'], 2) }} securely via Card, UPI, or Netbanking.</div>
                                        </div>
                                    </label>
                                @endif
                            </div>
                            @error('payment_method')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </form>
                </div>

                {{-- Right: Order Summary --}}
                <div class="col-12 col-lg-4">
                    <div class="maarto-portal-card">
                        <h2 class="h5 fw-bold mb-3">Order Summary</h2>

                        <div class="d-grid gap-2 mb-3 pb-3 border-bottom">
                            @foreach($cart->items as $item)
                                @php $bd = $pricing['item_breakdowns'][$item->id] ?? null; @endphp
                                <div class="d-flex justify-content-between small">
                                    <span class="text-muted">{{ $item->product?->title }} &times; {{ $item->quantity }}</span>
                                    <span class="fw-semibold">₹{{ number_format($bd['line_total'] ?? 0, 2) }}</span>
                                </div>
                            @endforeach
                        </div>

                        <div class="d-flex justify-content-between small mb-2">
                            <span class="text-muted">Product Subtotal</span>
                            <span>₹{{ number_format($pricing['subtotal'], 2) }}</span>
                        </div>
                        @if($pricing['item_savings'] > 0)
                            <div class="d-flex justify-content-between small mb-2 text-success">
                                <span>Product Discounts</span>
                                <span>-₹{{ number_format($pricing['item_savings'], 2) }}</span>
                            </div>
                        @endif
                        @if($pricing['coupon_discount'] > 0)
                            <div class="d-flex justify-content-between small mb-2 text-success">
                                <span>Coupon ({{ $pricing['applied_coupon']?->code }})</span>
                                <span>-₹{{ number_format($pricing['coupon_discount'], 2) }}</span>
                            </div>
                        @endif
                        @if($pricing['referral_discount'] > 0)
                            <div class="d-flex justify-content-between small mb-2 text-success">
                                <span>Referral Benefit</span>
                                <span>-₹{{ number_format($pricing['referral_discount'], 2) }}</span>
                            </div>
                        @endif
                        <div class="d-flex justify-content-between small mb-2">
                            <span class="text-muted">Tax (GST)</span>
                            <span>₹{{ number_format($pricing['tax_amount'], 2) }}</span>
                        </div>
                        <div class="d-flex justify-content-between small mb-2">
                            <span class="text-muted">Delivery Charge</span>
                            <span>{{ $pricing['delivery_charge'] > 0 ? '₹' . number_format($pricing['delivery_charge'], 2) : 'FREE' }}</span>
                        </div>
                        @if($pricing['other_charges'] > 0)
                            <div class="d-flex justify-content-between small mb-2">
                                <span class="text-muted">Handling Charge</span>
                                <span>₹{{ number_format($pricing['other_charges'], 2) }}</span>
                            </div>
                        @endif
                        @if($pricing['wallet_applied'] > 0)
                            <div class="d-flex justify-content-between small mb-2 text-success">
                                <span>Wallet Applied</span>
                                <span>-₹{{ number_format($pricing['wallet_applied'], 2) }}</span>
                            </div>
                        @endif

                        <hr>
                        <div class="d-flex justify-content-between fw-bold fs-5 mb-3">
                            <span>Final Payable</span>
                            <span style="color: var(--maarto-brand);">₹{{ number_format($pricing['payable_amount'], 2) }}</span>
                        </div>

                        <button type="submit" form="mainCheckoutForm" class="btn btn-main-yellow btn-pill w-100" {{ !empty($pricing['has_blocking_issues']) ? 'disabled' : '' }}>
                            <i class="fa-solid fa-check-circle me-1"></i>Place Order
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
