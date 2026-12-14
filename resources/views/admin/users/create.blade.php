@extends('layouts.admin')

@section('title', 'Add Administrator')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Administrators', 'url' => route('admin.users.index')],
        ['label' => 'Add Administrator'],
    ]])
@endsection

@section('content')
    <x-admin.page-title title="Add Administrator" subtitle="Create a new internal administrator account.">
        <x-slot:actions>
            <a href="{{ route('admin.users.index') }}" class="btn btn-light border">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to List
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <form action="{{ route('admin.users.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="row g-3">
            <div class="col-12 col-lg-8">
                <div class="card">
                    <div class="card-header">Account Details</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="name" class="form-label fw-medium">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="name" value="{{ old('name') }}"
                                       class="form-control @error('name') is-invalid @enderror" required>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="email" class="form-label fw-medium">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="email" value="{{ old('email') }}"
                                       class="form-control @error('email') is-invalid @enderror" required>
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="phone" class="form-label fw-medium">Phone Number</label>
                                <input type="text" name="phone" id="phone" value="{{ old('phone') }}"
                                       class="form-control @error('phone') is-invalid @enderror" placeholder="+91 98765 43210">
                                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="status" class="form-label fw-medium">Account Status <span class="text-danger">*</span></label>
                                <select name="status" id="status" class="form-select @error('status') is-invalid @enderror" required>
                                    <option value="active" @selected(old('status', 'active') === 'active')>Active</option>
                                    <option value="inactive" @selected(old('status') === 'inactive')>Inactive</option>
                                </select>
                                @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="password" class="form-label fw-medium">Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" name="password" id="password"
                                           class="form-control @error('password') is-invalid @enderror" required>
                                    <button type="button" class="btn btn-outline-secondary toggle-password" data-target="#password">
                                        <i class="fa-regular fa-eye"></i>
                                    </button>
                                </div>
                                <div class="form-text">Min 8 characters with letters and numbers.</div>
                                @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="password_confirmation" class="form-label fw-medium">Confirm Password <span class="text-danger">*</span></label>
                                <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-4">
                <div class="card mb-3">
                    <div class="card-header">Profile Image</div>
                    <div class="card-body text-center">
                        <img src="{{ asset('assets/images/default-avatar.svg') }}" id="profilePreview"
                             class="avatar-circle avatar-lg mb-3 border" alt="Preview">
                        <input type="file" name="profile_image" id="profile_image"
                               class="form-control form-control-sm image-preview-input @error('profile_image') is-invalid @enderror"
                               accept="image/jpeg,image/png,image/webp" data-preview-target="#profilePreview">
                        <div class="form-text">JPG, PNG, or WEBP (max 2MB).</div>
                        @error('profile_image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">Assigned Roles</div>
                    <div class="card-body">
                        @forelse($roles as $role)
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="roles[]"
                                       value="{{ $role->name }}" id="role_{{ $role->id }}"
                                       @checked(in_array($role->name, old('roles', [])))>
                                <label class="form-check-label" for="role_{{ $role->id }}">{{ $role->name }}</label>
                            </div>
                        @empty
                            <p class="text-muted small mb-0">No roles available.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk me-1"></i>Create Administrator
            </button>
            <a href="{{ route('admin.users.index') }}" class="btn btn-light border">Cancel</a>
        </div>
    </form>
@endsection
