@extends('layouts.admin')

@section('title', 'Edit Permission')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Permissions', 'url' => route('admin.permissions.index')],
        ['label' => 'Edit Permission'],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="'Edit Permission: ' . $permission->name" subtitle="Rename custom administrative permission.">
        <x-slot:actions>
            <a href="{{ route('admin.permissions.index') }}" class="btn btn-light border">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Permissions
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card card--narrow">
        <div class="card-body">
            @if($isCore)
                <div class="alert alert-warning small">Core system permissions cannot be renamed.</div>
            @endif
            <form action="{{ route('admin.permissions.update', $permission) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="mb-3">
                    <label for="name" class="form-label fw-medium">Permission Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="name" value="{{ old('name', $permission->name) }}"
                           class="form-control font-monospace @error('name') is-invalid @enderror"
                           @readonly($isCore) required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="d-flex gap-2">
                    @if(! $isCore)
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk me-1"></i>Save Changes
                        </button>
                    @endif
                    <a href="{{ route('admin.permissions.index') }}" class="btn btn-light border">Back</a>
                </div>
            </form>
        </div>
    </div>
@endsection
