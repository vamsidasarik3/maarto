@php
    $navCategories = $categories ?? \App\Models\Category::active()
        ->parents()
        ->orderBy('sort_order')
        ->orderBy('name')
        ->limit(8)
        ->get(['id', 'name', 'slug']);

    $headerUser = auth('web')->user();
    $savedCookieCity = trim((string) request()->cookie('maarto_city', ''));
    $queryCity = trim((string) request('city', ''));
    $activeCity = trim((string) ($headerUser?->default_city ?: ($queryCity !== '' ? $queryCity : $savedCookieCity)));
    $hasSavedCity = $activeCity !== '';
    $displayCity = $hasSavedCity ? \Illuminate\Support\Str::limit($activeCity, 18) : 'Select Location';
    $googleMapsKey = trim((string) config('services.google_maps.api_key', ''));

    // Dynamic contact details from existing admin SettingsService
    $sitePhone = '';
    $siteEmail = '';
    try {
        $settingsService = app(\App\Services\Admin\SettingsService::class);
        $sitePhone = trim((string) $settingsService->get('support_phone', ''));
        $siteEmail = trim((string) $settingsService->get('support_email', ''));
    } catch (\Throwable $e) {
        $sitePhone = '';
        $siteEmail = '';
    }
    $sitePhoneHref = $sitePhone !== '' ? preg_replace('/[^0-9+]/', '', $sitePhone) : '';

    // Dynamic shopping cart count for both guests and authenticated customers
    $headerCartCount = 0;
    try {
        if (\Illuminate\Support\Facades\Schema::hasTable('carts') && \Illuminate\Support\Facades\Schema::hasTable('cart_items')) {
            $activeCart = null;
            if ($headerUser) {
                $activeCart = \App\Models\Cart::query()
                    ->where('user_id', $headerUser->id)
                    ->where('status', 'active')
                    ->first();
            } else {
                $sessionCartId = request()->hasSession() ? request()->session()->get(\App\Services\Commerce\CartService::SESSION_CART_KEY) : null;
                if ($sessionCartId) {
                    $activeCart = \App\Models\Cart::query()
                        ->where('id', $sessionCartId)
                        ->whereNull('user_id')
                        ->where('status', 'active')
                        ->first();
                }
                if (! $activeCart && request()->hasSession()) {
                    $activeCart = \App\Models\Cart::query()
                        ->where('session_id', request()->session()->getId())
                        ->whereNull('user_id')
                        ->where('status', 'active')
                        ->first();
                }
            }
            if ($activeCart) {
                $headerCartCount = (int) $activeCart->items()->sum('quantity');
            }
        }
    } catch (\Throwable $e) {
        $headerCartCount = 0;
    }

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
    $isHomepageHeader = request()->routeIs('home');
@endphp

