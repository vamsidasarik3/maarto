@extends('layouts.public')

@section('title', $category->name . ' — ' . config('app.name', 'Maarto'))

@section('content')
    <section class="maarto-section maarto-section--alt py-4">
        <div class="container maarto-container">
            <nav aria-label="breadcrumb" class="mb-2">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                    @if($category->parent)
                        <li class="breadcrumb-item"><a href="{{ route('categories.show', $category->parent->slug) }}">{{ $category->parent->name }}</a></li>
                    @endif
                    <li class="breadcrumb-item active">{{ $category->name }}</li>
                </ol>
            </nav>
            <h1 class="h2 fw-bold mb-1">{{ $category->name }}</h1>
            @if($category->description)
                <p class="text-muted mb-0">{{ $category->description }}</p>
            @endif
        </div>
    </section>

    <section class="maarto-section py-4">
        <div class="container maarto-container">
            @if($category->children->isNotEmpty())
                <h2 class="h5 fw-bold mb-3">Subcategories</h2>
                <div class="d-flex flex-wrap gap-2 mb-4">
                    @foreach($category->children as $sub)
                        <a href="{{ route('categories.show', $sub->slug) }}" class="btn btn-outline-primary btn-pill-sm">
                            {{ $sub->name }}
                        </a>
                    @endforeach
                </div>
            @endif

            <h2 class="h5 fw-bold mb-3">Services ({{ $services->total() }})</h2>
            <div class="row g-3 mb-4 stagger-children">
                @forelse($services as $service)
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="maarto-card maarto-service-card d-flex flex-column justify-content-between">
                            <div>
                                <h3 class="h6 fw-bold mb-2">{{ $service->title }}</h3>
                                <p class="small text-muted mb-3">{{ \Illuminate\Support\Str::limit($service->short_description, 95) }}</p>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                <span class="fw-bold text-primary">From ₹{{ number_format((float) $service->starting_price, 0) }}</span>
                                <a href="{{ route('services.show', $service->slug) }}" class="btn btn-primary btn-pill-sm">Details</a>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12"><div class="empty-state">No services in this category yet.</div></div>
                @endforelse
            </div>

            @if($products->total() > 0)
                <h2 class="h5 fw-bold mb-3">Products ({{ $products->total() }})</h2>
                <div class="row g-3 stagger-children">
                    @foreach($products as $product)
                        <div class="col-12 col-md-6 col-lg-4">
                            <div class="maarto-card d-flex flex-column justify-content-between">
                                <div>
                                    <h3 class="h6 fw-bold mb-2">{{ $product->title }}</h3>
                                    <p class="small text-muted mb-3">{{ \Illuminate\Support\Str::limit($product->short_description, 95) }}</p>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                    <span class="fw-bold text-primary">₹{{ number_format((float) $product->price, 0) }}</span>
                                    <a href="{{ route('products.show', $product->slug) }}" class="btn btn-outline-primary btn-pill-sm">Details</a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
