@php
    $navCategories = $categories ?? \App\Models\Category::active()
        ->parents()
        ->orderBy('sort_order')
        ->orderBy('name')
        ->limit(8)
        ->get(['id', 'name', 'slug']);
    $activeCity = auth('web')->user()?->default_city ?: (request('city') ?: 'Hyderabad');
@endphp
<nav class="navbar navbar-expand-lg maarto-navbar maarto-navbar--green">
    <div class="container maarto-container">
        <a href="{{ route('home') }}" class="maarto-brand-link maarto-brand-plate d-inline-flex align-items-center text-decoration-none flex-shrink-0" aria-label="Maarto Home">
            <x-maarto-logo variant="wordmark" size="sm" />
        </a>

        <div class="d-flex align-items-center gap-2 d-lg-none">
            <a href="{{ route('cart.index') }}" class="maarto-nav-icon-btn" aria-label="Shopping Cart">
                <i class="fa-solid fa-cart-shopping"></i>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNavbar" aria-controls="publicNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <i class="fa-solid fa-bars"></i>
            </button>
        </div>

        <div class="collapse navbar-collapse" id="publicNavbar">
            <ul class="navbar-nav me-lg-2 ms-lg-3 mb-2 mb-lg-0 gap-lg-1 align-items-lg-center">
                <li class="nav-item dropdown">
                    <a href="{{ route('browse', ['type' => 'products']) }}"
                       class="maarto-nav-link dropdown-toggle {{ request()->routeIs('categories.*') ? 'active' : '' }}"
                       role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        Categories
                    </a>
                    <ul class="dropdown-menu shadow-sm border-0 rounded-3 py-2">
                        <li><a class="dropdown-item fw-semibold" href="{{ route('browse', ['type' => 'products']) }}"><i class="fa-solid fa-box-open me-2 text-maarto-orange"></i>All Products</a></li>
                        <li><a class="dropdown-item fw-semibold" href="{{ route('browse', ['type' => 'services']) }}"><i class="fa-solid fa-screwdriver-wrench me-2 text-maarto-green"></i>All Services</a></li>
                        @if($navCategories->isNotEmpty())
                            <li><hr class="dropdown-divider"></li>
                            @foreach($navCategories as $navCat)
                                <li><a class="dropdown-item" href="{{ route('categories.show', $navCat->slug) }}">{{ $navCat->name }}</a></li>
                            @endforeach
                        @endif
                    </ul>
                </li>
                <li class="nav-item">
                    <a href="{{ route('browse', ['type' => 'services']) }}" class="maarto-nav-link {{ request()->routeIs('browse') && request('type') === 'services' ? 'active' : '' }}">Services</a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('events.landing') }}" class="maarto-nav-link {{ request()->routeIs('events.landing') || request()->routeIs('events.category') ? 'active' : '' }}">Events</a>
                </li>
            </ul>

            <form action="{{ route('search') }}" method="GET" class="position-relative mx-lg-2 my-2 my-lg-0 flex-grow-1 maarto-header-search-form" autocomplete="off">
                <div class="input-group input-group-sm maarto-search-group align-items-center">
                    <span class="input-group-text ps-3"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" name="q" id="globalSearchInput" value="{{ request('q') }}"
                           class="form-control" placeholder="Search products, services, categories..."
                           data-autocomplete-url="{{ route('search.autocomplete') }}">
                    <button type="submit" class="btn btn-sm maarto-search-btn" aria-label="Search">
                        <i class="fa-solid fa-arrow-right"></i>
                    </button>
                </div>
                <div id="globalSearchResults" class="dropdown-menu w-100 shadow-sm mt-1"></div>
            </form>

            <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-2 mt-2 mt-lg-0">
                <a href="{{ auth('web')->check() ? route('addresses.index') : route('browse', ['city' => $activeCity]) }}"
                   class="maarto-nav-location d-inline-flex align-items-center gap-1 text-decoration-none"
                   title="Service location">
                    <i class="fa-solid fa-location-dot"></i>
                    <span>{{ \Illuminate\Support\Str::limit($activeCity, 12) }}</span>
                </a>

                <a href="{{ route('cart.index') }}" class="maarto-nav-link d-none d-lg-inline-flex align-items-center gap-1 px-2 {{ request()->routeIs('cart.*') ? 'active' : '' }}" aria-label="Shopping Cart">
                    <i class="fa-solid fa-cart-shopping"></i>
                    <span>Cart</span>
                </a>

                @auth('web')
                    <div class="dropdown">
                        <button class="btn maarto-nav-btn-outline btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fa-regular fa-user me-1"></i>{{ \Illuminate\Support\Str::limit(auth('web')->user()->name, 12) }}
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3">
                            <li><a class="dropdown-item" href="{{ route('dashboard') }}"><i class="fa-solid fa-house me-2 text-maarto-orange"></i>Dashboard</a></li>
                            <li><a class="dropdown-item" href="{{ route('orders.index') }}"><i class="fa-solid fa-box-open me-2 text-maarto-orange"></i>My Orders</a></li>
                            <li><a class="dropdown-item" href="{{ route('bookings.index') }}"><i class="fa-solid fa-calendar-check me-2 text-maarto-orange"></i>My Bookings</a></li>
                            <li><a class="dropdown-item" href="{{ route('events.index') }}"><i class="fa-solid fa-champagne-glasses me-2 text-maarto-orange"></i>My Events</a></li>
                            <li><a class="dropdown-item" href="{{ route('wallet.index') }}"><i class="fa-solid fa-wallet me-2 text-maarto-orange"></i>Wallet &amp; Referrals</a></li>
                            <li><a class="dropdown-item" href="{{ route('notifications.index') }}"><i class="fa-regular fa-bell me-2 text-maarto-orange"></i>Notifications</a></li>
                            <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="fa-regular fa-id-badge me-2 text-maarto-orange"></i>My Profile</a></li>
                            <li><a class="dropdown-item" href="{{ route('account.settings') }}"><i class="fa-solid fa-sliders me-2 text-maarto-orange"></i>Account Settings</a></li>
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
                    <a href="{{ route('login') }}" class="btn maarto-nav-btn-outline btn-sm">Login</a>
                    <a href="{{ route('register') }}" class="btn btn-maarto-primary btn-sm px-3">Register</a>
                @endauth
            </div>
        </div>
    </div>
</nav>