<header class="mh-header-wrap {{ $isHomepageHeader ? 'mh-header-wrap--home' : '' }}"
        data-maarto-header
        data-google-maps-key="{{ $googleMapsKey }}"
        data-default-city="{{ $activeCity }}"
        data-has-saved-city="{{ $hasSavedCity ? '1' : '0' }}"
        data-geocode-url="{{ route('api.maps.geocode') }}"
        data-places-url="{{ route('api.maps.autocomplete') }}">
    <div class="{{ $isHomepageHeader ? 'container-fluid mh-frame-outer' : 'mh-frame-full' }}">
        <div class="mh-header-card">
            {{-- A. Top Orange Information Bar (#FB7F2D) --}}
            <div class="mh-topbar">
                <div class="{{ $isHomepageHeader ? 'mh-topbar-inner' : 'container-fluid mh-topbar-inner' }}">
                    {{-- Left: Dynamic Location Selector --}}
                    <div class="position-relative mh-location-wrap">
                        <button type="button"
                                class="mh-topbar-location-btn"
                                id="mhLocationToggle"
                                data-mh-location-toggle
                                aria-label="Select location"
                                aria-expanded="false"
                                aria-controls="mhLocationModal"
                                title="Change location">
                            <svg class="mh-topbar-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5z"/>
                            </svg>
                            <span data-mh-city-label>{{ $displayCity }}</span>
                        </button>
                    </div>

                    {{-- Right: Phone | Email (from existing admin settings) --}}
                    <div class="mh-topbar-contact">
                        @if($sitePhone !== '')
                            <a href="tel:{{ $sitePhoneHref }}" class="mh-topbar-link">
                                <svg class="mh-topbar-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1C10.61 21 3 13.39 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.46.57 3.58a1 1 0 0 1-.25 1.01l-2.2 2.2z"/>
                                </svg>
                                <span>{{ $sitePhone }}</span>
                            </a>
                        @endif

                        @if($sitePhone !== '' && $siteEmail !== '')
                            <span class="mh-topbar-divider" aria-hidden="true"></span>
                        @endif

                        @if($siteEmail !== '')
                            <a href="mailto:{{ $siteEmail }}" class="mh-topbar-link">
                                <svg class="mh-topbar-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z"/>
                                </svg>
                                <span><span class="d-none d-sm-inline">Email : </span>{{ $siteEmail }}</span>
                            </a>
                        @endif
                    </div>
                </div>
            </div>

            {{-- B. Main White Navigation Bar --}}
            <nav class="mh-navbar" aria-label="Primary Navigation">
                <div class="{{ $isHomepageHeader ? 'mh-navbar-inner' : 'container-fluid mh-navbar-inner' }}">
                    {{-- Left: Official Maarto Brand Logo --}}
                    <a href="{{ route('home') }}" class="mh-brand d-inline-flex align-items-center text-decoration-none flex-shrink-0" aria-label="Maarto Home">
                        <x-maarto-logo variant="wordmark" size="sm" />
                    </a>

                    {{-- Right: Clean Minimal Line Icons (Search, Cart with dynamic count, Profile) --}}
                    <div class="d-flex align-items-center gap-2 gap-sm-3 mh-actions flex-shrink-0">
                        {{-- Expandable Search Trigger --}}
                        <button type="button"
                                class="mh-line-icon-btn"
                                id="mhSearchToggle"
                                data-mh-search-toggle
                                aria-label="Search Maarto"
                                aria-expanded="false"
                                aria-controls="mhSearchDrawer"
                                title="Search">
                            <svg class="mh-line-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="11" cy="11" r="7"/>
                                <path d="m20 20-3.5-3.5"/>
                            </svg>
                        </button>

                        {{-- Shopping Cart with Dynamic Count --}}
                        <a href="{{ route('cart.index') }}"
                           class="mh-line-icon-btn position-relative {{ request()->routeIs('cart.*') ? 'is-active' : '' }}"
                           aria-label="Shopping Cart ({{ $headerCartCount }} items)"
                           title="Cart">
                            <svg class="mh-line-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="9" cy="20" r="1.5"/>
                                <circle cx="18" cy="20" r="1.5"/>
                                <path d="M2.5 3.5h2.7l2.2 11a1.5 1.5 0 0 0 1.5 1.2h9.2a1.5 1.5 0 0 0 1.45-1.15L21 8H6.1"/>
                            </svg>
                            @if($headerCartCount > 0)
                                <span class="mh-cart-badge" data-mh-cart-count>{{ $headerCartCount > 99 ? '99+' : $headerCartCount }}</span>
                            @endif
                        </a>

                        {{-- User / Profile Icon (Preserves login & full account dropdown) --}}
                        @auth('web')
                            <div class="dropdown">
                                <button class="mh-line-icon-btn mh-profile-icon-btn dropdown-toggle"
                                        type="button"
                                        data-bs-toggle="dropdown"
                                        aria-expanded="false"
                                        aria-label="Account menu for {{ $headerUser->name }}"
                                        title="{{ $headerUser->name }}">
                                    @if($hasRealAvatar && $headerAvatarUrl)
                                        <img src="{{ $headerAvatarUrl }}" alt="{{ $headerUser->name }}" class="mh-profile-avatar">
                                    @else
                                        <svg class="mh-line-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <circle cx="12" cy="8" r="4"/>
                                            <path d="M5 20a7 7 0 0 1 14 0"/>
                                        </svg>
                                        <span class="mh-auth-dot" aria-hidden="true"></span>
                                    @endif
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end mh-dropdown-menu mh-profile-menu border-0 shadow-lg">
                                    <li class="px-3 py-2 border-bottom mb-1">
                                        <div class="fw-bold text-dark small text-truncate">{{ $headerUser->name }}</div>
                                        @if($headerUser->phone)
                                            <div class="text-muted text-truncate" style="font-size: 0.74rem;">{{ $headerUser->phone }}</div>
                                        @elseif($headerUser->email)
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
                            <a href="{{ route('login') }}"
                               class="mh-line-icon-btn"
                               aria-label="Sign In"
                               title="Sign In">
                                <svg class="mh-line-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="12" cy="8" r="4"/>
                                    <path d="M5 20a7 7 0 0 1 14 0"/>
                                </svg>
                            </a>
                        @endauth

                        {{-- Mobile Hamburger Menu Toggle (quick access to Categories/Services/Products/Events) --}}
                        <button class="mh-line-icon-btn d-inline-flex d-lg-none"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#mhMobileMenu"
                                aria-controls="mhMobileMenu"
                                aria-expanded="false"
                                aria-label="Toggle navigation menu">
                            <svg class="mh-line-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" aria-hidden="true">
                                <path d="M4 7h16M4 12h16M4 17h16"/>
                            </svg>
                        </button>
                    </div>
                </div>

                {{-- Expandable Search Drawer --}}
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
                                <span><i class="fa-solid fa-cart-shopping me-2 text-maarto-orange"></i>Shopping Cart @if($headerCartCount > 0)<span class="badge rounded-pill ms-1" style="background:#FB7F2D;color:#fff;">{{ $headerCartCount }}</span>@endif</span>
                                <i class="fa-solid fa-chevron-right mh-mobile-arrow"></i>
                            </a>
                        </li>
                    </ul>

                    <div class="mh-mobile-footer pt-2 mt-2 border-top d-flex align-items-center justify-content-between gap-2">
                        <button type="button" class="mh-mobile-loc-btn" data-mh-location-toggle-mobile>
                            <i class="fa-solid fa-location-dot text-maarto-orange me-1"></i>
                            <span data-mh-city-label>{{ $displayCity }}</span>
                        </button>
                        @guest('web')
                            <a href="{{ route('login') }}" class="mh-signin-btn text-decoration-none">Sign In</a>
                        @endguest
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

{{-- Dynamic Location Selection Modal (auto-opens on first visit when no location is saved) --}}
<div class="modal fade mh-location-modal" id="mhLocationModal" tabindex="-1" aria-labelledby="mhLocationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content mh-location-modal-content">
            <div class="modal-header border-0 pb-1">
                <h2 class="modal-title h5 fw-bold d-flex align-items-center gap-2 mb-0" id="mhLocationModalLabel">
                    <span class="mh-modal-pin-badge" aria-hidden="true">
                        <i class="fa-solid fa-location-dot"></i>
                    </span>
                    <span>Select Your Location</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" data-mh-location-dismiss></button>
            </div>
            <div class="modal-body pt-2">
                <p class="small text-muted mb-3">Choose your city or area to see accurate service availability and product delivery options.</p>

                <button type="button" class="mh-detect-btn w-100 mb-3" data-mh-detect-location>
                    <i class="fa-solid fa-location-crosshairs me-2" aria-hidden="true"></i>
                    <span>Detect My Current Location</span>
                </button>

                <form class="mh-location-form" data-mh-location-form autocomplete="off">
                    <label for="mhLocationSearchInput" class="form-label small fw-semibold mb-1">Search City, Area or PIN Code</label>
                    <div class="mh-location-input-wrap position-relative">
                        <i class="fa-solid fa-magnifying-glass mh-location-input-icon" aria-hidden="true"></i>
                        <input type="text"
                               class="form-control mh-location-input"
                               id="mhLocationSearchInput"
                               data-mh-location-input
                               value="{{ $hasSavedCity ? $activeCity : '' }}"
                               placeholder="Search City, Area or PIN Code"
                               autocomplete="off">
                    </div>

                    <div class="mh-places-suggestions" id="mhPlacesSuggestions" data-mh-places-suggestions role="listbox" aria-label="Location suggestions" hidden></div>

                    <div class="mh-location-status small mt-2" data-mh-location-status aria-live="polite"></div>

                    <div class="small fw-semibold text-muted mt-3 mb-2">Popular Cities</div>
                    <div class="mh-city-chips" data-mh-city-list>
                        @foreach($popularCities as $cityOption)
                            <button type="button"
                                    class="mh-city-chip {{ $hasSavedCity && strcasecmp($activeCity, $cityOption) === 0 ? 'is-selected' : '' }}"
                                    data-mh-city-option="{{ $cityOption }}">
                                {{ $cityOption }}
                            </button>
                        @endforeach
                    </div>

                    <div class="d-flex align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
                        @auth('web')
                            <a href="{{ route('addresses.index') }}" class="mh-saved-addr-link text-decoration-none">
                                <i class="fa-regular fa-address-book me-1"></i>Saved Addresses
                            </a>
                        @else
                            <span class="small text-muted">Selected: <strong data-mh-city-preview>{{ $hasSavedCity ? $activeCity : 'None yet' }}</strong></span>
                        @endauth
                        <button type="submit" class="btn mh-location-save-btn px-4">Save Location</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
