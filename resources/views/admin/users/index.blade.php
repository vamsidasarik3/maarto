@extends('layouts.admin')

@section('title', 'Administrators')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Administrators']]])
@endsection

@section('content')
    <x-admin.page-title title="Administrators" subtitle="Manage internal administrator accounts, statuses, and assigned roles.">
        <x-slot:actions>
            @can('admin_users.create')
                <a href="{{ route('admin.users.create') }}" class="btn btn-primary">
                    <i class="fa-solid fa-user-plus me-1"></i>Add Administrator
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    {{-- Filters --}}
    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('admin.users.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="search" class="form-label small fw-medium mb-1">Search</label>
                    <input type="text" name="search" id="search" class="form-control form-control-sm"
                           placeholder="Name, email, or phone..." value="{{ request('search') }}">
                </div>
                <div class="col-6 col-md-2">
                    <label for="status" class="form-label small fw-medium mb-1">Status</label>
                    <select name="status" id="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <option value="active" @selected(request('status') === 'active')>Active</option>
                        <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="role" class="form-label small fw-medium mb-1">Role</label>
                    <select name="role" id="role" class="form-select form-select-sm">
                        <option value="">All Roles</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->name }}" @selected(request('role') === $role->name)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="sort_by" class="form-label small fw-medium mb-1">Sort By</label>
                    <select name="sort_by" id="sort_by" class="form-select form-select-sm">
                        <option value="created_at" @selected($sortBy === 'created_at')>Created Date</option>
                        <option value="name" @selected($sortBy === 'name')>Name</option>
                        <option value="email" @selected($sortBy === 'email')>Email</option>
                        <option value="last_login_at" @selected($sortBy === 'last_login_at')>Last Login</option>
                        <option value="id" @selected($sortBy === 'id')>ID</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">
                        <i class="fa-solid fa-filter me-1"></i>Apply
                    </button>
                    <a href="{{ route('admin.users.index') }}" class="btn btn-light btn-sm border" title="Clear filters">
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
                        <th>Administrator</th>
                        <th>Phone</th>
                        <th>Assigned Roles</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($admins as $admin)
                        <tr>
                            <td class="text-muted small">#{{ $admin->id }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if($admin->profile_image)
                                        <img src="{{ $admin->profile_image_url }}" alt="{{ $admin->name }}" class="avatar-circle">
                                    @else
                                        <span class="avatar-circle bg-primary-subtle text-primary">{{ $admin->initials }}</span>
                                    @endif
                                    <div>
                                        <a href="{{ route('admin.users.show', $admin) }}" class="fw-semibold text-dark text-decoration-none">
                                            {{ $admin->name }}
                                        </a>
                                        @if($admin->id === auth('admin')->id())
                                            <span class="badge badge-soft-info ms-1">You</span>
                                        @endif
                                        <div class="small text-muted">{{ $admin->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="small">{{ $admin->phone ?: '-' }}</td>
                            <td>
                                @forelse($admin->roles as $role)
                                    <span class="badge {{ $role->name === 'Super Admin' ? 'badge-soft-warning' : 'badge-soft-primary' }} me-1">
                                        {{ $role->name }}
                                    </span>
                                @empty
                                    <span class="text-muted small">Unassigned</span>
                                @endforelse
                            </td>
                            <td><x-admin.status-badge :status="$admin->status" /></td>
                            <td class="small text-muted">
                                {{ $admin->last_login_at ? $admin->last_login_at->format('d M Y, h:i A') : 'Never' }}
                            </td>
                            <td class="small text-muted">{{ $admin->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                <div class="dropdown">
                                    <button type="button" class="btn btn-light btn-icon border" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions for {{ $admin->name }}">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                        <li>
                                            <a href="{{ route('admin.users.show', $admin) }}" class="dropdown-item small">
                                                <i class="fa-regular fa-eye me-2 text-muted"></i>View Details
                                            </a>
                                        </li>
                                        @can('admin_users.edit')
                                            @if(! $admin->isSuperAdmin() || auth('admin')->user()->isSuperAdmin())
                                                <li>
                                                    <a href="{{ route('admin.users.edit', $admin) }}" class="dropdown-item small">
                                                        <i class="fa-regular fa-pen-to-square me-2 text-muted"></i>Edit Account
                                                    </a>
                                                </li>
                                            @endif
                                        @endcan
                                        @can('admin_users.delete')
                                            @if($admin->id !== auth('admin')->id() && (! $admin->isSuperAdmin() || auth('admin')->user()->isSuperAdmin()))
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <button type="button" class="dropdown-item small text-danger"
                                                            data-confirm-action="{{ route('admin.users.destroy', $admin) }}"
                                                            data-confirm-method="DELETE"
                                                            data-confirm-title="Delete Administrator"
                                                            data-confirm-message="Are you sure you want to delete {{ $admin->name }}? They will no longer be able to sign in."
                                                            data-confirm-btn="Delete"
                                                            data-confirm-btn-class="btn-danger">
                                                        <i class="fa-regular fa-trash-can me-2"></i>Delete Account
                                                    </button>
                                                </li>
                                            @endif
                                        @endcan
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-user-slash fs-2 mb-2 d-block opacity-50"></i>
                                No administrators found matching your criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($admins->hasPages())
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="small text-muted">
                    Showing {{ $admins->firstItem() }}–{{ $admins->lastItem() }} of {{ $admins->total() }} administrators
                </div>
                {{ $admins->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
@endsection
