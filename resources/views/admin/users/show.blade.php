@extends('layouts.admin')

@section('title', $user->name)

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [
        ['label' => 'Administrators', 'url' => route('admin.users.index')],
        ['label' => $user->name],
    ]])
@endsection

@section('content')
    <x-admin.page-title :title="$user->name" :subtitle="$user->email">
        <x-slot:actions>
            @can('admin_users.edit')
                @if(! $user->isSuperAdmin() || auth('admin')->user()->isSuperAdmin())
                    <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-primary btn-sm">
                        <i class="fa-regular fa-pen-to-square me-1"></i>Edit Profile
                    </a>
                @endif
            @endcan
            <a href="{{ route('admin.users.index') }}" class="btn btn-light border btn-sm">
                <i class="fa-solid fa-arrow-left me-1"></i>Back
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-3">
        {{-- Left Column: Profile & Actions --}}
        <div class="col-12 col-lg-4">
            <div class="card mb-3">
                <div class="card-body text-center">
                    @if($user->profile_image)
                        <img src="{{ $user->profile_image_url }}" class="avatar-circle avatar-lg mb-3 border" alt="{{ $user->name }}">
                    @else
                        <span class="avatar-circle avatar-lg bg-primary-subtle text-primary mx-auto mb-3">{{ $user->initials }}</span>
                    @endif
                    <h2 class="h5 fw-bold mb-1">{{ $user->name }}</h2>
                    <p class="text-muted small mb-2">{{ $user->email }}</p>
                    <x-admin.status-badge :status="$user->status" />

                    <hr>
                    <dl class="row text-start small mb-0">
                        <dt class="col-5 text-muted">Phone</dt>
                        <dd class="col-7">{{ $user->phone ?: '-' }}</dd>
                        <dt class="col-5 text-muted">Created</dt>
                        <dd class="col-7">{{ $user->created_at?->format('d M Y, h:i A') }}</dd>
                        <dt class="col-5 text-muted">Last Login</dt>
                        <dd class="col-7">{{ $user->last_login_at ? $user->last_login_at->format('d M Y, h:i A') : 'Never' }}</dd>
                        <dt class="col-5 text-muted">Last IP</dt>
                        <dd class="col-7">{{ $user->last_login_ip ?: '-' }}</dd>
                    </dl>
                </div>
            </div>

            {{-- Status Management --}}
            @can('admin_users.update_status')
                @if($user->id !== auth('admin')->id() && (! $user->isSuperAdmin() || auth('admin')->user()->isSuperAdmin()))
                    <div class="card mb-3">
                        <div class="card-header">Account Status</div>
                        <div class="card-body">
                            <form action="{{ route('admin.users.status', $user) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                @if($user->isActive())
                                    <input type="hidden" name="status" value="inactive">
                                    <p class="small text-muted">Deactivating prevents this administrator from signing in.</p>
                                    <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                                        <i class="fa-solid fa-user-slash me-1"></i>Deactivate Account
                                    </button>
                                @else
                                    <input type="hidden" name="status" value="active">
                                    <p class="small text-muted">Activate to restore sign-in access for this account.</p>
                                    <button type="submit" class="btn btn-success btn-sm w-100">
                                        <i class="fa-solid fa-user-check me-1"></i>Activate Account
                                    </button>
                                @endif
                            </form>
                        </div>
                    </div>
                @endif
            @endcan

            {{-- Password Reset --}}
            @can('admin_users.reset_password')
                @if(! $user->isSuperAdmin() || auth('admin')->user()->isSuperAdmin())
                    <div class="card">
                        <div class="card-header">Reset Password</div>
                        <div class="card-body">
                            <form action="{{ route('admin.users.reset-password', $user) }}" method="POST">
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
                @endif
            @endcan
        </div>

        {{-- Right Column: Roles, Permissions, Direct Permissions, Activity --}}
        <div class="col-12 col-lg-8">
            <div class="card mb-3">
                <div class="card-header">Roles &amp; Effective Permissions</div>
                <div class="card-body">
                    <div class="mb-3">
                        <div class="small fw-semibold text-muted text-uppercase mb-2">Assigned Roles</div>
                        @forelse($user->roles as $role)
                            <span class="badge {{ $role->name === 'Super Admin' ? 'badge-soft-warning' : 'badge-soft-primary' }} px-3 py-2 me-1">
                                {{ $role->name }}
                            </span>
                        @empty
                            <span class="text-muted small">No roles assigned.</span>
                        @endforelse
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <div class="small fw-semibold text-muted text-uppercase mb-2">
                                Via Roles ({{ $rolePermissions->count() }})
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                @forelse($rolePermissions as $perm)
                                    <span class="badge badge-soft-secondary">{{ $perm->name }}</span>
                                @empty
                                    <span class="text-muted small">None</span>
                                @endforelse
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="small fw-semibold text-muted text-uppercase mb-2">
                                Direct ({{ $directPermissions->count() }})
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                @forelse($directPermissions as $perm)
                                    <span class="badge badge-soft-info">{{ $perm->name }}</span>
                                @empty
                                    <span class="text-muted small">None</span>
                                @endforelse
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="small fw-semibold text-muted text-uppercase mb-2">
                                Effective ({{ $effectivePermissions->count() }})
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                @forelse($effectivePermissions as $perm)
                                    <span class="badge badge-soft-success">{{ $perm->name }}</span>
                                @empty
                                    <span class="text-muted small">None</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @if(auth('admin')->user()->isSuperAdmin())
                <div class="card mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Direct Administrator Permissions</span>
                        <span class="badge badge-soft-warning">Super Admin Only</span>
                    </div>
                    <div class="card-body">
                        <p class="small text-muted mb-3">
                            Direct permissions grant additional capabilities on top of role-derived permissions without removing role permissions.
                        </p>
                        <form action="{{ route('admin.users.direct-permissions', $user) }}" method="POST">
                            @csrf
                            @method('PUT')
                            @php
                                $directNames = $directPermissions->pluck('name')->all();
                                $roleNames = $rolePermissions->pluck('name')->all();
                            @endphp
                            <div class="row g-2 mb-3">
                                @foreach($groupedAllPermissions as $module => $perms)
                                    <div class="col-12 col-md-6">
                                        <div class="border rounded p-2 h-100">
                                            <div class="fw-semibold small text-uppercase text-muted mb-2">{{ str_replace('_', ' ', $module) }}</div>
                                            @foreach($perms as $perm)
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox"
                                                           name="permissions[]" value="{{ $perm->name }}"
                                                           id="direct_{{ $perm->id }}"
                                                           @checked(in_array($perm->name, $directNames))>
                                                    <label class="form-check-label small" for="direct_{{ $perm->id }}">
                                                        {{ $perm->name }}
                                                        @if(in_array($perm->name, $roleNames))
                                                            <span class="badge badge-soft-secondary ms-1">via role</span>
                                                        @endif
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fa-solid fa-floppy-disk me-1"></i>Save Direct Permissions
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header">Recent Activity</div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Activity</th>
                                <th>Module</th>
                                <th>Date/Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentActivities as $act)
                                <tr>
                                    <td class="small">{{ $act->description }}</td>
                                    <td><span class="badge badge-soft-secondary">{{ $act->log_name }}</span></td>
                                    <td class="small text-muted">{{ $act->created_at?->format('d M Y, h:i A') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4 small">No activity recorded for this administrator.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
