@extends('layouts.admin')

@section('title', 'Edit Administrator')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Administrators', 'url' => route('admin.users.index')],
        ['label' => $user->name, 'url' => route('admin.users.show', $user)],
        ['label' => 'Edit'],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="'Edit: ' . $user->name" subtitle="Update account information, status, and assigned roles.">
        <x-slot:actions>
            <a href="{{ route('admin.users.show', $user) }}" class="btn btn-light border">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Details
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <form action="{{ route('admin.users.update', $user) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        <div class="row g-3">
            <div class="col-12 col-lg-8">
                <div class="card">
                    <div class="card-header">Account Details</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="name" class="form-label fw-medium">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="name" value="{{ old('name', $user->name) }}"
                                       class="form-control @error('name') is-invalid @enderror" required>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="email" class="form-label fw-medium">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="email" value="{{ old('email', $user->email) }}"
                                       class="form-control @error('email') is-invalid @enderror" required>
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="phone" class="form-label fw-medium">Phone Number</label>
                                <input type="text" name="phone" id="phone" value="{{ old('phone', $user->phone) }}"
                                       class="form-control @error('phone') is-invalid @enderror">
                                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="status" class="form-label fw-medium">Account Status <span class="text-danger">*</span></label>
                                <select name="status" id="status" class="form-select @error('status') is-invalid @enderror" required>
                                    <option value="active" @selected(old('status', $user->status) === 'active')>Active</option>
                                    <option value="inactive" @selected(old('status', $user->status) === 'inactive')>Inactive</option>
                                </select>
                                @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <p class="small text-muted mt-3 mb-0">
                            <i class="fa-solid fa-circle-info me-1"></i>
                            Passwords are not modified here. Use the Reset Password section on the details page to change a password.
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-4">
                <div class="card mb-3">
                    <div class="card-header">Profile Image</div>
                    <div class="card-body text-center">
                        <img src="{{ $user->profile_image_url }}" id="profilePreview"
                             class="avatar-circle avatar-lg mb-3 border" alt="{{ $user->name }}">
                        <input type="file" name="profile_image" id="profile_image"
                               class="form-control form-control-sm image-preview-input @error('profile_image') is-invalid @enderror"
                               accept="image/jpeg,image/png,image/webp" data-preview-target="#profilePreview">
                        <div class="form-text">Leave empty to keep the current image.</div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">Assigned Roles</div>
                    <div class="card-body">
                        @php $assignedRoles = old('roles', $user->roles->pluck('name')->all()); @endphp
                        @foreach($roles as $role)
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="roles[]"
                                       value="{{ $role->name }}" id="role_{{ $role->id }}"
                                       @checked(in_array($role->name, $assignedRoles))>
                                <label class="form-check-label" for="role_{{ $role->id }}">{{ $role->name }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk me-1"></i>Save Changes
            </button>
            <a href="{{ route('admin.users.index') }}" class="btn btn-light border">Cancel</a>
        </div>
    </form>
@endsection
