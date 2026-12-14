@extends('layouts.customer')

@section('title', 'My Profile')

@section('content')
    <x-admin.page-title title="My Profile" subtitle="Update your personal details, avatar, and password.">
        <x-slot:actions>
            <a href="{{ route('dashboard') }}" class="btn btn-light border btn-sm">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Dashboard
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="card">
                <div class="card-header">Profile Details</div>
                <div class="card-body">
                    <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')

                        <div class="d-flex align-items-center gap-3 mb-4">
                            <img src="{{ $customer->avatar_url }}" id="customerAvatarPreview"
                                 class="avatar-circle avatar-lg border" alt="{{ $customer->name }}">
                            <div>
                                <label for="profile_image" class="form-label small fw-medium mb-1">Profile Image</label>
                                <input type="file" name="profile_image" id="profile_image"
                                       class="form-control form-control-sm image-preview-input @error('profile_image') is-invalid @enderror"
                                       accept="image/jpeg,image/png,image/webp" data-preview-target="#customerAvatarPreview">
                                <div class="form-text">JPG, PNG, or WEBP (max 2MB).</div>
                                @error('profile_image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="name" class="form-label fw-medium">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="name" value="{{ old('name', $customer->name) }}"
                                       class="form-control @error('name') is-invalid @enderror" required>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="email" class="form-label fw-medium">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="email" value="{{ old('email', $customer->email) }}"
                                       class="form-control @error('email') is-invalid @enderror" required>
                                <div class="form-text">Changing your email requires re-verification.</div>
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="phone" class="form-label fw-medium">Mobile Number</label>
                                <input type="text" name="phone" id="phone" value="{{ old('phone', $customer->phone) }}"
                                       class="form-control @error('phone') is-invalid @enderror">
                                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary">
                                <i class="fa-solid fa-floppy-disk me-1"></i>Save Profile
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5" id="passwordSection">
            <div class="card">
                <div class="card-header">{{ $customer->hasPassword() ? 'Change Password' : 'Set Account Password' }}</div>
                <div class="card-body">
                    @if(! $customer->hasPassword())
                        <p class="small text-muted">
                            You signed up with Google. You can optionally set a password to also sign in with email and password.
                        </p>
                    @endif
                    <form action="{{ route('profile.password') }}" method="POST">
                        @csrf
                        @if($customer->hasPassword())
                            <div class="mb-3">
                                <label for="current_password" class="form-label fw-medium">Current Password <span class="text-danger">*</span></label>
                                <input type="password" name="current_password" id="current_password"
                                       class="form-control @error('current_password') is-invalid @enderror" required>
                                @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endif
                        <div class="mb-3">
                            <label for="password" class="form-label fw-medium">New Password <span class="text-danger">*</span></label>
                            <input type="password" name="password" id="password"
                                   class="form-control @error('password') is-invalid @enderror" required>
                            <div class="form-text">Minimum 8 characters with letters and numbers.</div>
                            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-4">
                            <label for="password_confirmation" class="form-label fw-medium">Confirm Password <span class="text-danger">*</span></label>
                            <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-warning w-100">
                            <i class="fa-solid fa-key me-1"></i>{{ $customer->hasPassword() ? 'Update Password' : 'Set Password' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
