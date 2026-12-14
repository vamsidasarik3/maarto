@extends('layouts.customer-auth')

@section('title', 'Create Account')
@section('subtitle', 'Create your Maarto customer account')

@section('content')
    <form action="{{ route('register.submit') }}" method="POST" novalidate>
        @csrf

        <div class="mb-3">
            <label for="name" class="form-label fw-medium">Full Name <span class="text-danger">*</span></label>
            <input type="text" name="name" id="name" value="{{ old('name') }}"
                   class="form-control @error('name') is-invalid @enderror" required autofocus autocomplete="name">
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="email" class="form-label fw-medium">Email Address <span class="text-danger">*</span></label>
            <input type="email" name="email" id="email" value="{{ old('email') }}"
                   class="form-control @error('email') is-invalid @enderror" required autocomplete="email">
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="phone" class="form-label fw-medium">Mobile Number <span class="text-danger">*</span></label>
            <input type="text" name="phone" id="phone" value="{{ old('phone') }}"
                   class="form-control @error('phone') is-invalid @enderror" placeholder="+91 98765 43210" required autocomplete="tel">
            @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label fw-medium">Password <span class="text-danger">*</span></label>
            <div class="input-group">
                <input type="password" name="password" id="password"
                       class="form-control @error('password') is-invalid @enderror" required autocomplete="new-password">
                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="#password" aria-label="Toggle password visibility">
                    <i class="fa-regular fa-eye"></i>
                </button>
            </div>
            <div class="form-text">Minimum 8 characters with letters and numbers.</div>
            @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="password_confirmation" class="form-label fw-medium">Confirm Password <span class="text-danger">*</span></label>
            <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required autocomplete="new-password">
        </div>

        <div class="mb-4 form-check">
            <input type="checkbox" class="form-check-input @error('terms') is-invalid @enderror" id="terms" name="terms" value="1" {{ old('terms') ? 'checked' : '' }} required>
            <label class="form-check-label small" for="terms">
                I agree to the Terms and Conditions and Privacy Policy.
            </label>
            @error('terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="d-grid mb-3">
            <button type="submit" class="btn btn-primary btn-lg">
                <i class="fa-solid fa-user-plus me-2"></i>Create Account
            </button>
        </div>
    </form>

    <div class="text-center text-muted small my-3">&mdash; or &mdash;</div>

    <div class="d-grid mb-4">
        <a href="{{ route('auth.google') }}" class="btn btn-light border">
            <i class="fa-brands fa-google text-danger me-2"></i>Continue with Google
        </a>
    </div>

    <p class="text-center small text-muted mb-0">
        Already have an account?
        <a href="{{ route('login') }}" class="text-decoration-none fw-semibold">Sign In</a>
    </p>
@endsection
