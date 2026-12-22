@php
    $portalUser = $customer ?? auth('web')->user();
    $unreadCount = $portalUser ? $portalUser->unreadNotifications()->count() : 0;
@endphp

<div class="maarto-portal-sidebar maarto-portal-sidebar-sticky">
    <div class="maarto-portal-user">
        @if($portalUser?->profile_image || $portalUser?->avatar)
            <img src="{{ $portalUser->avatar_url }}" alt="{{ $portalUser->name }}" class="maarto-portal-avatar border">
        @else
            <span class="maarto-portal-avatar">{{ $portalUser?->initials ?? 'U' }}</span>
        @endif
        <div class="flex-grow-1 min-w-0">
            <div class="fw-bold text-break" style="font-family: var(--maarto-heading-font); overflow-wrap: anywhere;">{{ $portalUser?->name }}</div>
            <div class="small text-muted text-break" style="overflow-wrap: anywhere;">{{ $portalUser?->email }}</div>
        </div>
    </div>

    <nav aria-label="Customer Account Navigation" class="d-grid gap-1">
        <div class="maarto-portal-group mt-0">Overview</div>
        <a href="{{ route('dashboard') }}" class="maarto-portal-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <span><i class="fa-solid fa-house me-2"></i>Dashboard</span>
        </a>
        <a href="{{ route('profile.edit') }}" class="maarto-portal-link {{ request()->routeIs('profile.*') ? 'active' : '' }}">
            <span><i class="fa-regular fa-id-badge me-2"></i>My Profile</span>
        </a>

        <div class="maarto-portal-group">Bookings &amp; Orders</div>
        <a href="{{ route('orders.index') }}" class="maarto-portal-link {{ request()->routeIs('orders.*') ? 'active' : '' }}">
            <span><i class="fa-solid fa-box-open me-2"></i>My Orders</span>
        </a>
        <a href="{{ route('bookings.index') }}" class="maarto-portal-link {{ request()->routeIs('bookings.*') ? 'active' : '' }}">
            <span><i class="fa-solid fa-calendar-check me-2"></i>My Service Bookings</span>
        </a>
        <a href="{{ route('events.index') }}" class="maarto-portal-link {{ request()->routeIs('events.*') ? 'active' : '' }}">
            <span><i class="fa-solid fa-champagne-glasses me-2"></i>My Events</span>
        </a>
        <a href="{{ route('addresses.index') }}" class="maarto-portal-link {{ request()->routeIs('addresses.*') ? 'active' : '' }}">
            <span><i class="fa-solid fa-location-dot me-2"></i>My Addresses</span>
        </a>

        <div class="maarto-portal-group">Rewards &amp; Saved</div>
        <a href="{{ route('wallet.index') }}" class="maarto-portal-link {{ request()->routeIs('wallet.*') ? 'active' : '' }}">
            <span><i class="fa-solid fa-wallet me-2"></i>My Wallet</span>
        </a>
        <a href="{{ route('payments.history') }}" class="maarto-portal-link {{ request()->routeIs('payments.history') ? 'active' : '' }}">
            <span><i class="fa-solid fa-credit-card me-2"></i>My Payments</span>
        </a>
        <a href="{{ route('referrals.index') }}" class="maarto-portal-link {{ request()->routeIs('referrals.*') ? 'active' : '' }}">
            <span><i class="fa-solid fa-user-group me-2"></i>My Referrals</span>
        </a>
        <a href="{{ route('favourites.index') }}" class="maarto-portal-link {{ request()->routeIs('favourites.*') ? 'active' : '' }}">
            <span><i class="fa-regular fa-heart me-2"></i>My Favourites</span>
        </a>

        <div class="maarto-portal-group">Support &amp; Settings</div>
        <a href="{{ route('notifications.index') }}" class="maarto-portal-link {{ request()->routeIs('notifications.*') ? 'active' : '' }}">
            <span><i class="fa-regular fa-bell me-2"></i>Notifications</span>
            @if($unreadCount > 0)
                <span class="badge rounded-pill" style="background-color: var(--maarto-action); color: var(--maarto-dark-text);">{{ $unreadCount }}</span>
            @endif
        </a>
        <a href="{{ route('support.index') }}" class="maarto-portal-link {{ request()->routeIs('support.*') ? 'active' : '' }}">
            <span><i class="fa-regular fa-life-ring me-2"></i>Help &amp; Support</span>
        </a>
        <a href="{{ route('account.settings') }}" class="maarto-portal-link {{ request()->routeIs('account.*') ? 'active' : '' }}">
            <span><i class="fa-solid fa-sliders me-2"></i>Account Settings</span>
        </a>

        <form action="{{ route('logout') }}" method="POST" class="mt-2 pt-2 border-top">
            @csrf
            <button type="submit" class="maarto-portal-link w-100 border-0 bg-transparent text-danger">
                <span><i class="fa-solid fa-right-from-bracket text-danger me-2"></i>Sign Out</span>
            </button>
        </form>
    </nav>
</div>
