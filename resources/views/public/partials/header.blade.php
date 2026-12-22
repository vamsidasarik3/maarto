<nav class="navbar navbar-expand-lg maarto-navbar">
    <div class="container maarto-container">
        <a href="{{ route('home') }}" class="maarto-brand-link d-inline-flex align-items-center text-decoration-none flex-shrink-0">
            <x-maarto-logo variant="light" size="md" />
        </a>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#publicNavbar" aria-controls="publicNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="publicNavbar">
            <form action="{{ route('search') }}" method="GET" class="position-relative mx-lg-3 my-2 my-lg-0 flex-grow-1" autocomplete="off">
                <div class="input-group input-group-sm maarto-search-group align-items-center">
                    <span class="input-group-text ps-3"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" name="q" id="globalSearchInput" value="{{ request('q') }}"
                           class="form-control" placeholder="Search services, products, brands..."
                           data-autocomplete-url="{{ route('search.autocomplete') }}">
                    <button type="submit" class="btn btn-sm maarto-search-btn" aria-label="Search">
                        <i class="fa-solid fa-arrow-right"></i>
                    </button>
                </div>
                <div id="globalSearchResults" class="dropdown-menu w-100 shadow-sm mt-1"></div>
            </form>

            <ul class="navbar-nav mb-2 mb-lg-0 gap-lg-1 align-items-lg-center">
                <li class="nav-item">
                    <a href="{{ route('browse', ['type' => 'services']) }}" class="maarto-nav-link {{ request()->routeIs('browse') && request('type') === 'services' ? 'active' : '' }}">Services</a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('browse', ['type' => 'products']) }}" class="maarto-nav-link {{ request()->routeIs('browse') && request('type') === 'products' ? 'active' : '' }}">Products</a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('events.landing') }}" class="maarto-nav-link {{ request()->routeIs('events.landing') || request()->routeIs('events.category') ? 'active' : '' }}">Events</a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('cart.index') }}" class="maarto-nav-link {{ request()->routeIs('cart.*') ? 'active' : '' }}">
                        <i class="fa-solid fa-cart-shopping me-1"></i>Cart
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('home') }}#how-it-works" class="maarto-nav-link">How It Works</a>
                </li>
            </ul>

            <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-2 mt-2 mt-lg-0">
                @auth('web')
                    <div class="dropdown">
                        <button class="btn btn-hero-outline btn-pill-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fa-regular fa-user me-1"></i>{{ \Illuminate\Support\Str::limit(auth('web')->user()->name, 14) }}
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><a class="dropdown-item" href="{{ route('dashboard') }}"><i class="fa-solid fa-house me-2" style="color: var(--maarto-brand);"></i>Dashboard</a></li>
                            <li><a class="dropdown-item" href="{{ route('orders.index') }}"><i class="fa-solid fa-box-open me-2" style="color: var(--maarto-brand);"></i>My Orders</a></li>
                            <li><a class="dropdown-item" href="{{ route('bookings.index') }}"><i class="fa-solid fa-calendar-check me-2" style="color: var(--maarto-brand);"></i>My Bookings</a></li>
                            <li><a class="dropdown-item" href="{{ route('events.index') }}"><i class="fa-solid fa-champagne-glasses me-2" style="color: var(--maarto-brand);"></i>My Events</a></li>
                            <li><a class="dropdown-item" href="{{ route('wallet.index') }}"><i class="fa-solid fa-wallet me-2" style="color: var(--maarto-brand);"></i>Wallet &amp; Referrals</a></li>
                            <li><a class="dropdown-item" href="{{ route('notifications.index') }}"><i class="fa-regular fa-bell me-2" style="color: var(--maarto-brand);"></i>Notifications</a></li>
                            <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="fa-regular fa-id-badge me-2" style="color: var(--maarto-brand);"></i>My Profile</a></li>
                            <li><a class="dropdown-item" href="{{ route('account.settings') }}"><i class="fa-solid fa-sliders me-2" style="color: var(--maarto-brand);"></i>Account Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('logout') }}" method="POST">
                                    @csrf
                                    <button type="submit" class="dropdown-item text-danger"><i class="fa-solid fa-right-from-bracket me-2"></i>Sign Out</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="btn btn-hero-outline btn-pill-sm">Sign In</a>
                    <a href="{{ route('login.otp') }}" class="btn btn-hero-outline btn-pill-sm">Mobile OTP</a>
                @endauth
            </div>
        </div>
    </div>
</nav>
