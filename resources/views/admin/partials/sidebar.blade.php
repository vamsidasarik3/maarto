@php
    $admin = auth('admin')->user();
    $accessOpen = request()->routeIs('admin.roles.*') || request()->routeIs('admin.permissions.*');
@endphp
<aside class="admin-sidebar" id="adminSidebar">
    <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
        <x-maarto-logo variant="wordmark" size="sm" tagline="Admin Console" />
    </a>

    <nav class="sidebar-nav" aria-label="Primary admin navigation">
        @can('dashboard.view')
            <div class="sidebar-section-title">Overview</div>
            <a href="{{ route('admin.dashboard') }}"
               class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                <i class="fa-solid fa-gauge-high"></i>
                <span>Dashboard</span>
            </a>
            <a href="{{ route('admin.project-progress.index') }}"
               class="sidebar-link {{ request()->routeIs('admin.project-progress.*') ? 'active' : '' }}">
                <i class="fa-solid fa-list-check"></i>
                <span>Project Progress</span>
            </a>
        @endcan

        @if($admin && ($admin->can('admin_users.view') || $admin->can('customers.view')))
            <div class="sidebar-section-title">User Management</div>
            @can('admin_users.view')
                <a href="{{ route('admin.users.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-user-shield"></i>
                    <span>Administrators</span>
                </a>
            @endcan
            @can('customers.view')
                <a href="{{ route('admin.customers.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.customers.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-users"></i>
                    <span>Customers</span>
                </a>
                <a href="{{ route('admin.support.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.support.*') ? 'active' : '' }}">
                    <i class="fa-regular fa-life-ring"></i>
                    <span>Support Tickets</span>
                </a>
            @endcan
            @can('addresses.view')
                <a href="{{ route('admin.addresses.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.addresses.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-location-dot"></i>
                    <span>Customer Addresses</span>
                </a>
            @endcan
        @endif

        @if($admin && ($admin->can('categories.view') || $admin->can('brands.view') || $admin->can('services.view') || $admin->can('products.view') || $admin->can('inventory.view') || $admin->can('homepage_sections.view') || $admin->can('banners.view') || $admin->can('reviews.view') || $admin->can('bookings.view')))
            <div class="sidebar-section-title">Catalog &amp; Operations</div>
            @can('categories.view')
                <a href="{{ route('admin.categories.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.categories.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-layer-group"></i>
                    <span>Categories</span>
                </a>
            @endcan
            @can('brands.view')
                <a href="{{ route('admin.brands.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.brands.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-copyright"></i>
                    <span>Brands</span>
                </a>
            @endcan
            @can('services.view')
                <a href="{{ route('admin.services.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.services.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-screwdriver-wrench"></i>
                    <span>Services</span>
                </a>
            @endcan
            @can('products.view')
                <a href="{{ route('admin.products.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.products.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-box-open"></i>
                    <span>Products</span>
                </a>
            @endcan
            @can('inventory.view')
                <a href="{{ route('admin.inventory.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.inventory.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-boxes-stacked"></i>
                    <span>Product Inventory</span>
                </a>
            @endcan
            @can('bookings.view')
                <a href="{{ route('admin.bookings.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.bookings.*') ? 'active' : '' }}">
                    <i class="fa-regular fa-calendar-check"></i>
                    <span>Service Bookings</span>
                </a>
            @endcan
            @can('orders.view')
                <a href="{{ route('admin.orders.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-receipt"></i>
                    <span>Customer Orders</span>
                </a>
            @endcan
            @can('payments.view')
                <a href="{{ route('admin.payments.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.payments.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-credit-card"></i>
                    <span>Payments</span>
                </a>
            @endcan
            @can('coupons.view')
                <a href="{{ route('admin.coupons.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.coupons.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-ticket"></i>
                    <span>Coupons</span>
                </a>
            @endcan
            @can('wallet.view')
                <a href="{{ route('admin.wallet.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.wallet.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-wallet"></i>
                    <span>Wallet Transactions</span>
                </a>
                <a href="{{ route('admin.referrals.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.referrals.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-diagram-project"></i>
                    <span>Referral Programme</span>
                </a>
            @endcan
            @if($admin && ($admin->can('events.view') || $admin->can('events.manage')))
                <div class="sidebar-section-title">Events Management</div>
                <a href="{{ route('admin.events.requests.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.events.requests.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-champagne-glasses"></i>
                    <span>Event Requests</span>
                </a>
                <a href="{{ route('admin.events.categories.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.events.categories.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-icons"></i>
                    <span>Event Categories</span>
                </a>
                <a href="{{ route('admin.events.performers.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.events.performers.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-microphone-lines"></i>
                    <span>Event Performers</span>
                </a>
                <a href="{{ route('admin.events.banners.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.events.banners.*') ? 'active' : '' }}">
                    <i class="fa-regular fa-image"></i>
                    <span>Event Banners</span>
                </a>
            @endif
            @if($admin && ($admin->can('homepage_sections.view') || $admin->can('banners.view')))
                @php
                    $homepageOpen = request()->routeIs('admin.hero-media.*') || request()->routeIs('admin.homepage-sections.*') || request()->routeIs('admin.banners.*');
                @endphp
                <button type="button"
                        class="sidebar-link sidebar-submenu-toggle {{ $homepageOpen ? 'active' : '' }}"
                        data-bs-toggle="collapse"
                        data-bs-target="#homepageManagementMenu"
                        aria-expanded="{{ $homepageOpen ? 'true' : 'false' }}"
                        aria-controls="homepageManagementMenu">
                    <i class="fa-solid fa-house-laptop"></i>
                    <span>Homepage Management</span>
                    <i class="fa-solid fa-chevron-down submenu-chevron"></i>
                </button>
                <div class="collapse sidebar-submenu {{ $homepageOpen ? 'show' : '' }}" id="homepageManagementMenu">
                    @can('homepage_sections.view')
                        <a href="{{ route('admin.hero-media.index') }}"
                           class="sidebar-link {{ request()->routeIs('admin.hero-media.*') ? 'active' : '' }}">
                            <i class="fa-solid fa-photo-film"></i>
                            <span>Hero Media Management</span>
                        </a>
                        <a href="{{ route('admin.homepage-sections.index') }}"
                           class="sidebar-link {{ request()->routeIs('admin.homepage-sections.*') ? 'active' : '' }}">
                            <i class="fa-solid fa-table-columns"></i>
                            <span>Homepage Sections</span>
                        </a>
                    @endcan
                    @can('banners.view')
                        <a href="{{ route('admin.banners.index') }}"
                           class="sidebar-link {{ request()->routeIs('admin.banners.*') ? 'active' : '' }}">
                            <i class="fa-regular fa-images"></i>
                            <span>Banners</span>
                        </a>
                    @endcan
                </div>
            @endif
            @can('reviews.view')
                <a href="{{ route('admin.reviews.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.reviews.*') ? 'active' : '' }}">
                    <i class="fa-regular fa-star"></i>
                    <span>Reviews</span>
                </a>
            @endcan
        @endif

        @if($admin && ($admin->can('roles.view') || $admin->can('permissions.view')))
            <div class="sidebar-section-title">Access Control</div>
            <button type="button"
                    class="sidebar-link sidebar-submenu-toggle {{ $accessOpen ? 'active' : '' }}"
                    data-bs-toggle="collapse"
                    data-bs-target="#accessControlMenu"
                    aria-expanded="{{ $accessOpen ? 'true' : 'false' }}"
                    aria-controls="accessControlMenu">
                <i class="fa-solid fa-shield-halved"></i>
                <span>Roles &amp; Access</span>
                <i class="fa-solid fa-chevron-down submenu-chevron"></i>
            </button>
            <div class="collapse sidebar-submenu {{ $accessOpen ? 'show' : '' }}" id="accessControlMenu">
                @can('roles.view')
                    <a href="{{ route('admin.roles.index') }}"
                       class="sidebar-link {{ request()->routeIs('admin.roles.*') ? 'active' : '' }}">
                        <i class="fa-solid fa-users-gear"></i>
                        <span>Roles</span>
                    </a>
                @endcan
                @can('permissions.view')
                    <a href="{{ route('admin.permissions.index') }}"
                       class="sidebar-link {{ request()->routeIs('admin.permissions.*') ? 'active' : '' }}">
                        <i class="fa-solid fa-key"></i>
                        <span>Permissions</span>
                    </a>
                @endcan
            </div>
        @endif

        @if($admin && ($admin->can('activity_logs.view') || $admin->can('settings.view')))
            <div class="sidebar-section-title">System Management</div>
            @can('activity_logs.view')
                <a href="{{ route('admin.activity-logs.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.activity-logs.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Activity Logs</span>
                </a>
            @endcan
            @can('settings.view')
                <a href="{{ route('admin.settings.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-gear"></i>
                    <span>Settings</span>
                </a>
                <a href="{{ route('admin.integrations.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.integrations.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-plug-circle-bolt"></i>
                    <span>API Integrations</span>
                </a>
                <a href="{{ route('admin.notifications.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.notifications.*') ? 'active' : '' }}">
                    <i class="fa-regular fa-bell"></i>
                    <span>Notifications</span>
                </a>
            @endcan
            @can('voice_assistant.view')
                <a href="{{ route('admin.knowledge-base.index') }}"
                   class="sidebar-link {{ request()->routeIs('admin.knowledge-base.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-book-open"></i>
                    <span>AI Knowledge Base</span>
                </a>
                <a href="{{ route('admin.voice-assistant.logs') }}"
                   class="sidebar-link {{ request()->routeIs('admin.voice-assistant.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-chart-line"></i>
                    <span>AI Usage &amp; Logs</span>
                </a>
            @endcan
        @endif

        @can('profile.view')
            <div class="sidebar-section-title">Account</div>
            <a href="{{ route('admin.profile.edit') }}"
               class="sidebar-link {{ request()->routeIs('admin.profile.*') ? 'active' : '' }}">
                <i class="fa-solid fa-circle-user"></i>
                <span>My Profile</span>
            </a>
        @endcan
    </nav>

    @if($admin)
        <div class="sidebar-footer">
            <a href="{{ auth('admin')->user()->can('profile.view') ? route('admin.profile.edit') : route('admin.dashboard') }}"
               class="sidebar-profile-card">
                @if($admin->profile_image)
                    <img src="{{ $admin->profile_image_url }}" alt="{{ $admin->name }}" class="avatar-circle">
                @else
                    <span class="avatar-circle bg-primary text-white">{{ $admin->initials }}</span>
                @endif
                <div class="sidebar-profile-meta">
                    <div class="sidebar-profile-name">{{ $admin->name }}</div>
                    <div class="sidebar-profile-role">{{ $admin->roles->pluck('name')->first() ?? 'Administrator' }}</div>
                </div>
            </a>
        </div>
    @endif
</aside>
