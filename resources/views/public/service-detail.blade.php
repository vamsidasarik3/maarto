@extends('layouts.public')

@section('title', $service->title . ' — ' . config('app.name', 'Maarto'))

@section('content')
    <section class="maarto-section maarto-section--alt py-4">
        <div class="container maarto-container">
            <nav aria-label="breadcrumb" class="mb-2">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                    @if($service->category)
                        <li class="breadcrumb-item"><a href="{{ route('categories.show', $service->category->slug) }}">{{ $service->category->name }}</a></li>
                    @endif
                    <li class="breadcrumb-item active">{{ $service->title }}</li>
                </ol>
            </nav>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h1 class="h2 fw-bold mb-1">{{ $service->title }}</h1>
                    <div class="small text-muted">
                        @if($service->rating_count > 0)
                            <span class="text-warning fw-bold me-2"><i class="fa-solid fa-star me-1"></i>{{ number_format((float) $service->rating_avg, 1) }}</span>
                            <span>({{ $service->rating_count }} verified review{{ $service->rating_count === 1 ? '' : 's' }})</span>
                        @else
                            <span>No reviews yet</span>
                        @endif
                        @if($service->duration_minutes)
                            &middot; <span>Approx. {{ $service->duration_minutes }} mins</span>
                        @endif
                    </div>
                </div>
                <div class="text-md-end">
                    <div class="text-meta">Starting Price</div>
                    <div class="h3 fw-bold text-primary mb-0">₹{{ number_format((float) $service->starting_price, 0) }}</div>
                </div>
            </div>
        </div>
    </section>

    <section class="maarto-section py-4">
        <div class="container maarto-container">
            <div class="row g-4">
                <div class="col-12 col-lg-8">
                    @if($service->image_url)
                        <img src="{{ $service->image_url }}" alt="{{ $service->title }}" class="img-fluid rounded-4 mb-4 border image-reveal">
                    @endif

                    <div class="maarto-card mb-4">
                        <h2 class="h5 fw-bold mb-3">Service Overview</h2>
                        <p class="mb-0">{{ $service->description ?: $service->short_description }}</p>
                    </div>

                    @if(!empty($service->included_features))
                        <div class="maarto-card mb-4">
                            <h2 class="h5 fw-bold mb-3">What's Included</h2>
                            <ul class="list-unstyled mb-0">
                                @foreach($service->included_features as $feat)
                                    <li class="mb-2"><i class="fa-solid fa-circle-check text-primary me-2"></i>{{ $feat }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if(!empty($service->addons))
                        <div class="maarto-card mb-4">
                            <h2 class="h5 fw-bold mb-3">Available Add-ons</h2>
                            <ul class="list-unstyled mb-0">
                                @foreach($service->addons as $addon)
                                    <li class="mb-2"><i class="fa-solid fa-plus text-info me-2"></i>{{ $addon }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Approved Ratings & Reviews --}}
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
                            <p class="small text-muted mb-0">No approved reviews for this service yet.</p>
                        @endforelse
                        @if($reviews->hasPages())
                            <div class="mt-3">{{ $reviews->links('pagination::bootstrap-5') }}</div>
                        @endif

                        @auth('web')
                            <hr class="my-4">
                            <h3 class="h6 fw-bold mb-2">Write a Review</h3>
                            <form action="{{ route('reviews.store') }}" method="POST">
                                @csrf
                                <input type="hidden" name="type" value="service">
                                <input type="hidden" name="id" value="{{ $service->id }}">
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
                        <h3 class="h5 fw-bold mb-2">Book This Service</h3>
                        @include('admin.partials.flash-messages')
                        @auth('web')
                            <form action="{{ route('bookings.store', $service->slug) }}" method="POST">
                                @csrf
                                <div class="mb-2">
                                    <label for="scheduled_date" class="form-label small fw-medium">Preferred Date *</label>
                                    <input type="date" name="scheduled_date" id="scheduled_date" min="{{ date('Y-m-d') }}" value="{{ old('scheduled_date', date('Y-m-d')) }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="mb-2">
                                    <label for="scheduled_slot" class="form-label small fw-medium">Time Slot *</label>
                                    <select name="scheduled_slot" id="scheduled_slot" class="form-select form-select-sm" required>
                                        <option value="09:00-11:00">09:00 AM – 11:00 AM</option>
                                        <option value="11:00-13:00">11:00 AM – 01:00 PM</option>
                                        <option value="14:00-16:00">02:00 PM – 04:00 PM</option>
                                        <option value="16:00-18:00">04:00 PM – 06:00 PM</option>
                                    </select>
                                </div>
                                @if(!empty($service->addons))
                                    <div class="mb-2">
                                        <label class="form-label small fw-medium">Optional Add-ons</label>
                                        @foreach($service->addons as $addon)
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="addons[]" value="{{ $addon }}" id="addon_{{ $loop->index }}">
                                                <label class="form-check-label small" for="addon_{{ $loop->index }}">{{ $addon }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="mb-3">
                                    @php $customerAddresses = auth('web')->user()->addresses()->get(); @endphp
                                    <x-address-selector :addresses="$customerAddresses" :customer="auth('web')->user()" />
                                </div>
                                <div class="mb-3">
                                    <label for="requirements" class="form-label small fw-medium">Notes / Requirements</label>
                                    <textarea name="requirements" id="requirements" rows="2" class="form-control form-control-sm" placeholder="Any special instructions..."></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-pill-sm w-100">
                                    Proceed to Service Booking
                                </button>
                            </form>
                        @else
                            <p class="small text-muted mb-3">Sign in to select a slot, add-ons, and saved address.</p>
                            <div class="d-grid gap-2">
                                <a href="{{ route('register') }}" class="btn btn-primary btn-pill-sm">Create Account to Book</a>
                                <a href="{{ route('login') }}" class="btn btn-outline-primary btn-pill-sm">Customer Sign In</a>
                            </div>
                        @endauth
                    </div>

                    @if($relatedServices->isNotEmpty())
                        <div class="maarto-card">
                            <h3 class="h6 fw-bold mb-3">Related Services</h3>
                            @foreach($relatedServices as $rel)
                                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                                    <a href="{{ route('services.show', $rel->slug) }}" class="small fw-medium text-decoration-none">{{ $rel->title }}</a>
                                    <span class="small fw-bold text-primary">₹{{ number_format((float) $rel->starting_price, 0) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection
