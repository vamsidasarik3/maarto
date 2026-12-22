@extends('layouts.public')

@section('title', 'Browse Services & Products — ' . config('app.name', 'Maarto'))

@section('content')
    <section class="maarto-section maarto-section--alt py-4">
        <div class="container maarto-container">
            <h1 class="h3 fw-bold mb-1">Browse Maarto</h1>
            <p class="text-muted small mb-0">Filter services and products by category, subcategory, price range, and customer rating.</p>
        </div>
    </section>

    <section class="maarto-section py-4">
        <div class="container maarto-container">
            <div class="row g-4">
                {{-- Filter Sidebar --}}
                <div class="col-12 col-lg-3">
                    <div class="maarto-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="h6 fw-bold mb-0">Filters</h2>
                            <a href="{{ route('browse') }}" class="small text-decoration-none">Clear All</a>
                        </div>

                        <form action="{{ route('browse') }}" method="GET">
                            <div class="mb-3">
                                <label for="q" class="form-label small fw-medium">Search</label>
                                <input type="text" name="q" id="q" class="form-control form-control-sm" value="{{ request('q') }}" placeholder="Keyword...">
                            </div>

                            <div class="mb-3">
                                <label for="type" class="form-label small fw-medium">Type</label>
                                <select name="type" id="type" class="form-select form-select-sm">
                                    <option value="all" @selected($type === 'all')>All (Services &amp; Products)</option>
                                    <option value="services" @selected($type === 'services')>Services Only</option>
                                    <option value="products" @selected($type === 'products')>Products Only</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="category" class="form-label small fw-medium">Category</label>
                                <select name="category" id="category" class="form-select form-select-sm">
                                    <option value="">All Categories</option>
                                    @foreach($categories as $cat)
                                        <option value="{{ $cat->slug }}" @selected(request('category') === $cat->slug)>{{ $cat->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            @if($selectedCategory && $selectedCategory->children->isNotEmpty())
                                <div class="mb-3">
                                    <label for="subcategory" class="form-label small fw-medium">Subcategory</label>
                                    <select name="subcategory" id="subcategory" class="form-select form-select-sm">
                                        <option value="">All Subcategories</option>
                                        @foreach($selectedCategory->children as $sub)
                                            <option value="{{ $sub->slug }}" @selected(request('subcategory') === $sub->slug)>{{ $sub->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif

                            @if(isset($brands) && $brands->isNotEmpty())
                                <div class="mb-3">
                                    <label for="brand" class="form-label small fw-medium">Brand</label>
                                    <select name="brand" id="brand" class="form-select form-select-sm">
                                        <option value="">All Brands</option>
                                        @foreach($brands as $b)
                                            <option value="{{ $b->slug }}" @selected(request('brand') === $b->slug)>{{ $b->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif

                            <div class="mb-3 form-check">
                                <input class="form-check-input" type="checkbox" name="in_stock" id="in_stock" value="1" @checked(request()->boolean('in_stock'))>
                                <label class="form-check-label small" for="in_stock">In Stock Only</label>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label for="min_price" class="form-label small fw-medium">Min ₹</label>
                                    <input type="number" name="min_price" id="min_price" class="form-control form-control-sm" value="{{ request('min_price') }}" min="0">
                                </div>
                                <div class="col-6">
                                    <label for="max_price" class="form-label small fw-medium">Max ₹</label>
                                    <input type="number" name="max_price" id="max_price" class="form-control form-control-sm" value="{{ request('max_price') }}" min="0">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="min_rating" class="form-label small fw-medium">Minimum Rating</label>
                                <select name="min_rating" id="min_rating" class="form-select form-select-sm">
                                    <option value="">Any Rating</option>
                                    <option value="4" @selected(request('min_rating') === '4')>4.0+ Stars</option>
                                    <option value="3" @selected(request('min_rating') === '3')>3.0+ Stars</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="sort" class="form-label small fw-medium">Sort By</label>
                                <select name="sort" id="sort" class="form-select form-select-sm">
                                    <option value="latest" @selected($sort === 'latest')>Latest</option>
                                    <option value="price_asc" @selected($sort === 'price_asc')>Price: Low to High</option>
                                    <option value="price_desc" @selected($sort === 'price_desc')>Price: High to Low</option>
                                    <option value="popular" @selected($sort === 'popular')>Popular</option>
                                    <option value="recommended" @selected($sort === 'recommended')>Recommended</option>
                                    <option value="rating_desc" @selected($sort === 'rating_desc')>Highest Rated</option>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-primary btn-pill-sm w-100">Apply Filters</button>
                        </form>
                    </div>
                </div>

                {{-- Results --}}
                <div class="col-12 col-lg-9">
                    @if($services)
                        <h2 class="h5 fw-bold mb-3">Services ({{ $services->total() }})</h2>
                        <div class="row g-3 mb-4 stagger-children">
                            @forelse($services as $service)
                                <div class="col-12 col-md-6 col-xl-4">
                                    <div class="maarto-card maarto-service-card d-flex flex-column justify-content-between">
                                        <div>
                                            <span class="badge badge-soft-primary mb-2">{{ $service->category?->name }}</span>
                                            <h3 class="h6 fw-bold mb-2">{{ $service->title }}</h3>
                                            <p class="small text-muted mb-3">{{ \Illuminate\Support\Str::limit($service->short_description, 85) }}</p>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                            <span class="fw-bold text-primary">₹{{ number_format((float) $service->starting_price, 0) }}</span>
                                            <a href="{{ route('services.show', $service->slug) }}" class="btn btn-outline-primary btn-pill-sm">View</a>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="col-12"><div class="empty-state">No services match your filters.</div></div>
                            @endforelse
                        </div>
                        @if($services->hasPages())
                            <div class="mb-4">{{ $services->links('pagination::bootstrap-5') }}</div>
                        @endif
                    @endif

                    @if($products)
                        <h2 class="h5 fw-bold mb-3">Products ({{ $products->total() }})</h2>
                        <div class="row g-3 stagger-children">
                            @forelse($products as $product)
                                <div class="col-12 col-md-6 col-xl-4">
                                    <div class="maarto-card d-flex flex-column justify-content-between">
                                        <div>
                                            <span class="badge badge-soft-secondary mb-2">{{ $product->category?->name }}</span>
                                            <h3 class="h6 fw-bold mb-2">{{ $product->title }}</h3>
                                            <p class="small text-muted mb-3">{{ \Illuminate\Support\Str::limit($product->short_description, 85) }}</p>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                            <span class="fw-bold text-primary">₹{{ number_format((float) $product->price, 0) }}</span>
                                            <a href="{{ route('products.show', $product->slug) }}" class="btn btn-outline-primary btn-pill-sm">View</a>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="col-12"><div class="empty-state">No products match your filters.</div></div>
                            @endforelse
                        </div>
                        @if($products->hasPages())
                            <div class="mt-4">{{ $products->links('pagination::bootstrap-5') }}</div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection
