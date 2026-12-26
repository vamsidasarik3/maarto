@extends('layouts.admin')

@section('title', $customer->name)

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Customers', 'url' => route('admin.customers.index')],
        ['label' => $customer->name],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="$customer->name" :subtitle="$customer->display_email ?: ($customer->phone ?: 'Mobile OTP User')">
        <x-slot:actions>
            @can('customers.edit')
                <a href="{{ route('admin.customers.edit', $customer) }}" class="btn btn-primary btn-sm">
                    <i class="fa-regular fa-pen-to-square me-1"></i>Edit Customer
                </a>
            @endcan
            <a href="{{ route('admin.customers.index') }}" class="btn btn-light border btn-sm">
                <i class="fa-solid fa-arrow-left me-1"></i>Back
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-3">
        {{-- Left Column: Summary & Status Actions --}}
        <div class="col-12 col-lg-4">
            <div class="card mb-3">
                <div class="card-body text-center">
                    @if($customer->profile_image || $customer->avatar)
                        <img src="{{ $customer->avatar_url }}" class="avatar-circle avatar-lg mb-3 border" alt="{{ $customer->name }}">
                    @else
                        <span class="avatar-circle avatar-lg bg-primary-subtle text-primary mx-auto mb-3">{{ $customer->initials }}</span>
                    @endif
                    <h2 class="h5 fw-bold mb-1">{{ $customer->name }}</h2>
                    <p class="text-muted small mb-2">{{ $customer->display_email ?: 'No email added yet' }}</p>
                    <x-admin.status-badge :status="$customer->status" />
                    <div class="mt-2 d-flex flex-wrap justify-content-center gap-1">
                        @if($customer->hasVerifiedPhone())
                            <span class="badge badge-soft-success"><i class="fa-solid fa-mobile-screen-button me-1"></i>Mobile Verified</span>
                        @endif
                        @if($customer->isProfileCompleted())
                            <span class="badge badge-soft-success"><i class="fa-solid fa-check me-1"></i>Profile Complete</span>
                        @else
                            <span class="badge badge-soft-warning"><i class="fa-regular fa-clock me-1"></i>Profile Incomplete</span>
                        @endif
                    </div>

                    <hr>
                    <dl class="row text-start small mb-0">
                        <dt class="col-5 text-muted">Customer ID</dt>
                        <dd class="col-7">#{{ $customer->id }}</dd>
                        <dt class="col-5 text-muted">Mobile</dt>
                        <dd class="col-7">{{ $customer->phone ?: '—' }}</dd>
                        <dt class="col-5 text-muted">Method</dt>
                        <dd class="col-7">{{ match($customer->auth_provider) { 'otp' => 'Mobile OTP', 'google' => 'Google', default => 'Email & Password' } }}</dd>
                        <dt class="col-5 text-muted">Registered</dt>
                        <dd class="col-7">{{ $customer->created_at?->format('d M Y, h:i A') }}</dd>
                        <dt class="col-5 text-muted">Last Login</dt>
                        <dd class="col-7">{{ $customer->last_login_at ? $customer->last_login_at->format('d M Y, h:i A') : 'Never' }}</dd>
                        <dt class="col-5 text-muted">Last IP</dt>
                        <dd class="col-7">{{ $customer->last_login_ip ?: '-' }}</dd>
                    </dl>
                </div>
            </div>

            @can('customers.update_status')
                <div class="card mb-3">
                    <div class="card-header">Account Status Controls</div>
                    <div class="card-body d-grid gap-2">
                        @if($customer->status !== 'active')
                            <form action="{{ route('admin.customers.status', $customer) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="active">
                                <button type="submit" class="btn btn-success btn-sm w-100">
                                    <i class="fa-solid fa-user-check me-1"></i>Activate Account
                                </button>
                            </form>
                        @endif
                        @if($customer->status !== 'inactive')
                            <form action="{{ route('admin.customers.status', $customer) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="inactive">
                                <button type="submit" class="btn btn-outline-secondary btn-sm w-100">
                                    <i class="fa-solid fa-user-minus me-1"></i>Set Inactive
                                </button>
                            </form>
                        @endif
                        @if($customer->status !== 'suspended')
                            <form action="{{ route('admin.customers.status', $customer) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="suspended">
                                <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                                    <i class="fa-solid fa-ban me-1"></i>Suspend Account
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endcan

            @can('customers.reset_password')
                <div class="card">
                    <div class="card-header">Reset Password</div>
                    <div class="card-body">
                        <form action="{{ route('admin.customers.reset-password', $customer) }}" method="POST">
                            @csrf
                            <div class="mb-2">
                                <label for="new_password" class="form-label small fw-medium">New Password</label>
                                <input type="password" name="password" id="new_password" class="form-control form-control-sm" required>
                            </div>
                            <div class="mb-3">
                                <label for="new_password_confirmation" class="form-label small fw-medium">Confirm Password</label>
                                <input type="password" name="password_confirmation" id="new_password_confirmation" class="form-control form-control-sm" required>
                            </div>
                            <button type="submit" class="btn btn-warning btn-sm w-100">
                                <i class="fa-solid fa-key me-1"></i>Update Password
                            </button>
                        </form>
                    </div>
                </div>
            @endcan
        </div>

        {{-- Right Column: Activity History --}}
        <div class="col-12 col-lg-8">
            <div class="card">
                <div class="card-header">Account Activity</div>
                <div class="p-0">
                    @forelse($recentActivities as $act)
                        <div class="activity-feed-item">
                            <span class="activity-feed-icon bg-primary-subtle text-primary">
                                <i class="fa-solid fa-clock-rotate-left"></i>
                            </span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="small fw-medium">{{ $act->description }}</div>
                                <div class="text-meta">
                                    by {{ $act->causer?->name ?? 'System' }} &middot;
                                    <span class="badge badge-soft-secondary">{{ $act->event ?? $act->log_name }}</span>
                                </div>
                            </div>
                            <span class="text-meta text-nowrap">{{ $act->created_at?->format('d M Y, h:i A') }}</span>
                        </div>
                    @empty
                        <div class="empty-state small">
                            <i class="fa-solid fa-clock-rotate-left d-block fs-4 mb-2 opacity-50"></i>
                            No administrative activity recorded for this customer yet.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
