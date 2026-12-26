@extends('layouts.public')

@section('title', 'Complete Payment — ' . $order->order_number)

@section('content')
    <section class="maarto-section maarto-section--pale py-5">
        <div class="container maarto-container">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-7">
                    @include('admin.partials.flash-messages')

                    <div id="rzpStatusBanner" class="alert d-none rounded-4 small mb-3"></div>

                    <div class="maarto-portal-card p-4 p-md-5">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-3 pb-3 border-bottom">
                            <div>
                                <span class="badge rounded-pill mb-2" style="background-color: rgba(248,207,69,0.28); color: var(--maarto-dark-text);">
                                    Razorpay {{ strtoupper(config('services.razorpay.mode', 'sandbox')) }} Mode
                                </span>
                                <h1 class="h4 fw-bold mb-0">Order {{ $order->order_number }}</h1>
                            </div>
                            <div class="text-end">
                                <div class="small text-muted">Payable Amount</div>
                                <div class="h3 fw-bold mb-0" style="color: var(--maarto-brand);">₹{{ number_format((float) $order->payable_amount, 2) }}</div>
                            </div>
                        </div>

                        <dl class="row small mb-4">
                            <dt class="col-sm-4 text-muted">Customer Name</dt>
                            <dd class="col-sm-8 fw-semibold">{{ $customer->name }}</dd>

                            <dt class="col-sm-4 text-muted">Email</dt>
                            <dd class="col-sm-8">{{ $customer->email ?: 'Not provided' }}</dd>

                            <dt class="col-sm-4 text-muted">Mobile</dt>
                            <dd class="col-sm-8">{{ $customer->phone ?: 'Not provided' }}</dd>

                            @if((float) $order->wallet_applied > 0)
                                <dt class="col-sm-4 text-muted">Wallet Reserved</dt>
                                <dd class="col-sm-8 text-success fw-semibold">₹{{ number_format((float) $order->wallet_applied, 2) }}</dd>
                            @endif
                        </dl>

                        @if($configError)
                            <div class="alert alert-warning small rounded-4 mb-4">
                                <i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $configError }}
                            </div>
                        @elseif($payment && $publicKeyId)
                            <div class="d-grid gap-2 mb-3">
                                <button type="button" id="payWithRazorpayBtn" class="btn btn-main-yellow btn-pill">
                                    <i class="fa-solid fa-shield-halved me-2"></i>Pay ₹{{ number_format((float) $order->payable_amount, 2) }} with Razorpay
                                </button>
                            </div>
                        @endif

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-3 border-top">
                            <form action="{{ route('payments.razorpay.reconcile', $order) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-outline-secondary btn-pill-sm">
                                    <i class="fa-solid fa-rotate me-1"></i>Check Payment Status
                                </button>
                            </form>
                            <a href="{{ route('orders.show', $order) }}" class="btn btn-light border btn-pill-sm">View Order Details</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@if($payment && $publicKeyId && ! $configError)
    @push('scripts')
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
    $(function () {
        const $banner = $('#rzpStatusBanner');
        const showBanner = function (cls, text) {
            $banner.removeClass('d-none alert-info alert-danger alert-warning alert-success').addClass(cls).text(text);
        };

        const options = {
            key: @json($publicKeyId),
            amount: {{ (int) $payment->amount_paise }},
            currency: 'INR',
            name: @json(config('app.name', 'Maarto')),
            description: 'Order {{ $order->order_number }}',
            order_id: @json($payment->gateway_order_id),
            prefill: {
                name: @json($customer->name),
                email: @json($customer->email ?? ''),
                contact: @json($customer->phone ?? '')
            },
            theme: { color: '#FB7F2D' },
            handler: function (response) {
                showBanner('alert-info', 'Verifying payment signature with server...');
                $.ajax({
                    url: @json(route('payments.razorpay.verify', $order)),
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    data: {
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        razorpay_order_id: response.razorpay_order_id,
                        razorpay_payment_id: response.razorpay_payment_id,
                        razorpay_signature: response.razorpay_signature
                    }
                }).done(function (res) {
                    if (res && res.redirect) {
                        window.location.href = res.redirect;
                    }
                }).fail(function (xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Payment verification failed. Please click Check Payment Status or retry.';
                    showBanner('alert-danger', msg);
                });
            },
            modal: {
                ondismiss: function () {
                    showBanner('alert-warning', 'Payment window closed. Your order is still pending — click Pay with Razorpay to retry.');
                }
            }
        };

        const rzp = new Razorpay(options);
        rzp.on('payment.failed', function (response) {
            const desc = (response.error && response.error.description) || 'Payment failed at Razorpay.';
            showBanner('alert-danger', desc + ' You can retry below.');
            $.post(@json(route('payments.razorpay.fail', $order)), {
                _token: $('meta[name="csrf-token"]').attr('content'),
                razorpay_order_id: @json($payment->gateway_order_id),
                reason: desc
            });
        });

        $('#payWithRazorpayBtn').on('click', function () {
            rzp.open();
        });
    });
    </script>
    @endpush
@endif
