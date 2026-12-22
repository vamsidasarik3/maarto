@extends('layouts.public')

@section('title', 'Something Went Wrong — Maarto')

@section('content')
    <div class="container py-5 my-4 text-center">
        <div class="mx-auto" style="max-width: 520px;">
            <div class="display-3 fw-bold text-warning mb-2">500</div>
            <h1 class="h3 fw-bold mb-2">Something Went Wrong</h1>
            <p class="text-muted mb-4">
                We encountered an unexpected error while processing your request. Please try again in a moment.
            </p>
            <a href="{{ route('home') }}" class="btn btn-primary btn-pill">
                <i class="fa-solid fa-house me-1"></i>Back to Home
            </a>
        </div>
    </div>
@endsection
