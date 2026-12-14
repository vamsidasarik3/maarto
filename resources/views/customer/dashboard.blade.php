@extends('layouts.customer')

@section('title', 'My Dashboard')

@section('content')
    <x-admin.page-title :title="'Welcome, ' . $customer->name" subtitle="Manage your Maarto customer profile and account security.">
        <x-slot:actions>
            <a href="{{ route('profile.edit') }}" class="btn btn-primary btn-sm">
                <i class="fa-regular fa-pen-to-square me-1"></i>Edit Profile
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <div class="card h-100">
                <div class="card-body text-center">
                    @if($customer->profile_image || $customer->avatar)
                        <img src="{{ $customer->avatar_url }}" alt="{{ $customer->name }}" class="avatar-circle avatar-lg border mb-3">
                    @else
                        <span class="avatar-circle avatar-lg bg-primary-subtle text-primary mx-auto mb-3">{{ $customer->initials }}</span>
                    @endif
                    <h2 class="h5 fw-bold mb-1">{{ $customer->name }}</h2>
                    <p class="text-muted small mb-2">{{ $customer->email }}</p>
                    <x-admin.status-badge :status="$customer->status" />
                    <div class="mt-2">
                        @if($customer->hasVerifiedEmail())
                            <span class="badge badge-soft-success rounded-pill px-2 py-1">
                                <i class="fa-solid fa-circle-check me-1"></i>Email Verified
                            </span>
                        @else
                            <span class="badge badge-soft-warning rounded-pill px-2 py-1">
                                <i class="fa-solid fa-clock me-1"></i>Verification Pending
                            </span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-8">
            <div class="card h-100">
                <div class="card-header">Account Information</div>
                <div class="card-body">
                    <dl class="row mb-4">
                        <dt class="col-sm-4 text-muted small">Full Name</dt>
                        <dd class="col-sm-8">{{ $customer->name }}</dd>

                        <dt class="col-sm-4 text-muted small">Email Address</dt>
                        <dd class="col-sm-8">{{ $customer->email }}</dd>

                        <dt class="col-sm-4 text-muted small">Mobile Number</dt>
                        <dd class="col-sm-8">{{ $customer->phone ?: 'Not provided' }}</dd>

                        <dt class="col-sm-4 text-muted small">Sign-In Method</dt>
                        <dd class="col-sm-8 text-capitalize">
                            @if($customer->auth_provider === 'google')
                                <i class="fa-brands fa-google text-danger me-1"></i>Google
                            @else
                                <i class="fa-regular fa-envelope text-primary me-1"></i>Email &amp; Password
                            @endif
                        </dd>

                        <dt class="col-sm-4 text-muted small">Last Login</dt>
                        <dd class="col-sm-8">{{ $customer->last_login_at ? $customer->last_login_at->format('d M Y, h:i A') : 'Just now' }}</dd>

                        <dt class="col-sm-4 text-muted small">Member Since</dt>
                        <dd class="col-sm-8 mb-0">{{ $customer->created_at?->format('d M Y') }}</dd>
                    </dl>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('profile.edit') }}" class="btn btn-primary btn-sm">
                            <i class="fa-regular fa-user me-1"></i>Edit Profile
                        </a>
                        <a href="{{ route('profile.edit') }}#passwordSection" class="btn btn-outline-secondary btn-sm">
                            <i class="fa-solid fa-key me-1"></i>Change Password
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
