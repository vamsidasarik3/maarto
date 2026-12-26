@extends('layouts.admin')

@section('title', 'Customers')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Customers']]])
@endsection

@section('content')
    <x-admin.page-title title="Customers" subtitle="Manage registered customer accounts, verification statuses, and account access.">
        <x-slot:actions>
            @can('customers.create')
                <a href="{{ route('admin.customers.create') }}" class="btn btn-primary">
                    <i class="fa-solid fa-user-plus me-1"></i>Add Customer
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    {{-- Filters --}}
    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('admin.customers.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label for="search" class="form-label small fw-medium mb-1">Search</label>
                    <input type="text" name="search" id="search" class="form-control form-control-sm"
                           placeholder="Name, email, or mobile..." value="{{ request('search') }}">
                </div>
                <div class="col-6 col-md-2">
                    <label for="status" class="form-label small fw-medium mb-1">Status</label>
                    <select name="status" id="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <option value="active" @selected(request('status') === 'active')>Active</option>
                        <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                        <option value="suspended" @selected(request('status') === 'suspended')>Suspended</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="auth_provider" class="form-label small fw-medium mb-1">Method</label>
                    <select name="auth_provider" id="auth_provider" class="form-select form-select-sm">
                        <option value="">All Methods</option>
                        <option value="otp" @selected(request('auth_provider') === 'otp')>Mobile OTP</option>
                        <option value="email" @selected(request('auth_provider') === 'email')>Email &amp; Password</option>
                        <option value="google" @selected(request('auth_provider') === 'google')>Google</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="profile_status" class="form-label small fw-medium mb-1">Profile</label>
                    <select name="profile_status" id="profile_status" class="form-select form-select-sm">
                        <option value="">All Profiles</option>
                        <option value="complete" @selected(request('profile_status') === 'complete')>Complete</option>
                        <option value="incomplete" @selected(request('profile_status') === 'incomplete')>Incomplete</option>
                    </select>
                </div>
                <div class="col-6 col-md-1">
                    <label for="date_from" class="form-label small fw-medium mb-1">From</label>
                    <input type="date" name="date_from" id="date_from" class="form-control form-control-sm" value="{{ request('date_from') }}">
                </div>
                <div class="col-6 col-md-1">
                    <label for="date_to" class="form-label small fw-medium mb-1">To</label>
                    <input type="date" name="date_to" id="date_to" class="form-control form-control-sm" value="{{ request('date_to') }}">
                </div>
                <div class="col-6 col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill" title="Apply filters">
                        <i class="fa-solid fa-filter"></i>
                    </button>
                    <a href="{{ route('admin.customers.index') }}" class="btn btn-light btn-sm border" title="Clear filters">
                        <i class="fa-solid fa-xmark"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    {{-- Listing Table --}}
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Customer</th>
                        <th>Mobile Number</th>
                        <th>Method</th>
                        <th>Profile Status</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Registered</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($customers as $customer)
                        <tr>
                            <td class="text-muted small">#{{ $customer->id }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if($customer->profile_image || $customer->avatar)
                                        <img src="{{ $customer->avatar_url }}" alt="{{ $customer->name }}" class="avatar-circle">
                                    @else
                                        <span class="avatar-circle bg-primary-subtle text-primary">{{ $customer->initials }}</span>
                                    @endif
                                    <div>
                                        <a href="{{ route('admin.customers.show', $customer) }}" class="fw-semibold text-dark text-decoration-none">
                                            {{ $customer->name }}
                                        </a>
                                        <div class="text-meta">{{ $customer->display_email ?: '—' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="small fw-medium">{{ $customer->phone ?: '—' }}</td>
                            <td>
                                @if($customer->auth_provider === 'otp')
                                    <span class="badge badge-soft-success">
                                        <i class="fa-solid fa-mobile-screen-button me-1"></i>Mobile OTP
                                    </span>
                                @elseif($customer->auth_provider === 'google')
                                    <span class="badge badge-soft-danger">
                                        <i class="fa-brands fa-google me-1"></i>Google
                                    </span>
                                @else
                                    <span class="badge badge-soft-secondary">
                                        <i class="fa-regular fa-envelope me-1"></i>Email &amp; Password
                                    </span>
                                @endif
                            </td>
                            <td>
                                @if($customer->isProfileCompleted())
                                    <span class="badge badge-soft-success"><i class="fa-solid fa-check me-1"></i>Complete</span>
                                @else
                                    <span class="badge badge-soft-warning"><i class="fa-regular fa-clock me-1"></i>Incomplete</span>
                                @endif
                            </td>
                            <td><x-admin.status-badge :status="$customer->status" /></td>
                            <td class="small text-muted">
                                {{ $customer->last_login_at ? $customer->last_login_at->format('d M Y, h:i A') : 'Never' }}
                            </td>
                            <td class="small text-muted">{{ $customer->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                <div class="dropdown">
                                    <button type="button" class="btn btn-light btn-icon border" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions for {{ $customer->name }}">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                        <li>
                                            <a href="{{ route('admin.customers.show', $customer) }}" class="dropdown-item small">
                                                <i class="fa-regular fa-eye me-2 text-muted"></i>View Details
                                            </a>
                                        </li>
                                        @can('customers.edit')
                                            <li>
                                                <a href="{{ route('admin.customers.edit', $customer) }}" class="dropdown-item small">
                                                    <i class="fa-regular fa-pen-to-square me-2 text-muted"></i>Edit Customer
                                                </a>
                                            </li>
                                        @endcan
                                        @can('customers.delete')
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <button type="button" class="dropdown-item small text-danger"
                                                        data-confirm-action="{{ route('admin.customers.destroy', $customer) }}"
                                                        data-confirm-method="DELETE"
                                                        data-confirm-title="Delete Customer"
                                                        data-confirm-message="Are you sure you want to delete {{ $customer->name }}? Historical records will be preserved."
                                                        data-confirm-btn="Delete"
                                                        data-confirm-btn-class="btn-danger">
                                                    <i class="fa-regular fa-trash-can me-2"></i>Delete Customer
                                                </button>
                                            </li>
                                        @endcan
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="empty-state">
                                <i class="fa-solid fa-users-slash fs-2 mb-2 d-block opacity-50"></i>
                                No customers found matching your criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="small text-muted">
                    Showing {{ $customers->firstItem() }}–{{ $customers->lastItem() }} of {{ $customers->total() }} customers
                </div>
                {{ $customers->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
@endsection
