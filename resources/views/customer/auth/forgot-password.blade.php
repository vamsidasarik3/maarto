@extends('layouts.customer-auth')

@section('title', 'Forgot Password')
@section('subtitle', 'Request a password reset link for your account')

@section('content')
    <form action="{{ route('password.email') }}" method="POST" novalidate>
        @csrf

        <div class="mb-4">
            <label for="email" class="form-label fw-medium">Email Address</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fa-regular fa-envelope"></i></span>
                <input type="email" name="email" id="email" value="{{ old('email') }}"
                       class="form-control @error('email') is-invalid @enderror"
                       placeholder="you@example.com" required autofocus>
            </div>
            @error('email')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="d-grid gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-paper-plane me-2"></i>Send Reset Link
            </button>
            <a href="{{ route('login') }}" class="btn btn-light border">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Sign In
            </a>
        </div>
    </form>
@endsection
