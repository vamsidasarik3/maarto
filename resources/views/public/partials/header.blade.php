@php
    $navCategories = $categories ?? \App\Models\Category::active()
        ->parents()
        ->orderBy('sort_order')
        ->orderBy('name')
        ->limit(8)
        ->get(['id', 'name', 'slug']);

    $headerUser = auth('web')->user();
    $savedCookieCity = request()->cookie('maarto_city');
    $activeCity = $headerUser?->default_city ?: (request('city') ?: ($savedCookieCity ?: 'Hyderabad'));
    $googleMapsKey = trim((string) config('services.google_maps.api_key', ''));

    $hasRealAvatar = false;
    $headerAvatarUrl = null;
    if ($headerUser) {
        if ($headerUser->profile_image && \Illuminate\Support\Facades\Storage::disk('public')->exists($headerUser->profile_image)) {
            $hasRealAvatar = true;
            $headerAvatarUrl = asset('storage/' . $headerUser->profile_image);
        } elseif (! empty($headerUser->avatar)) {
            $hasRealAvatar = true;
            $headerAvatarUrl = $headerUser->avatar;
        }
    }

    $popularCities = ['Hyderabad', 'Bengaluru', 'Mumbai', 'Delhi', 'Chennai', 'Pune', 'Kolkata', 'Ahmedabad'];

    $isCategoriesActive = request()->routeIs('categories.*');
    $isServicesActive = request()->routeIs('browse') && request('type') === 'services';
    $isProductsActive = request()->routeIs('browse') && request('type') === 'products';
    $isEventsActive = request()->routeIs('events.landing') || request()->routeIs('events.category');
@endphp

