@php
    $admin = auth('admin')->user();
    $unreadCount = $admin ? $admin->unreadNotifications()->count() : 0;
@endphp
<header class="admin-header">
    <div class="d-flex align-items-center gap-3 flex-grow-1">
        <button type="button" class="header-icon-btn" id="sidebarToggle" aria-label="Toggle sidebar">
            <i class="fa-solid fa-bars fs-5"></i>
        </button>

        @can('admin_users.view')
            <form action="{{ route('admin.users.index') }}" method="GET" class="header-search">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-transparent border-end-0 text-muted">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </span>
                    <input type="text" name="search" class="form-control border-start-0 ps-0"
                           placeholder="Search administrators..."
                           value="{{ request()->routeIs('admin.users.index') ? request('search') : '' }}">
                </div>
            </form>
        @endcan
    </div>

    <div class="d-flex align-items-center gap-2">
        <div class="dropdown">
            <button type="button" class="header-icon-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                <i class="fa-regular fa-bell fs-5"></i>
                @if($unreadCount > 0)
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notification-badge">
                        {{ $unreadCount }}
                    </span>
                @endif
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow-sm p-0 notification-dropdown">
                <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                    <span class="fw-semibold small">Notifications</span>
                    <span class="badge badge-soft-primary">{{ $unreadCount }} unread</span>
                </div>
                <div class="p-3 text-center text-muted small">
                    <i class="fa-regular fa-bell-slash d-block fs-4 mb-2 opacity-50"></i>
                    No new notifications.
                </div>
            </div>
        </div>

        <div class="dropdown">
            <button type="button" class="btn btn-link text-decoration-none header-profile-btn d-flex align-items-center gap-2 p-1"
                    data-bs-toggle="dropdown" aria-expanded="false">
                @if($admin && $admin->profile_image)
                    <img src="{{ $admin->profile_image_url }}" alt="{{ $admin->name }}" class="avatar-circle">
                @else
                    <span class="avatar-circle bg-primary text-white">{{ $admin?->initials ?? 'A' }}</span>
                @endif
                <span class="d-none d-md-inline text-start lh-sm">
                    <span class="d-block fw-semibold small">{{ $admin?->name }}</span>
                    <span class="d-block text-meta">
                        {{ $admin?->roles->pluck('name')->first() ?? 'Administrator' }}
                    </span>
                </span>
                <i class="fa-solid fa-chevron-down small text-muted d-none d-md-inline"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li class="px-3 py-2 border-bottom d-md-none">
                    <div class="fw-semibold small">{{ $admin?->name }}</div>
                    <div class="text-meta">{{ $admin?->email }}</div>
                </li>
                @can('profile.view')
                    <li>
                        <a class="dropdown-item" href="{{ route('admin.profile.edit') }}">
                            <i class="fa-regular fa-user me-2 text-muted"></i>My Profile
                        </a>
                    </li>
                @endcan
                @can('settings.view')
                    <li>
                        <a class="dropdown-item" href="{{ route('admin.settings.index') }}">
                            <i class="fa-solid fa-gear me-2 text-muted"></i>Settings
                        </a>
                    </li>
                @endcan
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form action="{{ route('admin.logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="dropdown-item text-danger">
                            <i class="fa-solid fa-right-from-bracket me-2"></i>Sign Out
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
