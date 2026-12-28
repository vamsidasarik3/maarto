@extends('layouts.customer')

@section('title', 'Account Settings')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <h1 class="h4 fw-bold mb-1">Account Settings</h1>
        <p class="small text-muted mb-0">Manage notification preferences, security shortcuts, and Maarto customer policies.</p>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-6">
            <div class="maarto-portal-card h-100 fade-up">
                <h2 class="h6 fw-bold mb-3">Notification Preferences</h2>
                <form action="{{ route('account.preferences') }}" method="POST">
                    @csrf
                    @method('PATCH')
                    <div class="d-grid gap-3 mb-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="prefOrders" name="orders" value="1" @checked($preferences['orders'] ?? true)>
                            <label class="form-check-label small fw-semibold" for="prefOrders">Order &amp; Shipment Updates</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="prefBookings" name="bookings" value="1" @checked($preferences['bookings'] ?? true)>
                            <label class="form-check-label small fw-semibold" for="prefBookings">Service Booking &amp; Technician Alerts</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="prefEvents" name="events" value="1" @checked($preferences['events'] ?? true)>
                            <label class="form-check-label small fw-semibold" for="prefEvents">Event Request Team Updates</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="prefPromotions" name="promotions" value="1" @checked($preferences['promotions'] ?? false)>
                            <label class="form-check-label small fw-semibold" for="prefPromotions">Promotional Offers &amp; Seasonal Discounts</label>
                        </div>
                        <hr class="my-1">
                        <div class="small text-muted fw-semibold">Delivery Channels <span class="fw-normal">(In-app transactional &amp; OTP alerts stay enabled)</span></div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="prefChannelSms" name="channel_sms" value="1" @checked($preferences['channel_sms'] ?? true)>
                            <label class="form-check-label small fw-semibold" for="prefChannelSms">SMS Notifications</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="prefChannelPush" name="channel_push" value="1" @checked($preferences['channel_push'] ?? true)>
                            <label class="form-check-label small fw-semibold" for="prefChannelPush">Push Notifications (App / Browser)</label>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-main-yellow btn-pill-sm">
                        <i class="fa-solid fa-floppy-disk me-1"></i>Save Preferences
                    </button>
                </form>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="maarto-portal-card h-100 fade-up d-flex flex-column justify-content-between">
                <div>
                    <h2 class="h6 fw-bold mb-2">Security &amp; Session</h2>
                    <p class="small text-muted mb-3">Your account is secured with Mobile Number + OTP verification. Sign out below to end your current session.</p>
                </div>
                <div class="pt-3 border-top">
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger btn-pill-sm">
                            <i class="fa-solid fa-right-from-bracket me-1"></i>Sign Out of Maarto
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="maarto-portal-card fade-up">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h6 fw-bold mb-0">Policies &amp; Legal Information</h2>
            <div class="d-flex flex-wrap gap-2 small">
                <a href="{{ route('policies.privacy') }}" class="text-decoration-none">Privacy Policy</a>
                <span class="text-muted">&middot;</span>
                <a href="{{ route('policies.terms') }}" class="text-decoration-none">Terms &amp; Conditions</a>
                <span class="text-muted">&middot;</span>
                <a href="{{ route('policies.refund') }}" class="text-decoration-none">Refund Policy</a>
            </div>
        </div>
        <div class="accordion accordion-flush" id="maartoPolicies">
            <div class="accordion-item">
                <h3 class="accordion-header">
                    <button class="accordion-button collapsed fw-semibold small" type="button" data-bs-toggle="collapse" data-bs-target="#policyPrivacy">
                        Privacy Policy
                    </button>
                </h3>
                <div id="policyPrivacy" class="accordion-collapse collapse" data-bs-parent="#maartoPolicies">
                    <div class="accordion-body small text-muted">
                        {{ $settings['privacy_policy'] ?? 'Maarto collects only the contact details, addresses, and booking data needed to fulfill verified home services and product orders. Personal details are never sold to third parties.' }}
                    </div>
                </div>
            </div>
            <div class="accordion-item">
                <h3 class="accordion-header">
                    <button class="accordion-button collapsed fw-semibold small" type="button" data-bs-toggle="collapse" data-bs-target="#policyTerms">
                        Terms and Conditions
                    </button>
                </h3>
                <div id="policyTerms" class="accordion-collapse collapse" data-bs-parent="#maartoPolicies">
                    <div class="accordion-body small text-muted">
                        {{ $settings['terms_conditions'] ?? 'Bookings and orders placed through Maarto are subject to technician slot availability, transparent upfront pricing, and customer verification PIN confirmation.' }}
                    </div>
                </div>
            </div>
            <div class="accordion-item">
                <h3 class="accordion-header">
                    <button class="accordion-button collapsed fw-semibold small" type="button" data-bs-toggle="collapse" data-bs-target="#policyRefund">
                        Refund Policy
                    </button>
                </h3>
                <div id="policyRefund" class="accordion-collapse collapse" data-bs-parent="#maartoPolicies">
                    <div class="accordion-body small text-muted">
                        {{ $settings['refund_policy'] ?? 'Eligible service cancellations and approved product returns may be refunded to the original payment method or issued as Maarto Wallet refund credits within 5-7 business days.' }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
