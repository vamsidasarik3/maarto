@extends('layouts.customer-auth')

@section('title', 'Forgot Password')
@section('auth_icon', 'fa-key')
@section('heading', 'Reset Your Password')
@section('subtitle', 'Enter your registered email and we will send you a reset link')

@section('auth_content')
    <form action="{{ route('password.email') }}" method="POST" class="maarto-auth-form" novalidate>
        @csrf

        <div class="mb-4">
            <label for="email" class="form-label">Email Address</label>
            <div class="input-group maarto-auth-input-group">
                <span class="input-group-text"><i class="fa-regular fa-envelope"></i></span>
                <input type="email" name="email" id="email" value="{{ old('email') }}"
                       class="form-control @error('email') is-invalid @enderror"
                       placeholder="you@example.com" required autofocus autocomplete="email">
            </div>
            @error('email')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="d-grid gap-2">
            <button type="submit" class="btn btn-main-yellow btn-pill" data-loading-text="Sending link...">
                <i class="fa-solid fa-paper-plane me-2"></i>Send Reset Link
            </button>
            <a href="{{ route('login') }}" class="btn maarto-btn-social">
                <i class="fa-solid fa-arrow-left me-1"></i>Back to Sign In
            </a>
        </div>
    </form>
@endsection
