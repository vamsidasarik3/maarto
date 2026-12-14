@php
    $admin = auth('admin')->user();
    $accessOpen = request()->routeIs('admin.roles.*') || request()->routeIs('admin.permissions.*');
@endphp
<aside class="admin-sidebar" id="adminSidebar">
    <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
        <span class="brand-icon"><i class="fa-solid fa-store"></i></span>
        <span class="d-flex flex-column lh-sm">
            <span>{{ config('app.name', 'Maarto') }}</span>
            <span class="fw-normal opacity-75 text-meta">Admin Console</span>
        </span>
    </a>

    <nav class="sidebar-nav" aria-label="Primary admin navigation">
        @can('dashboard.view')
            <div class="sidebar-section-title">Overview</div>
            <a href="{{ route('admin.dashboard') }}"
               class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                <i class="fa-solid fa-gauge-high"></i>
                <span>Dashboard</span>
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
