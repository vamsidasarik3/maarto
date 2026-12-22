@extends('layouts.public')

@section('title', 'Search Results — ' . config('app.name', 'Maarto'))

@section('content')
    <section class="maarto-section maarto-section--alt py-4">
        <div class="container maarto-container">
            <h1 class="h3 fw-bold mb-1">Search Results</h1>
            <p class="text-muted small mb-0">
                @if($q !== '')
                    Showing matches for <strong>"{{ $q }}"</strong>
                @else
                    Enter a keyword in the search bar above to discover services, products, and categories.
                @endif
            </p>
        </div>
    </section>

    <section class="maarto-section py-4">
        <div class="container maarto-container">
            @if($q === '' || ($services->isEmpty() && $products->isEmpty() && $categories->isEmpty()))
                <div class="empty-state">
                    <i class="fa-solid fa-magnifying-glass fs-2 mb-2 d-block opacity-50"></i>
                    No matching services, products, or categories found.
                    <div class="mt-3">
                        <a href="{{ route('browse') }}" class="btn btn-primary btn-pill-sm">Browse All Listings</a>
                    </div>
                </div>
            @else
                @if($categories->isNotEmpty())
                    <h2 class="h5 fw-bold mb-3">Categories</h2>
                    <div class="d-flex flex-wrap gap-2 mb-4">
                        @foreach($categories as $cat)
                            <a href="{{ route('categories.show', $cat->slug) }}" class="btn btn-outline-primary btn-pill-sm">{{ $cat->name }}</a>
                        @endforeach
                    </div>
                @endif

                @if($services->isNotEmpty())
                    <h2 class="h5 fw-bold mb-3">Services</h2>
                    <div class="row g-3 mb-4">
                        @foreach($services as $service)
                            <div class="col-12 col-md-4">
                                <div class="maarto-card d-flex flex-column justify-content-between">
                                    <div>
                                        <span class="badge badge-soft-primary mb-2">{{ $service->category?->name }}</span>
                                        <h3 class="h6 fw-bold mb-2">{{ $service->title }}</h3>
                                        <p class="small text-muted mb-3">{{ \Illuminate\Support\Str::limit($service->short_description, 90) }}</p>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                        <span class="fw-bold text-primary">₹{{ number_format((float) $service->starting_price, 0) }}</span>
                                        <a href="{{ route('services.show', $service->slug) }}" class="btn btn-primary btn-pill-sm">View</a>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if($products->isNotEmpty())
                    <h2 class="h5 fw-bold mb-3">Products</h2>
                    <div class="row g-3">
                        @foreach($products as $product)
                            <div class="col-12 col-md-4">
                                <div class="maarto-card d-flex flex-column justify-content-between">
                                    <div>
                                        <span class="badge badge-soft-secondary mb-2">{{ $product->category?->name }}</span>
                                        <h3 class="h6 fw-bold mb-2">{{ $product->title }}</h3>
                                        <p class="small text-muted mb-3">{{ \Illuminate\Support\Str::limit($product->short_description, 90) }}</p>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                        <span class="fw-bold text-primary">₹{{ number_format((float) $product->price, 0) }}</span>
                                        <a href="{{ route('products.show', $product->slug) }}" class="btn btn-outline-primary btn-pill-sm">View</a>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    </section>
@endsection
