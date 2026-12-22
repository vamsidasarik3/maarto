@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
    <x-admin.page-title title="Dashboard" subtitle="Overview of administrators, catalog, bookings, customers, and system activity.">
        <x-slot:actions>
            <form action="{{ route('admin.dashboard') }}" method="GET" class="d-inline-flex gap-1 align-items-center">
                <select name="range" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" @selected(($range ?? 'all') === 'all')>All Time</option>
                    <option value="7d" @selected(($range ?? 'all') === '7d')>Last 7 Days</option>
                    <option value="30d" @selected(($range ?? 'all') === '30d')>Last 30 Days</option>
                    <option value="90d" @selected(($range ?? 'all') === '90d')>Last 90 Days</option>
                </select>
            </form>
            @can('admin_users.create')
                <a href="{{ route('admin.users.create') }}" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-user-plus me-1"></i>Add Administrator
                </a>
            @endcan
            @can('roles.create')
                <a href="{{ route('admin.roles.create') }}" class="btn btn-outline-primary btn-sm">
                    <i class="fa-solid fa-shield-halved me-1"></i>Create Role
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    {{-- Statistics Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-4">
            <x-admin.stat-card label="Total Administrators" :value="$stats['total_admins']" icon="fa-user-shield" color="primary"
                :href="auth('admin')->user()->can('admin_users.view') ? route('admin.users.index') : null" />
        </div>
        <div class="col-12 col-sm-6 col-xl-4">
            <x-admin.stat-card label="Active Administrators" :value="$stats['active_admins']" icon="fa-user-check" color="success"
                :href="auth('admin')->user()->can('admin_users.view') ? route('admin.users.index', ['status' => 'active']) : null" />
        </div>
        <div class="col-12 col-sm-6 col-xl-4">
            <x-admin.stat-card label="Inactive Administrators" :value="$stats['inactive_admins']" icon="fa-user-slash" color="danger"
                :href="auth('admin')->user()->can('admin_users.view') ? route('admin.users.index', ['status' => 'inactive']) : null" />
        </div>
        <div class="col-12 col-sm-6 col-xl-4">
            <x-admin.stat-card label="Total Roles" :value="$stats['total_roles']" icon="fa-users-gear" color="info"
                :href="auth('admin')->user()->can('roles.view') ? route('admin.roles.index') : null" />
        </div>
        <div class="col-12 col-sm-6 col-xl-4">
            <x-admin.stat-card label="Total Permissions" :value="$stats['total_permissions']" icon="fa-key" color="warning"
                :href="auth('admin')->user()->can('permissions.view') ? route('admin.permissions.index') : null" />
        </div>
        <div class="col-12 col-sm-6 col-xl-4">
            <x-admin.stat-card label="Total Customers" :value="$stats['total_customers']" icon="fa-users" color="secondary"
                :href="auth('admin')->user()->can('customers.view') ? route('admin.customers.index') : null" />
        </div>
    </div>

    {{-- Customer Overview Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card label="Active Customers" :value="$stats['active_customers']" icon="fa-user-check" color="success"
                :href="auth('admin')->user()->can('customers.view') ? route('admin.customers.index', ['status' => 'active']) : null" />
        </div>
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card label="Inactive Customers" :value="$stats['inactive_customers']" icon="fa-user-minus" color="danger"
                :href="auth('admin')->user()->can('customers.view') ? route('admin.customers.index', ['status' => 'inactive']) : null" />
        </div>
        <div class="col-6 col-md-4 col-xl">
            <x-admin.stat-card label="Suspended Customers" :value="$stats['suspended_customers']" icon="fa-user-lock" color="warning"
                :href="auth('admin')->user()->can('customers.view') ? route('admin.customers.index', ['status' => 'suspended']) : null" />
        </div>
        <div class="col-6 col-md-6 col-xl">
            <x-admin.stat-card label="Verified Customers" :value="$stats['verified_customers']" icon="fa-envelope-circle-check" color="info"
                :href="auth('admin')->user()->can('customers.view') ? route('admin.customers.index', ['verified' => 'yes']) : null" />
        </div>
        <div class="col-12 col-md-6 col-xl">
            <x-admin.stat-card label="Google Registered" :value="$stats['google_customers']" icon="fa-brands fa-google" color="primary"
                :href="auth('admin')->user()->can('customers.view') ? route('admin.customers.index', ['auth_provider' => 'google']) : null" />
        </div>
    </div>

    {{-- Catalog, Bookings & Revenue Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Categories" :value="$stats['total_categories']" icon="fa-layer-group" color="primary" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Services" :value="$stats['total_services']" icon="fa-screwdriver-wrench" color="info" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Active Products" :value="$stats['active_products']" icon="fa-box-open" color="success" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Service Bookings" :value="$stats['total_bookings']" icon="fa-calendar-check" color="warning" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Pending Bookings" :value="$stats['pending_bookings']" icon="fa-hourglass-half" color="danger" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Revenue" :value="'₹' . number_format($stats['total_revenue'], 0)" icon="fa-indian-rupee-sign" color="success" />
        </div>
    </div>

    {{-- Quick Actions --}}
    <div class="card mb-4">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
            <div class="fw-semibold small text-uppercase text-muted">
                <i class="fa-solid fa-bolt me-1 text-warning"></i>Quick Actions
            </div>
            <div class="d-flex flex-wrap gap-2">
                @can('admin_users.create')
                    <a href="{{ route('admin.users.create') }}" class="btn btn-sm btn-light border">
                        <i class="fa-solid fa-user-plus text-primary me-1"></i>Add Administrator
                    </a>
                @endcan
                @can('roles.create')
                    <a href="{{ route('admin.roles.create') }}" class="btn btn-sm btn-light border">
                        <i class="fa-solid fa-users-gear text-info me-1"></i>Create Role
                    </a>
                @endcan
                @can('permissions.view')
                    <a href="{{ route('admin.permissions.index') }}" class="btn btn-sm btn-light border">
                        <i class="fa-solid fa-key text-warning me-1"></i>Manage Permissions
                    </a>
                @endcan
                @can('activity_logs.view')
                    <a href="{{ route('admin.activity-logs.index') }}" class="btn btn-sm btn-light border">
                        <i class="fa-solid fa-clock-rotate-left text-secondary me-1"></i>View Activity Logs
                    </a>
                @endcan
            </div>
        </div>
    </div>

    {{-- Charts Row 1 --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Registrations (Last 6 Months)</span>
                    <span class="badge badge-soft-secondary">Live DB Data</span>
                </div>
                <div class="card-body">
                    <div class="chart-container chart-container--lg">
                        <canvas id="registrationsChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="card h-100">
                <div class="card-header">Admin Account Status</div>
                <div class="card-body d-flex align-items-center justify-content-center">
                    <div class="chart-container chart-container--doughnut">
                        <canvas id="adminStatusChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Charts Row 2 --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header">Customer Registrations (Last 6 Months)</div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="customerChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header">Monthly Activity Events</div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="activityChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Recent Activity Grid --}}
    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Recent Administrator Logins</span>
                    @can('activity_logs.view')
                        <a href="{{ route('admin.activity-logs.index', ['module' => 'auth']) }}" class="small text-decoration-none">View all</a>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Administrator</th>
                                <th>IP Address</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentLogins as $login)
                                <tr>
                                    <td>
                                        <div class="fw-medium">{{ $login->causer?->name ?? 'Administrator' }}</div>
                                        <div class="text-muted small">{{ $login->causer?->email ?? ($login->properties['email'] ?? '-') }}</div>
                                    </td>
                                    <td class="small text-muted">{{ $login->properties['ip_address'] ?? '-' }}</td>
                                    <td class="small text-muted">{{ $login->created_at?->diffForHumans() }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4">No recent login records.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Newly Created Administrators</span>
                    @can('admin_users.view')
                        <a href="{{ route('admin.users.index') }}" class="small text-decoration-none">View all</a>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Roles</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentAdmins as $adminItem)
                                <tr>
                                    <td>
                                        <div class="fw-medium">{{ $adminItem->name }}</div>
                                        <div class="text-muted small">{{ $adminItem->email }}</div>
                                    </td>
                                    <td>
                                        @forelse($adminItem->roles as $role)
                                            <span class="badge badge-soft-primary">{{ $role->name }}</span>
                                        @empty
                                            <span class="text-muted small">None</span>
                                        @endforelse
                                    </td>
                                    <td><x-admin.status-badge :status="$adminItem->status" /></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4">No administrators found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Recent Role &amp; Permission Changes</span>
                    @can('activity_logs.view')
                        <a href="{{ route('admin.activity-logs.index', ['module' => 'roles']) }}" class="small text-decoration-none">View logs</a>
                    @endcan
                </div>
                <div class="p-0">
                    @forelse($recentRolePermissionActivities as $act)
                        <div class="activity-feed-item">
                            <span class="activity-feed-icon bg-primary-subtle text-primary">
                                <i class="fa-solid fa-shield-halved"></i>
                            </span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="small fw-medium">{{ $act->description }}</div>
                                <div class="text-meta">
                                    by {{ $act->causer?->name ?? 'System' }} &middot;
                                    <span class="badge badge-soft-secondary">{{ ucfirst($act->log_name) }}</span>
                                </div>
                            </div>
                            <span class="text-meta text-nowrap">{{ $act->created_at?->diffForHumans() }}</span>
                        </div>
                    @empty
                        <div class="empty-state small">
                            <i class="fa-solid fa-shield d-block fs-4 mb-2 opacity-50"></i>
                            No recent role or permission changes yet.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Latest System Activity</span>
                    @can('activity_logs.view')
                        <a href="{{ route('admin.activity-logs.index') }}" class="small text-decoration-none">View all</a>
                    @endcan
                </div>
                <div class="p-0">
                    @forelse($recentActivities as $act)
                        @php
                            $iconMap = [
                                'auth' => ['fa-right-to-bracket', 'bg-success-subtle text-success'],
                                'admin_users' => ['fa-user-shield', 'bg-primary-subtle text-primary'],
                                'roles' => ['fa-users-gear', 'bg-info-subtle text-info'],
                                'permissions' => ['fa-key', 'bg-warning-subtle text-warning'],
                                'settings' => ['fa-gear', 'bg-secondary-subtle text-secondary'],
                                'profile' => ['fa-circle-user', 'bg-info-subtle text-info'],
                            ];
                            [$actIcon, $actClass] = $iconMap[$act->log_name] ?? ['fa-clock-rotate-left', 'bg-secondary-subtle text-secondary'];
                        @endphp
                        <div class="activity-feed-item">
                            <span class="activity-feed-icon {{ $actClass }}">
                                <i class="fa-solid {{ $actIcon }}"></i>
                            </span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="small fw-medium">{{ $act->description }}</div>
                                <div class="text-meta">
                                    {{ $act->causer?->name ?? 'System' }} &middot;
                                    <span class="badge badge-soft-info">{{ $act->log_name }}</span>
                                </div>
                            </div>
                            <span class="text-meta text-nowrap">{{ $act->created_at?->diffForHumans() }}</span>
                        </div>
                    @empty
                        <div class="empty-state small">
                            <i class="fa-solid fa-clock-rotate-left d-block fs-4 mb-2 opacity-50"></i>
                            No system activity recorded yet.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('assets/plugins/chartjs/chart.umd.min.js') }}"></script>
<script>
$(function () {
    const labels = @json($monthLabels);
    const adminMonthly = @json($adminMonthly);
    const customerMonthly = @json($customerMonthly);
    const activityMonthly = @json($activityMonthly);
    const activeAdmins = @json($stats['active_admins']);
    const inactiveAdmins = @json($stats['inactive_admins']);

    const getThemePalette = () => {
        const s = getComputedStyle(document.documentElement);
        const c = (name) => s.getPropertyValue(name).trim();
        return {
            primary: c('--chart-primary'),
            accent: c('--chart-accent'),
            accentBg: c('--chart-accent-bg'),
            success: c('--chart-success'),
            danger: c('--chart-danger'),
            activity: c('--chart-activity'),
            activityBg: c('--chart-activity-bg'),
            grid: c('--chart-grid'),
            tick: c('--chart-tick'),
        };
    };

    let palette = getThemePalette();

    const buildScales = (p) => ({
        x: {
            grid: { display: false },
            ticks: { color: p.tick }
        },
        y: {
            beginAtZero: true,
            grid: { color: p.grid, borderDash: [4, 4] },
            ticks: { precision: 0, color: p.tick }
        }
    });

    const basePlugins = {
        legend: {
            labels: { color: palette.tick, usePointStyle: true, boxWidth: 8, padding: 16 }
        },
        tooltip: {
            padding: 10,
            cornerRadius: 8
        }
    };

    const registrationsChart = new Chart(document.getElementById('registrationsChart'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Administrators',
                    data: adminMonthly,
                    backgroundColor: palette.primary,
                    borderRadius: 6,
                    maxBarThickness: 28
                },
                {
                    label: 'Customers',
                    data: customerMonthly,
                    backgroundColor: palette.accent,
                    borderRadius: 6,
                    maxBarThickness: 28
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: basePlugins,
            scales: buildScales(palette)
        }
    });

    const adminStatusChart = new Chart(document.getElementById('adminStatusChart'), {
        type: 'doughnut',
        data: {
            labels: ['Active', 'Inactive'],
            datasets: [{
                data: [activeAdmins, inactiveAdmins],
                backgroundColor: [palette.success, palette.danger],
                borderWidth: 0,
                hoverOffset: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { color: palette.tick, usePointStyle: true, boxWidth: 8, padding: 16 }
                },
                tooltip: basePlugins.tooltip
            }
        }
    });

    const customerChart = new Chart(document.getElementById('customerChart'), {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'New Customers',
                data: customerMonthly,
                borderColor: palette.accent,
                backgroundColor: palette.accentBg,
                fill: true,
                tension: 0.35,
                pointRadius: 3,
                pointHoverRadius: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: basePlugins,
            scales: buildScales(palette)
        }
    });

    const activityChart = new Chart(document.getElementById('activityChart'), {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Activity Events',
                data: activityMonthly,
                borderColor: palette.activity,
                backgroundColor: palette.activityBg,
                fill: true,
                tension: 0.35,
                pointRadius: 3,
                pointHoverRadius: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: basePlugins,
            scales: buildScales(palette)
        }
    });

    // Live-update Chart.js colors when theme changes
    document.addEventListener('maarto:theme-changed', function () {
        palette = getThemePalette();

        registrationsChart.data.datasets[0].backgroundColor = palette.primary;
        registrationsChart.data.datasets[1].backgroundColor = palette.accent;
        registrationsChart.options.scales = buildScales(palette);
        registrationsChart.options.plugins.legend.labels.color = palette.tick;
        registrationsChart.update();

        adminStatusChart.data.datasets[0].backgroundColor = [palette.success, palette.danger];
        adminStatusChart.options.plugins.legend.labels.color = palette.tick;
        adminStatusChart.update();

        customerChart.data.datasets[0].borderColor = palette.accent;
        customerChart.data.datasets[0].backgroundColor = palette.accentBg;
        customerChart.options.scales = buildScales(palette);
        customerChart.options.plugins.legend.labels.color = palette.tick;
        customerChart.update();

        activityChart.data.datasets[0].borderColor = palette.activity;
        activityChart.data.datasets[0].backgroundColor = palette.activityBg;
        activityChart.options.scales = buildScales(palette);
        activityChart.options.plugins.legend.labels.color = palette.tick;
        activityChart.update();
    });
});
</script>
@endpush
