@extends('layouts.admin')

@section('title', 'Create Permission')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Permissions', 'url' => route('admin.permissions.index')],
        ['label' => 'Create Permission'],
    ]])
@endsection

@section('content')
    <x-admin.page-title title="Create Permission" subtitle="Add a new permission using the module.action convention.">
        <x-slot:actions>
            <a href="{{ route('admin.permissions.index') }}" class="btn btn-light border">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Permissions
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card card--narrow">
        <div class="card-body">
            <form action="{{ route('admin.permissions.store') }}" method="POST">
                @csrf
                <div class="mb-3">
                    <label for="name" class="form-label fw-medium">Permission Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="name" value="{{ old('name') }}"
                           class="form-control font-monospace @error('name') is-invalid @enderror"
                           placeholder="e.g. bookings.view" required>
                    <div class="form-text">Use lowercase <code>module.action</code> format (letters, numbers, underscores).</div>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-4">
                    <label class="form-label fw-medium">Guard</label>
                    <input type="text" class="form-control bg-light" value="admin" readonly>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk me-1"></i>Create Permission
                    </button>
                    <a href="{{ route('admin.permissions.index') }}" class="btn btn-light border">Cancel</a>
                </div>
            </form>
        </div>
    </div>
@endsection
