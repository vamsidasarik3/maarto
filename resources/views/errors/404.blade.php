@extends('layouts.public')

@section('title', 'Page Not Found — Maarto')

@section('content')
    <div class="container py-5 my-4 text-center">
        <div class="mx-auto" style="max-width: 520px;">
            <div class="display-3 fw-bold text-primary mb-2">404</div>
            <h1 class="h3 fw-bold mb-2">Page Not Found</h1>
            <p class="text-muted mb-4">
                Sorry, we couldn't find the page you're looking for. It may have been moved or is no longer available.
            </p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <a href="{{ route('home') }}" class="btn btn-primary btn-pill">
                    <i class="fa-solid fa-house me-1"></i>Back to Home
                </a>
                <a href="{{ route('browse') }}" class="btn btn-outline-primary btn-pill">
                    <i class="fa-solid fa-compass me-1"></i>Browse Services
                </a>
            </div>
        </div>
    </div>
@endsection
