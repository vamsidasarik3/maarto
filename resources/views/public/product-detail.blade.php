@extends('layouts.public')

@section('title', $product->title . ' — ' . config('app.name', 'Maarto'))

@section('content')
    <section class="maarto-section maarto-section--alt py-4">
        <div class="container maarto-container">
            <nav aria-label="breadcrumb" class="mb-2">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                    @if($product->category)
                        <li class="breadcrumb-item"><a href="{{ route('categories.show', $product->category->slug) }}">{{ $product->category->name }}</a></li>
                    @endif
                    <li class="breadcrumb-item active">{{ $product->title }}</li>
                </ol>
            </nav>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h1 class="h2 fw-bold mb-1">{{ $product->title }}</h1>
                    <div class="small text-muted">
                        @if($product->rating_count > 0)
                            <span class="text-warning fw-bold me-2"><i class="fa-solid fa-star me-1"></i>{{ number_format((float) $product->rating_avg, 1) }}</span>
                            <span>({{ $product->rating_count }} verified review{{ $product->rating_count === 1 ? '' : 's' }})</span>
                        @else
                            <span>No reviews yet</span>
                        @endif
                        &middot;
                        <span class="badge {{ $product->isInStock() ? 'badge-soft-success' : 'badge-soft-danger' }}">
                            {{ $product->isInStock() ? "In Stock ({$product->stock_qty})" : 'Out of Stock' }}
                        </span>
                        @if($product->sku)
                            &middot; <span class="text-muted">SKU: {{ $product->sku }}</span>
                        @endif
                    </div>
                </div>
                <div class="text-md-end">
                    <div class="h3 fw-bold text-primary mb-0">₹{{ number_format((float) $product->price, 0) }}</div>
                    @if($product->compare_at_price && $product->compare_at_price > $product->price)
                        <div class="small text-muted text-decoration-line-through">₹{{ number_format((float) $product->compare_at_price, 0) }}</div>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <section class="maarto-section py-4">
        <div class="container maarto-container">
            <div class="row g-4">
                <div class="col-12 col-lg-8">
                    @if($product->image_url)
                        <img src="{{ $product->image_url }}" alt="{{ $product->title }}" class="img-fluid rounded-4 mb-4 border image-reveal">
                    @endif

                    <div class="maarto-card mb-4">
                        <h2 class="h5 fw-bold mb-3">Product Description</h2>
                        <p class="mb-0">{{ $product->description ?: $product->short_description }}</p>
                    </div>

                    @if(!empty($product->specifications))
                        <div class="maarto-card mb-4">
                            <h2 class="h5 fw-bold mb-3">Specifications</h2>
                            <ul class="list-unstyled mb-0">
                                @foreach($product->specifications as $spec)
                                    <li class="mb-2"><i class="fa-solid fa-check text-primary me-2"></i>{{ $spec }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if(!empty($product->variants))
                        <div class="maarto-card mb-4">
                            <h2 class="h5 fw-bold mb-3">Available Variants</h2>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach($product->variants as $variant)
                                    <span class="badge badge-soft-secondary px-3 py-2">{{ $variant }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="maarto-card">
                        <h2 class="h5 fw-bold mb-3">Ratings &amp; Reviews</h2>
                        @forelse($reviews as $review)
                            <div class="border-bottom pb-3 mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <div>
                                        <span class="fw-bold small">{{ $review->user?->name ?? 'Customer' }}</span>
                                        <span class="text-muted small ms-2">{{ $review->created_at?->format('d M Y') }}</span>
                                    </div>
                                    <span class="text-warning small">{{ $review->rating }} / 5 <i class="fa-solid fa-star"></i></span>
                                </div>
                                @if($review->title)<div class="fw-semibold small mb-1">{{ $review->title }}</div>@endif
                                <p class="small text-muted mb-0">{{ $review->comment }}</p>
                            </div>
                        @empty
                            <p class="small text-muted mb-0">No approved reviews for this product yet.</p>
                        @endforelse
                        @if($reviews->hasPages())
                            <div class="mt-3">{{ $reviews->links('pagination::bootstrap-5') }}</div>
                        @endif

                        @auth('web')
                            <hr class="my-4">
                            <h3 class="h6 fw-bold mb-2">Write a Review</h3>
                            <form action="{{ route('reviews.store') }}" method="POST">
                                @csrf
                                <input type="hidden" name="type" value="product">
                                <input type="hidden" name="id" value="{{ $product->id }}">
                                <div class="row g-2 mb-2">
                                    <div class="col-4">
                                        <select name="rating" class="form-select form-select-sm" required>
                                            <option value="5">5 Stars</option>
                                            <option value="4">4 Stars</option>
                                            <option value="3">3 Stars</option>
                                            <option value="2">2 Stars</option>
                                            <option value="1">1 Star</option>
                                        </select>
                                    </div>
                                    <div class="col-8">
                                        <input type="text" name="title" class="form-control form-control-sm" placeholder="Review headline (optional)">
                                    </div>
                                </div>
                                <textarea name="comment" rows="2" class="form-control form-control-sm mb-2" placeholder="Share your experience..." required></textarea>
                                <button type="submit" class="btn btn-outline-primary btn-pill-sm">Submit Review</button>
                            </form>
                        @endauth
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="maarto-card mb-4">
                        <h3 class="h5 fw-bold mb-3">Add to Cart</h3>
                        @include('admin.partials.flash-messages')
                        @if($product->isInStock())
                            <form action="{{ route('cart.add') }}" method="POST">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $product->id }}">

                                @if(!empty($product->variants))
                                    <div class="mb-3">
                                        <label for="variant" class="form-label small fw-medium">Select Variant</label>
                                        <select name="variant" id="variant" class="form-select form-select-sm">
                                            @foreach($product->variants as $variant)
                                                <option value="{{ $variant }}">{{ $variant }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif

                                <div class="mb-3">
                                    <label for="quantity" class="form-label small fw-medium">Quantity</label>
                                    <input type="number" name="quantity" id="quantity" value="1" min="1" max="{{ $product->stock_qty }}" class="form-control form-control-sm" required>
                                </div>

                                <button type="submit" class="btn btn-primary btn-pill-sm w-100">
                                    <i class="fa-solid fa-cart-plus me-1"></i>Add to Cart
                                </button>
                            </form>
                        @else
                            <div class="alert alert-warning small mb-0">Currently out of stock.</div>
                        @endif
                    </div>

                    @if($relatedProducts->isNotEmpty())
                        <div class="maarto-card">
                            <h3 class="h6 fw-bold mb-3">Related Products</h3>
                            @foreach($relatedProducts as $rel)
                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                                    <a href="{{ route('products.show', $rel->slug) }}" class="small fw-medium text-decoration-none">{{ $rel->title }}</a>
                                    <span class="small fw-bold text-primary">₹{{ number_format((float) $rel->price, 0) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection
