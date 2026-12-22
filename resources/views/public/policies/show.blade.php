@extends('layouts.public')

@section('title', $title . ' — Maarto')

@section('content')
<section class="py-5" style="background-color: var(--maarto-bg-alt);">
    <div class="container maarto-container">
        <div class="row justify-content-center">
            <div class="col-12 col-lg-9">
                <div class="bg-white rounded-4 border p-4 p-md-5 shadow-sm">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom pb-3 mb-4">
                        <div>
                            <span class="badge rounded-pill mb-2" style="background-color: var(--maarto-orange-soft); color: var(--maarto-orange-hover);">Maarto Legal &amp; Policies</span>
                            <h1 class="h3 fw-bold mb-1">{{ $title }}</h1>
                            <p class="small text-muted mb-0">{{ $subtitle }}</p>
                        </div>
                        <span class="small text-muted">Last updated: {{ $updatedAt }}</span>
                    </div>

                    <div class="d-flex flex-column gap-4">
                        @foreach($sections as $section)
                            <div>
                                <h2 class="h6 fw-bold mb-2" style="color: var(--maarto-brand);">{{ $section['heading'] }}</h2>
                                <p class="small text-muted mb-0 lh-lg">{{ $section['body'] }}</p>
                            </div>
                        @endforeach
                    </div>

                    <div class="border-top mt-4 pt-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex flex-wrap gap-3 small">
                            <a href="{{ route('policies.privacy') }}" class="text-decoration-none fw-semibold" style="color: var(--maarto-brand);">Privacy Policy</a>
                            <a href="{{ route('policies.terms') }}" class="text-decoration-none fw-semibold" style="color: var(--maarto-brand);">Terms &amp; Conditions</a>
                            <a href="{{ route('policies.refund') }}" class="text-decoration-none fw-semibold" style="color: var(--maarto-brand);">Refund Policy</a>
                        </div>
                        <a href="{{ route('home') }}" class="btn btn-brand-teal btn-pill-sm">Back to Home</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
