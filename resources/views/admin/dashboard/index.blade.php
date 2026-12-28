@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
    <x-admin.page-title title="Dashboard" subtitle="Overview of new users, revenue, and latest admin activity.">
        <x-slot:actions>
            <form action="{{ route('admin.dashboard') }}" method="GET" class="d-inline-flex gap-1 align-items-center">
                <select name="range" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" @selected(($range ?? 'all') === 'all')>All Time</option>
                    <option value="7d" @selected(($range ?? 'all') === '7d')>Last 7 Days</option>
                    <option value="30d" @selected(($range ?? 'all') === '30d')>Last 30 Days</option>
                    <option value="90d" @selected(($range ?? 'all') === '90d')>Last 90 Days</option>
                </select>
            </form>
        </x-slot:actions>
    </x-admin.page-title>

    {{-- Top Metrics: New Users & Revenue --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
            <x-admin.stat-card label="New Users" :value="$newUsers" icon="fa-user-plus" color="primary"
                :href="auth('admin')->user()->can('customers.view') ? route('admin.customers.index') : null" />
        </div>
        <div class="col-12 col-md-6">
            <x-admin.stat-card label="Revenue" :value="'₹' . number_format($totalRevenue, 2)" icon="fa-indian-rupee-sign" color="success"
                :href="auth('admin')->user()->can('payments.view') ? route('admin.payments.index') : null" />
        </div>
    </div>

    {{-- Last Activity by Admin --}}
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Last Activity by Admin</span>
            @can('activity_logs.view')
                <a href="{{ route('admin.activity-logs.index') }}" class="small text-decoration-none">View all</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Admin</th>
                        <th>Action</th>
                        <th>Module</th>
                        <th>Time</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentActivities as $activity)
                        <tr>
                            <td>
                                <div class="fw-medium">{{ $activity->causer?->name ?? 'System' }}</div>
                                <div class="text-muted small">{{ $activity->causer?->email ?? '' }}</div>
                            </td>
                            <td>{{ $activity->description }}</td>
                            <td><span class="badge badge-soft-secondary text-capitalize">{{ $activity->log_name }}</span></td>
                            <td class="small text-muted">{{ $activity->created_at?->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">No recent admin activity.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