<header class="mh-header-wrap" data-maarto-header data-google-maps-key="{{ $googleMapsKey }}" data-default-city="{{ $activeCity }}">
    <nav class="navbar navbar-expand-lg mh-navbar" aria-label="Primary Navigation">
        <div class="container maarto-container mh-navbar-inner">
            {{-- Left: Official Maarto Brand Logo --}}
            <a href="{{ route('home') }}" class="mh-brand d-inline-flex align-items-center text-decoration-none flex-shrink-0" aria-label="Maarto Home">
                <x-maarto-logo variant="wordmark" size="sm" />
            </a>

            {{-- Center: Main Navigation Menu (Desktop) --}}
            <div class="d-none d-lg-flex align-items-center justify-content-center mh-nav-center">
                <ul class="mh-nav-list list-unstyled mb-0 d-flex align-items-center">
                    <li class="nav-item dropdown mh-nav-item">
                        <a href="{{ route('browse') }}"
                           class="mh-nav-link dropdown-toggle {{ $isCategoriesActive ? 'is-active' : '' }}"
                           role="button"
                           data-bs-toggle="dropdown"
                           aria-expanded="false">
                            Categories
                        </a>
                        <ul class="dropdown-menu mh-dropdown-menu border-0 shadow-lg">
                            <li>
                                <a class="dropdown-item mh-dropdown-item fw-semibold" href="{{ route('browse', ['type' => 'products']) }}">
                                    <i class="fa-solid fa-box-open me-2 text-maarto-orange"></i>All Products
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item mh-dropdown-item fw-semibold" href="{{ route('browse', ['type' => 'services']) }}">
                                    <i class="fa-solid fa-screwdriver-wrench me-2 text-maarto-green"></i>All Services
                                </a>
                            </li>
                            @if($navCategories->isNotEmpty())
                                <li><hr class="dropdown-divider my-1"></li>
                                @foreach($navCategories as $navCat)
                                    <li>
                                        <a class="dropdown-item mh-dropdown-item" href="{{ route('categories.show', $navCat->slug) }}">
                                            {{ $navCat->name }}
                                        </a>
                                    </li>
                                @endforeach
                            @endif
                        </ul>
                    </li>
                    <li class="nav-item mh-nav-item">
                        <a href="{{ route('browse', ['type' => 'services']) }}" class="mh-nav-link {{ $isServicesActive ? 'is-active' : '' }}">Services</a>
                    </li>
                    <li class="nav-item mh-nav-item">
                        <a href="{{ route('browse', ['type' => 'products']) }}" class="mh-nav-link {{ $isProductsActive ? 'is-active' : '' }}">Products</a>
                    </li>
                    <li class="nav-item mh-nav-item">
                        <a href="{{ route('events.landing') }}" class="mh-nav-link {{ $isEventsActive ? 'is-active' : '' }}">Events</a>
                    </li>
                </ul>
            </div>

            {{-- Right: Search Icon, Location Selector, Cart, Sign In / User Profile + Mobile Hamburger --}}
            <div class="d-flex align-items-center gap-1 gap-sm-2 mh-actions flex-shrink-0">
                {{-- Expandable Search Trigger --}}
                <button type="button"
                        class="mh-icon-btn"
                        id="mhSearchToggle"
                        data-mh-search-toggle
                        aria-label="Search Maarto"
                        aria-expanded="false"
                        aria-controls="mhSearchDrawer"
                        title="Search">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                </button>

                {{-- Location Selector Trigger --}}
                <div class="position-relative mh-location-wrap">
                    <button type="button"
                            class="mh-location-btn"
                            id="mhLocationToggle"
                            data-mh-location-toggle
                            aria-label="Select location"
                            aria-expanded="false"
                            aria-controls="mhLocationPopover"
                            title="Change location">
                        <i class="fa-solid fa-location-dot mh-location-pin" aria-hidden="true"></i>
                        <span class="mh-location-label d-none d-xl-inline" data-mh-city-label>{{ \Illuminate\Support\Str::limit($activeCity, 14) }}</span>
                        <span class="mh-location-label d-none d-md-inline d-xl-none" data-mh-city-label>{{ \Illuminate\Support\Str::limit($activeCity, 9) }}</span>
                        <i class="fa-solid fa-chevron-down mh-location-caret d-none d-md-inline" aria-hidden="true"></i>
                    </button>

                    {{-- Location Selection Popover --}}
                    <div class="mh-location-popover shadow-lg" id="mhLocationPopover" data-mh-location-popover role="dialog" aria-label="Select your location" hidden>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="mh-popover-title">Select Location</div>
                            <button type="button" class="mh-popover-close" data-mh-location-close aria-label="Close location selector">
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            </button>
                        </div>

                        <button type="button" class="mh-detect-btn w-100 mb-2" data-mh-detect-location>
                            <i class="fa-solid fa-location-crosshairs me-2" aria-hidden="true"></i>
                            <span>Detect Current Location</span>
                        </button>

                        <form class="mh-location-form mb-2" data-mh-location-form autocomplete="off">
                            <div class="mh-location-input-wrap">
                                <i class="fa-solid fa-magnifying-glass mh-location-input-icon" aria-hidden="true"></i>
                                <input type="text"
                                       class="form-control form-control-sm mh-location-input"
                                       id="mhLocationSearchInput"
                                       data-mh-location-input
                                       placeholder="{{ $googleMapsKey ? 'Search area, street or city...' : 'Search or type your city...' }}"
                                       autocomplete="off">
                            </div>
                            <div class="mh-location-status small mt-1" data-mh-location-status aria-live="polite"></div>
                            <div class="mh-city-chips mt-2" data-mh-city-list>
                                @foreach($popularCities as $cityOption)
                                    <button type="button"
                                            class="mh-city-chip {{ strcasecmp($activeCity, $cityOption) === 0 ? 'is-selected' : '' }}"
                                            data-mh-city-option="{{ $cityOption }}">
                                        {{ $cityOption }}
                                    </button>
                                @endforeach
                            </div>
                            <div class="d-flex align-items-center justify-content-between gap-2 mt-3 pt-2 border-top">
                                @auth('web')
                                    <a href="{{ route('addresses.index') }}" class="mh-saved-addr-link text-decoration-none">
                                        <i class="fa-regular fa-address-book me-1"></i>Saved Addresses
                                    </a>
                                @else
                                    <span class="small text-muted">Selected: <strong data-mh-city-preview>{{ $activeCity }}</strong></span>
                                @endauth
                                <button type="submit" class="btn btn-sm mh-location-save-btn">Save</button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Cart Icon --}}
                <a href="{{ route('cart.index') }}"
                   class="mh-icon-btn d-none d-sm-inline-flex {{ request()->routeIs('cart.*') ? 'is-active' : '' }}"
                   aria-label="Shopping Cart"
                   title="Cart">
                    <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                </a>

                {{-- Auth / Profile Section (NO separate Register button) --}}
                @auth('web')
                    <div class="dropdown">
                        <button class="mh-profile-btn dropdown-toggle"
                                type="button"
                                data-bs-toggle="dropdown"
                                aria-expanded="false"
                                aria-label="Account menu for {{ $headerUser->name }}">
                            @if($hasRealAvatar && $headerAvatarUrl)
                                <img src="{{ $headerAvatarUrl }}" alt="{{ $headerUser->name }}" class="mh-profile-avatar">
                            @else
                                <span class="mh-profile-initials">{{ $headerUser->initials }}</span>
                            @endif
                            <span class="d-none d-xl-inline mh-profile-name">{{ \Illuminate\Support\Str::limit($headerUser->name, 12) }}</span>
                            <i class="fa-solid fa-chevron-down mh-profile-caret d-none d-sm-inline" aria-hidden="true"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end mh-dropdown-menu mh-profile-menu border-0 shadow-lg">
                            <li class="px-3 py-2 border-bottom mb-1">
                                <div class="fw-bold text-dark small text-truncate">{{ $headerUser->name }}</div>
                                @if($headerUser->email)
                                    <div class="text-muted text-truncate" style="font-size: 0.74rem;">{{ $headerUser->email }}</div>
                                @endif
                            </li>
                            <li><a class="dropdown-item mh-dropdown-item" href="{{ route('profile.edit') }}"><i class="fa-regular fa-id-badge me-2 text-maarto-orange"></i>My Profile</a></li>
                            <li><a class="dropdown-item mh-dropdown-item" href="{{ route('orders.index') }}"><i class="fa-solid fa-box-open me-2 text-maarto-orange"></i>My Orders</a></li>
                            <li><a class="dropdown-item mh-dropdown-item" href="{{ route('bookings.index') }}"><i class="fa-solid fa-calendar-check me-2 text-maarto-green"></i>My Bookings</a></li>
                            <li><a class="dropdown-item mh-dropdown-item" href="{{ route('addresses.index') }}"><i class="fa-solid fa-location-dot me-2 text-maarto-orange"></i>My Addresses</a></li>
                            <li><a class="dropdown-item mh-dropdown-item" href="{{ route('account.settings') }}"><i class="fa-solid fa-sliders me-2 text-maarto-green"></i>Settings</a></li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <form action="{{ route('logout') }}" method="POST">
                                    @csrf
                                    <button type="submit" class="dropdown-item mh-dropdown-item text-danger">
                                        <i class="fa-solid fa-right-from-bracket me-2"></i>Logout
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="mh-signin-btn d-none d-sm-inline-flex align-items-center text-decoration-none">
                        <i class="fa-regular fa-user me-1" aria-hidden="true"></i>
                        <span>Sign In</span>
                    </a>
                    <a href="{{ route('login') }}" class="mh-icon-btn d-inline-flex d-sm-none" aria-label="Sign In" title="Sign In">
                        <i class="fa-regular fa-user" aria-hidden="true"></i>
                    </a>
                @endauth

                {{-- Mobile Hamburger Menu Toggle --}}
                <button class="mh-icon-btn mh-hamburger d-inline-flex d-lg-none"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#mhMobileMenu"
                        aria-controls="mhMobileMenu"
                        aria-expanded="false"
                        aria-label="Toggle navigation menu">
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        {{-- Smooth Expandable Search Drawer (Drops directly beneath centered header, matching reference) --}}
        <div class="mh-search-drawer" id="mhSearchDrawer" data-mh-search-drawer aria-hidden="true">
            <div class="mh-search-drawer-card shadow-lg">
                <form action="{{ route('search') }}" method="GET" class="mh-search-form" autocomplete="off">
                    <i class="fa-solid fa-magnifying-glass mh-search-form-icon" aria-hidden="true"></i>
                    <input type="text"
                           name="q"
                           id="globalSearchInput"
                           value="{{ request('q') }}"
                           class="mh-search-input"
                           placeholder="Search products, services and categories..."
                           aria-label="Search products, services and categories"
                           data-autocomplete-url="{{ route('search.autocomplete') }}">
                    <button type="submit" class="mh-search-submit" aria-label="Submit search">
                        Search
                    </button>
                    <button type="button" class="mh-search-close" data-mh-search-close aria-label="Close search">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </form>
                <div id="globalSearchResults" class="mh-search-results" role="listbox" aria-label="Search suggestions"></div>
            </div>
        </div>
    </nav>

    {{-- Mobile Collapsible Navigation Drawer --}}
    <div class="collapse d-lg-none mh-mobile-collapse" id="mhMobileMenu">
        <div class="mh-mobile-menu shadow-lg">
            <ul class="list-unstyled mb-0">
                <li>
                    <a href="{{ route('browse') }}" class="mh-mobile-link {{ $isCategoriesActive ? 'is-active' : '' }}">
                        <span><i class="fa-solid fa-grip me-2 text-maarto-orange"></i>Categories</span>
                        <i class="fa-solid fa-chevron-right mh-mobile-arrow"></i>
                    </a>
                </li>
                <li>
                    <a href="{{ route('browse', ['type' => 'services']) }}" class="mh-mobile-link {{ $isServicesActive ? 'is-active' : '' }}">
                        <span><i class="fa-solid fa-screwdriver-wrench me-2 text-maarto-green"></i>Services</span>
                        <i class="fa-solid fa-chevron-right mh-mobile-arrow"></i>
                    </a>
                </li>
                <li>
                    <a href="{{ route('browse', ['type' => 'products']) }}" class="mh-mobile-link {{ $isProductsActive ? 'is-active' : '' }}">
                        <span><i class="fa-solid fa-box-open me-2 text-maarto-orange"></i>Products</span>
                        <i class="fa-solid fa-chevron-right mh-mobile-arrow"></i>
                    </a>
                </li>
                <li>
                    <a href="{{ route('events.landing') }}" class="mh-mobile-link {{ $isEventsActive ? 'is-active' : '' }}">
                        <span><i class="fa-solid fa-champagne-glasses me-2 text-maarto-green"></i>Events</span>
                        <i class="fa-solid fa-chevron-right mh-mobile-arrow"></i>
                    </a>
                </li>
                <li>
                    <a href="{{ route('cart.index') }}" class="mh-mobile-link {{ request()->routeIs('cart.*') ? 'is-active' : '' }}">
                        <span><i class="fa-solid fa-cart-shopping me-2 text-maarto-orange"></i>Shopping Cart</span>
                        <i class="fa-solid fa-chevron-right mh-mobile-arrow"></i>
                    </a>
                </li>
            </ul>

            <div class="mh-mobile-footer pt-2 mt-2 border-top d-flex align-items-center justify-content-between gap-2">
                <button type="button" class="mh-mobile-loc-btn" data-mh-location-toggle-mobile>
                    <i class="fa-solid fa-location-dot text-maarto-orange me-1"></i>
                    <span data-mh-city-label>{{ \Illuminate\Support\Str::limit($activeCity, 18) }}</span>
                </button>
                @guest('web')
                    <a href="{{ route('login') }}" class="mh-signin-btn text-decoration-none">Sign In</a>
                @endguest
            </div>
        </div>
    </div>
</header>
