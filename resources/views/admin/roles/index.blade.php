@extends('layouts.admin')

@section('title', 'Roles')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Roles']]])
@endsection

@section('content')
    <x-admin.page-title title="Roles" subtitle="Manage administrative roles and their permission assignments.">
        <x-slot:actions>
            @can('roles.create')
                <a href="{{ route('admin.roles.create') }}" class="btn btn-primary">
                    <i class="fa-solid fa-plus me-1"></i>Create Role
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('admin.roles.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label for="search" class="form-label small fw-medium mb-1">Search Roles</label>
                    <input type="text" name="search" id="search" class="form-control form-control-sm"
                           placeholder="Search by role name..." value="{{ request('search') }}">
                </div>
                <div class="col-auto d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-magnifying-glass me-1"></i>Search
                    </button>
                    <a href="{{ route('admin.roles.index') }}" class="btn btn-light btn-sm border">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Role Name</th>
                        <th>Guard</th>
                        <th>Permissions</th>
                        <th>Assigned Admins</th>
                        <th>Created Date</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($roles as $role)
                        @php $isProtected = in_array($role->name, $protectedRoles, true); @endphp
                        <tr>
                            <td class="text-muted small">#{{ $role->id }}</td>
                            <td>
                                <span class="fw-semibold">{{ $role->name }}</span>
                                @if($isProtected)
                                    <span class="badge badge-soft-secondary ms-1">System</span>
                                @endif
                            </td>
                            <td><span class="badge badge-soft-info">{{ $role->guard_name }}</span></td>
                            <td><span class="badge badge-soft-primary">{{ $role->permissions_count }}</span></td>
                            <td><span class="badge badge-soft-secondary">{{ $roleAdminCounts[$role->id] ?? 0 }}</span></td>
                            <td class="small text-muted">{{ $role->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    @can('roles.edit')
                                        @if($role->name !== 'Super Admin' || auth('admin')->user()->isSuperAdmin())
                                            <a href="{{ route('admin.roles.edit', $role) }}" class="btn btn-light border" title="Edit Role & Permissions">
                                                <i class="fa-regular fa-pen-to-square"></i>
                                            </a>
                                        @endif
                                    @endcan
                                    @can('roles.delete')
                                        @if(! $isProtected)
                                            <button type="button" class="btn btn-light border text-danger"
                                                    data-confirm-action="{{ route('admin.roles.destroy', $role) }}"
                                                    data-confirm-method="DELETE"
                                                    data-confirm-title="Delete Role"
                                                    data-confirm-message="Are you sure you want to delete the role '{{ $role->name }}'?"
                                                    data-confirm-btn="Delete"
                                                    data-confirm-btn-class="btn-danger"
                                                    title="Delete">
                                                <i class="fa-regular fa-trash-can"></i>
                                            </button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">No roles found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($roles->hasPages())
            <div class="card-footer">
                {{ $roles->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
@endsection
