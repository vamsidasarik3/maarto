@extends('layouts.customer-auth')

@section('title', 'Verify Email')
@section('auth_icon', 'fa-envelope-open-text')
@section('heading', 'Verify Your Email')
@section('subtitle', 'One quick confirmation before accessing your dashboard')

@section('auth_content')
    <div class="text-center mb-4">
        <p class="small text-muted mb-0">
            Thanks for signing up! Please verify your email address by clicking the link we sent to
            <strong class="text-dark">{{ auth('web')->user()?->email }}</strong>.
        </p>
    </div>

    <div class="d-grid gap-2">
        <form action="{{ route('verification.send') }}" method="POST" class="maarto-auth-form">
            @csrf
            <button type="submit" class="btn btn-main-yellow btn-pill w-100" data-loading-text="Sending email...">
                <i class="fa-solid fa-paper-plane me-2"></i>Resend Verification Email
            </button>
        </form>

        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="btn maarto-btn-social w-100">
                <i class="fa-solid fa-right-from-bracket me-1"></i>Sign Out
            </button>
        </form>
    </div>
@endsection
