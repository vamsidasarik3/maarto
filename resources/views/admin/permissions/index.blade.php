@extends('layouts.admin')

@section('title', 'Permissions')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Permissions']]])
@endsection

@section('content')
    <x-admin.page-title title="Permissions" subtitle="Module-based administrative permissions (guard: admin).">
        <x-slot:actions>
            @if(auth('admin')->user()->isSuperAdmin())
                @can('permissions.create')
                    <a href="{{ route('admin.permissions.create') }}" class="btn btn-primary">
                        <i class="fa-solid fa-plus me-1"></i>Create Permission
                    </a>
                @endcan
            @endif
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('admin.permissions.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label for="search" class="form-label small fw-medium mb-1">Search Permissions</label>
                    <input type="text" name="search" id="search" class="form-control form-control-sm"
                           placeholder="e.g. admin_users, roles, bookings..." value="{{ request('search') }}">
                </div>
                <div class="col-auto d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-magnifying-glass me-1"></i>Search
                    </button>
                    <a href="{{ route('admin.permissions.index') }}" class="btn btn-light btn-sm border">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        @forelse($groupedPermissions as $module => $perms)
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span class="text-uppercase small fw-bold">{{ str_replace('_', ' ', $module) }}</span>
                        <span class="badge badge-soft-primary">{{ $perms->count() }}</span>
                    </div>
                    <div class="list-group list-group-flush">
                        @foreach($perms as $perm)
                            @php $isCore = in_array($perm->name, $corePermissions, true); @endphp
                            <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                <div>
                                    <div class="small fw-semibold font-monospace">{{ $perm->name }}</div>
                                    <div class="text-meta">
                                        guard: {{ $perm->guard_name }}
                                        @if($isCore)
                                            &middot; <span class="text-secondary">core</span>
                                        @endif
                                    </div>
                                </div>
                                @if(auth('admin')->user()->isSuperAdmin() && ! $isCore)
                                    <div class="btn-group btn-group-sm">
                                        @can('permissions.edit')
                                            <a href="{{ route('admin.permissions.edit', $perm) }}" class="btn btn-light border" title="Edit">
                                                <i class="fa-regular fa-pen-to-square"></i>
                                            </a>
                                        @endcan
                                        @can('permissions.delete')
                                            <button type="button" class="btn btn-light border text-danger"
                                                    data-confirm-action="{{ route('admin.permissions.destroy', $perm) }}"
                                                    data-confirm-method="DELETE"
                                                    data-confirm-title="Delete Permission"
                                                    data-confirm-message="Delete permission '{{ $perm->name }}'?"
                                                    data-confirm-btn="Delete"
                                                    data-confirm-btn-class="btn-danger"
                                                    title="Delete">
                                                <i class="fa-regular fa-trash-can"></i>
                                            </button>
                                        @endcan
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card p-5 text-center text-muted">No permissions found.</div>
            </div>
        @endforelse
    </div>
@endsection
