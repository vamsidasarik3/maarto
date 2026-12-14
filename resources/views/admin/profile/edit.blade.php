@extends('layouts.admin')

@section('title', 'My Profile')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'My Profile']]])
@endsection

@section('content')
    <x-admin.page-title title="My Profile" subtitle="Manage your personal information and account password." />

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="card">
                <div class="card-header">Profile Information</div>
                <div class="card-body">
                    <form action="{{ route('admin.profile.update') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="d-flex align-items-center gap-3 mb-4">
                            <img src="{{ $admin->profile_image_url }}" id="myProfilePreview"
                                 class="avatar-circle avatar-lg border" alt="{{ $admin->name }}">
                            <div>
                                <label for="profile_image" class="form-label small fw-medium mb-1">Profile Photo</label>
                                <input type="file" name="profile_image" id="profile_image"
                                       class="form-control form-control-sm image-preview-input @error('profile_image') is-invalid @enderror"
                                       accept="image/jpeg,image/png,image/webp" data-preview-target="#myProfilePreview">
                                <div class="form-text">JPG, PNG, or WEBP (max 2MB).</div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="name" class="form-label fw-medium">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="name" value="{{ old('name', $admin->name) }}"
                                       class="form-control @error('name') is-invalid @enderror" required>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="email" class="form-label fw-medium">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="email" value="{{ old('email', $admin->email) }}"
                                       class="form-control @error('email') is-invalid @enderror" required>
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="phone" class="form-label fw-medium">Phone Number</label>
                                <input type="text" name="phone" id="phone" value="{{ old('phone', $admin->phone) }}"
                                       class="form-control @error('phone') is-invalid @enderror">
                                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-medium">Assigned Roles</label>
                                <div class="pt-1">
                                    @forelse($admin->roles as $role)
                                        <span class="badge badge-soft-primary px-2 py-1 me-1">{{ $role->name }}</span>
                                    @empty
                                        <span class="text-muted small">None</span>
                                    @endforelse
                                </div>
                            </div>
                        </div>

                        @can('profile.edit')
                            <div class="mt-4">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fa-solid fa-floppy-disk me-1"></i>Save Profile
                                </button>
                            </div>
                        @endcan
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card">
                <div class="card-header">Change Password</div>
                <div class="card-body">
                    <form action="{{ route('admin.profile.password') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label for="current_password" class="form-label fw-medium">Current Password <span class="text-danger">*</span></label>
                            <input type="password" name="current_password" id="current_password"
                                   class="form-control @error('current_password') is-invalid @enderror" required>
                            @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label fw-medium">New Password <span class="text-danger">*</span></label>
                            <input type="password" name="password" id="password"
                                   class="form-control @error('password') is-invalid @enderror" required>
                            <div class="form-text">Min 8 characters with letters and numbers.</div>
                            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-4">
                            <label for="password_confirmation" class="form-label fw-medium">Confirm New Password <span class="text-danger">*</span></label>
                            <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required>
                        </div>
                        @can('profile.edit')
                            <button type="submit" class="btn btn-warning w-100">
                                <i class="fa-solid fa-key me-1"></i>Update Password
                            </button>
                        @endcan
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
