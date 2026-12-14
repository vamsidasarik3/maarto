@extends('layouts.admin-auth')

@section('title', 'Reset Password')
@section('subtitle', 'Set a new password for your administrator account')

@section('content')
    <form action="{{ route('admin.password.update') }}" method="POST" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="mb-3">
            <label for="email" class="form-label fw-medium">Email Address</label>
            <input type="email" name="email" id="email" value="{{ old('email', $email) }}"
                   class="form-control @error('email') is-invalid @enderror" required autofocus>
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label fw-medium">New Password</label>
            <div class="input-group">
                <input type="password" name="password" id="password"
                       class="form-control @error('password') is-invalid @enderror" required>
                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="#password">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>
            <div class="form-text">Minimum 8 characters with letters and numbers.</div>
            @error('password')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-4">
            <label for="password_confirmation" class="form-label fw-medium">Confirm New Password</label>
            <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required>
        </div>

        <div class="d-grid gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-key me-2"></i>Reset Password
            </button>
            <a href="{{ route('admin.login') }}" class="btn btn-light">Back to Sign In</a>
        </div>
    </form>
@endsection
