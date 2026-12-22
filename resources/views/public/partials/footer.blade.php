<footer class="maarto-footer maarto-footer--green">
    <div class="container maarto-container">
        <div class="row g-4">
            <div class="col-12 col-lg-4">
                <a href="{{ route('home') }}" class="maarto-footer-brand-plate d-inline-flex align-items-center text-decoration-none mb-3" aria-label="Maarto Home">
                    <x-maarto-logo variant="tagline" size="md" />
                </a>
                <p class="small mb-0 maarto-footer-desc">
                    Book trusted home services, spare parts, event acts, and everyday home essentials across India.
                </p>
            </div>

            <div class="col-6 col-md-4 col-lg-2">
                <div class="maarto-footer-heading">Explore</div>
                <ul class="list-unstyled mb-0">
                    <li><a href="{{ route('browse', ['type' => 'services']) }}" class="maarto-footer-link">Services</a></li>
                    <li><a href="{{ route('browse', ['type' => 'products']) }}" class="maarto-footer-link">Products</a></li>
                    <li><a href="{{ route('events.landing') }}" class="maarto-footer-link">Events</a></li>
                    <li><a href="{{ route('home') }}#how-it-works" class="maarto-footer-link">How It Works</a></li>
                </ul>
            </div>

            <div class="col-6 col-md-4 col-lg-3">
                <div class="maarto-footer-heading">Customer</div>
                <ul class="list-unstyled mb-0">
                    <li><a href="{{ route('login.otp') }}" class="maarto-footer-link">Mobile OTP Sign In</a></li>
                    <li><a href="{{ route('login') }}" class="maarto-footer-link">Customer Sign In</a></li>
                    <li><a href="{{ route('register') }}" class="maarto-footer-link">Create Account</a></li>
                    <li><a href="{{ route('cart.index') }}" class="maarto-footer-link">Shopping Cart</a></li>
                </ul>
            </div>

            <div class="col-12 col-md-4 col-lg-3">
                <div class="maarto-footer-heading">Account &amp; Help</div>
                <ul class="list-unstyled mb-0">
                    <li><a href="{{ route('orders.index') }}" class="maarto-footer-link">My Orders</a></li>
                    <li><a href="{{ route('bookings.index') }}" class="maarto-footer-link">My Bookings</a></li>
                    <li><a href="{{ route('addresses.index') }}" class="maarto-footer-link">Saved Addresses</a></li>
                    <li><a href="{{ route('support.index') }}" class="maarto-footer-link">Help &amp; Support</a></li>
                    <li><a href="{{ route('password.request') }}" class="maarto-footer-link">Reset Password</a></li>
                    <li><a href="{{ route('policies.privacy') }}" class="maarto-footer-link">Privacy Policy</a></li>
                    <li><a href="{{ route('policies.terms') }}" class="maarto-footer-link">Terms &amp; Conditions</a></li>
                    <li><a href="{{ route('policies.refund') }}" class="maarto-footer-link">Refund Policy</a></li>
                </ul>
            </div>
        </div>
    </div>

    <div class="maarto-footer-bottom-strip">
        <div class="container maarto-container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <div>&copy; {{ date('Y') }} {{ config('app.name', 'Maarto') }}. All rights reserved.</div>
            <div>Made for Indian homes</div>
        </div>
    </div>
</footer>
