@extends('layouts.customer-auth')

@section('title', 'Verify Email')
@section('subtitle', 'Verify your email address to continue')

@section('content')
    <div class="text-center mb-4">
        <span class="stat-icon bg-primary-subtle text-primary mx-auto mb-3">
            <i class="fa-regular fa-envelope-open"></i>
        </span>
        <p class="small text-muted mb-0">
            Thanks for signing up! Before getting started, please verify your email address
            by clicking the link we sent to <strong>{{ auth('web')->user()?->email }}</strong>.
        </p>
    </div>

    <div class="d-grid gap-2">
        <form action="{{ route('verification.send') }}" method="POST">
            @csrf
            <button type="submit" class="btn btn-primary w-100">
                <i class="fa-solid fa-paper-plane me-2"></i>Resend Verification Email
            </button>
        </form>

        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="btn btn-light border w-100">
                <i class="fa-solid fa-right-from-bracket me-1"></i>Sign Out
            </button>
        </form>
    </div>
@endsection
