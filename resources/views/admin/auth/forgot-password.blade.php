@extends('layouts.admin-auth')

@section('title', 'Forgot Password')
@section('subtitle', 'Request a password reset link for your admin account')

@section('content')
    <form action="{{ route('admin.password.email') }}" method="POST" novalidate>
        @csrf

        <div class="mb-4">
            <label for="email" class="form-label fw-medium">Administrator Email</label>
            <div class="input-group">
                <span class="input-group-text bg-light"><i class="fa-regular fa-envelope text-muted"></i></span>
                <input type="email" name="email" id="email" value="{{ old('email') }}"
                       class="form-control @error('email') is-invalid @enderror"
                       placeholder="admin@maarto.local" required autofocus>
            </div>
            @error('email')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="d-grid gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-paper-plane me-2"></i>Send Reset Link
            </button>
            <a href="{{ route('admin.login') }}" class="btn btn-light">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Sign In
            </a>
        </div>
    </form>
@endsection
