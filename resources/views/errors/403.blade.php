@extends('layouts.public')

@section('title', 'Access Denied — Maarto')

@section('content')
    <div class="container py-5 my-4 text-center">
        <div class="mx-auto" style="max-width: 520px;">
            <div class="display-3 fw-bold text-danger mb-2">403</div>
            <h1 class="h3 fw-bold mb-2">Access Denied</h1>
            <p class="text-muted mb-4">
                {{ $exception->getMessage() ?: 'You do not have permission to access this resource.' }}
            </p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <a href="{{ route('home') }}" class="btn btn-primary btn-pill">
                    <i class="fa-solid fa-house me-1"></i>Back to Home
                </a>
                @auth('web')
                    <a href="{{ route('dashboard') }}" class="btn btn-outline-primary btn-pill">Customer Dashboard</a>
                @endauth
            </div>
        </div>
    </div>
@endsection
