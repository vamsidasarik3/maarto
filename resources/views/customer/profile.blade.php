@extends('layouts.customer')

@section('title', 'My Profile')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
            <div>
                <h1 class="h4 fw-bold mb-1">My Profile</h1>
                <p class="small text-muted mb-0">Manage your personal details, avatar photo, and account password.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <span class="maarto-status-pill maarto-status-pill--teal">Account: {{ $customer->status }}</span>
                @if($customer->hasVerifiedEmail())
                    <span class="maarto-status-pill maarto-status-pill--neutral"><i class="fa-solid fa-circle-check text-success"></i> Email Verified</span>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-7">
            <div class="maarto-portal-card fade-up">
                <h2 class="h6 fw-bold mb-3">Personal Information</h2>
                <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    <div class="d-flex flex-wrap align-items-center gap-3 mb-4 pb-3 border-bottom">
                        <img src="{{ $customer->avatar_url }}" id="customerAvatarPreview"
                             class="maarto-portal-avatar border" style="width: 72px; height: 72px;" alt="{{ $customer->name }}">
                        <div class="flex-grow-1">
                            <label for="profile_image" class="form-label small fw-semibold mb-1">Profile Photo</label>
                            <input type="file" name="profile_image" id="profile_image"
                                   class="form-control form-control-sm image-preview-input @error('profile_image') is-invalid @enderror"
                                   accept="image/jpeg,image/png,image/webp" data-preview-target="#customerAvatarPreview">
                            <div class="form-text">JPG, PNG, or WEBP (max 2MB).</div>
                            @if($customer->profile_image)
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" name="remove_profile_image" id="remove_profile_image" value="1">
                                    <label class="form-check-label small text-danger" for="remove_profile_image">Remove current photo</label>
                                </div>
                            @endif
                            @error('profile_image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="name" class="form-label small fw-semibold">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="name" value="{{ old('name', $customer->name) }}"
                                   class="form-control @error('name') is-invalid @enderror" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="email" class="form-label small fw-semibold">Email Address <span class="text-muted fw-normal">(Optional)</span></label>
                            <input type="email" name="email" id="email" value="{{ old('email', $customer->display_email) }}"
                                   class="form-control @error('email') is-invalid @enderror" placeholder="you@example.com">
                            <div class="form-text">Optional — adding or changing an email sends a verification link.</div>
                            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="phone" class="form-label small fw-semibold">Mobile Number</label>
                            <input type="text" name="phone" id="phone" value="{{ old('phone', $customer->phone) }}"
                                   class="form-control @error('phone') is-invalid @enderror">
                            @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="default_city" class="form-label small fw-semibold">City</label>
                            <input type="text" name="default_city" id="default_city" value="{{ old('default_city', $customer->default_city) }}"
                                   class="form-control @error('default_city') is-invalid @enderror" placeholder="e.g. Hyderabad">
                            @error('default_city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="date_of_birth" class="form-label small fw-semibold">Date of Birth</label>
                            <input type="date" name="date_of_birth" id="date_of_birth"
                                   value="{{ old('date_of_birth', optional($customer->date_of_birth)->format('Y-m-d')) }}"
                                   class="form-control @error('date_of_birth') is-invalid @enderror">
                            @error('date_of_birth')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="gender" class="form-label small fw-semibold">Gender</label>
                            <select name="gender" id="gender" class="form-select @error('gender') is-invalid @enderror">
                                <option value="">Prefer not to specify</option>
                                @foreach(['male' => 'Male', 'female' => 'Female', 'other' => 'Other', 'prefer_not_to_say' => 'Prefer not to say'] as $val => $label)
                                    <option value="{{ $val }}" @selected(old('gender', $customer->gender) === $val)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mt-4">
                        <button type="submit" class="btn btn-main-yellow btn-pill-sm">
                            <i class="fa-solid fa-floppy-disk me-1"></i>Save Profile
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-12 col-xl-5" id="passwordSection">
            <div class="maarto-portal-card fade-up">
                <h2 class="h6 fw-bold mb-2">{{ $customer->hasPassword() ? 'Change Password' : 'Set Account Password' }}</h2>
                @if(! $customer->hasPassword())
                    <p class="small text-muted mb-3">
                        You signed up with {{ strtoupper($customer->auth_provider ?? 'OTP/Google') }}. Set a password below to also sign in via email and password.
                    </p>
                @endif
                <form action="{{ route('profile.password') }}" method="POST">
                    @csrf
                    @if($customer->hasPassword())
                        <div class="mb-3">
                            <label for="current_password" class="form-label small fw-semibold">Current Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" name="current_password" id="current_password"
                                       class="form-control @error('current_password') is-invalid @enderror" required>
                                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="#current_password" aria-label="Toggle current password">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                            @error('current_password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="password" class="form-label small fw-semibold">New Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" name="password" id="password"
                                   class="form-control @error('password') is-invalid @enderror" required>
                            <button type="button" class="btn btn-outline-secondary toggle-password" data-target="#password" aria-label="Toggle new password">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                        <div class="form-text">Minimum 8 characters with letters and numbers.</div>
                        @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-4">
                        <label for="password_confirmation" class="form-label small fw-semibold">Confirm Password <span class="text-danger">*</span></label>
                        <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-brand-teal btn-pill-sm w-100">
                        <i class="fa-solid fa-key me-1"></i>{{ $customer->hasPassword() ? 'Update Password' : 'Set Password' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
@endsection
