@extends('layouts.admin')

@section('title', 'Edit Role')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Roles', 'url' => route('admin.roles.index')],
        ['label' => $role->name],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="'Edit Role: ' . $role->name" subtitle="Modify role permissions for the admin guard.">
        <x-slot:actions>
            <a href="{{ route('admin.roles.index') }}" class="btn btn-light border">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Roles
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <form action="{{ route('admin.roles.update', $role) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="name" class="form-label fw-medium">Role Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="name" value="{{ old('name', $role->name) }}"
                               class="form-control @error('name') is-invalid @enderror {{ $isProtected ? 'bg-light' : '' }}"
                               @readonly($isProtected) required>
                        @if($isProtected)
                            <div class="form-text">System role names are protected and cannot be renamed.</div>
                        @endif
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-medium">Guard</label>
                        <input type="text" class="form-control bg-light" value="admin" readonly>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                @if($role->name === 'Super Admin')
                    <div class="alert alert-warning small mb-3">
                        <i class="fa-solid fa-shield-halved me-1"></i>
                        The Super Admin role always retains full administrative permissions.
                    </div>
                @endif
                @include('admin.roles._permission-matrix', [
                    'groupedPermissions' => $groupedPermissions,
                    'selectedPermissions' => old('permissions', $rolePermissions),
                ])
            </div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Changes
            </button>
            <a href="{{ route('admin.roles.index') }}" class="btn btn-light border">Cancel</a>
        </div>
    </form>
@endsection
