@extends('layouts.public')

@section('title', config('app.name', 'Maarto') . ' — Book Home Services & Events')

@section('hero_header')
    @php
        $heroBgUrl = $heroBanner?->image_url ?? asset('assets/images/hero-indian-home.jpg');
    @endphp
    <div class="maarto-hero-wrap" style="background-image: url('{{ $heroBgUrl }}');">
        @include('public.partials.header')

        {{-- 1. Hero with Full-Bleed Photo & Left Overlay Text --}}
        <section class="maarto-hero gsap-hero">
            <div class="container maarto-container">
                <div class="row align-items-center">
                    <div class="col-12 col-lg-7 col-xl-6">
                        <h1 class="maarto-hero-title gsap-hero-title">
                            {{ $heroBanner?->title ?? 'Home services, booked in seconds.' }}
                        </h1>

                        <p class="maarto-hero-subtitle gsap-hero-subtitle">
                            {{ $heroBanner?->subtitle ?? 'Book home cleaning, plumbing, electrical, AC repair, and event services with upfront pricing across India.' }}
                        </p>

                        <form action="{{ route('browse') }}" method="GET" class="maarto-hero-search-bar gsap-hero-cta">
                            <div class="row g-2 align-items-center">
                                <div class="col-12 col-sm">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-transparent border-0 text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                                        <input type="text" name="q" class="form-control" placeholder="What do you need?">
                                    </div>
                                </div>
                                <div class="col-12 col-sm-4 border-sm-start">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-transparent border-0 text-muted"><i class="fa-solid fa-location-dot"></i></span>
                                        <input type="text" name="city" class="form-control" value="{{ auth('web')->user()?->default_city }}" placeholder="Your city">
                                    </div>
                                </div>
                                <div class="col-12 col-sm-auto d-grid d-sm-flex justify-content-sm-end">
                                    <button type="submit" class="btn btn-main-yellow maarto-hero-search-btn" aria-label="Search services" title="Search services">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                        <span class="d-sm-none ms-2 fw-semibold">Search</span>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@section('content')

    {{-- 2. Categories (Pop-Out Cut-Out Images 720x800 WebP on pale teal/yellow/cream) --}}
    @if($categories->isNotEmpty())
        <section class="maarto-section" id="services">
            <div class="container maarto-container">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4 section-reveal">
                    <div>
                        <h2 class="maarto-section-title">Browse by category</h2>
                        <p class="maarto-section-subtitle mb-0">Pick a category to view available services.</p>
                    </div>
                    <a href="{{ route('browse') }}" class="btn btn-outline-secondary btn-pill-sm">View all</a>
                </div>

                <div class="row g-4 justify-content-center maarto-cat-grid">
                    @foreach($categories as $cat)
                        @php
                            $tintClass = 'maarto-cat-card--tint-' . (($loop->index % 3) + 1);
                            $catPhoto = $cat->image_url
                                ?: (file_exists(public_path('assets/images/categories/' . $cat->slug . '.webp'))
                                    ? asset('assets/images/categories/' . $cat->slug . '.webp')
                                    : asset('assets/images/categories/home-cleaning.webp'));
                            $catAlt = $cat->image_alt ?: ($cat->name . ' professional');
                        @endphp
                        <div class="col-12 col-sm-6 col-md-4 col-lg-3 clip-reveal" style="--mt-i: {{ $loop->index }};">
                            <a href="{{ route('categories.show', $cat->slug) }}" class="text-decoration-none d-block h-100">
                                <div class="maarto-cat-card {{ $tintClass }}">
                                    <div class="maarto-cat-stage">
                                        <span class="maarto-cat-circle"></span>
                                        <img src="{{ $catPhoto }}" alt="{{ $catAlt }}" class="maarto-cat-cutout clip-reveal-media" loading="lazy">
                                    </div>
                                    <div class="maarto-cat-label">
                                        <h3 class="h6 fw-bold mb-0">{{ $cat->name }}</h3>
                                        <i class="fa-solid fa-chevron-right small text-muted"></i>
                                    </div>
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- 3. Offers Banner --}}
    @if($promoBanners->isNotEmpty())
        <section class="maarto-section maarto-section--pale py-4" id="offers">
            <div class="container maarto-container">
                <div class="row g-3 stagger-children">
                    @foreach($promoBanners as $promo)
                        <div class="col-12 col-md-4">
                            <div class="maarto-card d-flex flex-column justify-content-between">
                                <div>
                                    <h3 class="h6 fw-bold mb-1">{{ $promo->title }}</h3>
                                    <p class="small text-muted mb-3">{{ $promo->subtitle }}</p>
                                </div>
                                @if($promo->cta_url)
                                    <a href="{{ $promo->cta_url }}" class="btn btn-brand-teal btn-pill-sm align-self-start">
                                        {{ $promo->cta_text ?: 'View Offer' }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- 4. Popular Services (Photo, Name, Price, Duration, Book now) --}}
    @if($featuredServices->isNotEmpty())
        <section class="maarto-section maarto-section--pale" id="popular-services">
            <div class="container maarto-container">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4 section-reveal">
                    <div>
                        <h2 class="maarto-section-title">Popular services</h2>
                        <p class="maarto-section-subtitle mb-0">Clear upfront pricing and estimated service duration.</p>
                    </div>
                    <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-outline-secondary btn-pill-sm">All services</a>
                </div>

                <div class="row g-4">
                    @foreach($featuredServices as $service)
                        @php
                            $svcSlug = $service->category?->slug;
                            $svcPhoto = $service->image_url
                                ?: ($svcSlug && file_exists(public_path('assets/images/services/' . $svcSlug . '.webp'))
                                    ? asset('assets/images/services/' . $svcSlug . '.webp')
                                    : asset('assets/images/services/home-cleaning.webp'));
                            $svcAlt = $service->image_alt ?: $service->title;
                        @endphp
                        <div class="col-12 col-md-6 col-lg-4 clip-reveal" style="--mt-i: {{ $loop->index }};">
                            <article class="maarto-svc-card d-flex flex-column justify-content-between">
                                <div>
                                    <div class="maarto-svc-media-wrap clip-reveal-media">
                                        <img src="{{ $svcPhoto }}" alt="{{ $svcAlt }}" class="maarto-svc-media maarto-blur-load" loading="lazy">
                                        @if($service->duration_minutes)
                                            <span class="maarto-duration-pill"><i class="fa-regular fa-clock me-1"></i>{{ $service->duration_minutes }} mins</span>
                                        @endif
                                    </div>
                                    <div class="p-3 pb-2">
                                        <h3 class="h5 fw-bold mb-2">{{ $service->title }}</h3>
                                        @if($service->short_description)
                                            <p class="small text-muted maarto-service-desc">{{ \Illuminate\Support\Str::limit($service->short_description, 85) }}</p>
                                        @endif
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center px-3 pb-2">
                                    <span class="fw-bold fs-5">₹{{ number_format((float) $service->starting_price, 0) }}</span>
                                    <a href="{{ route('services.show', $service->slug) }}" class="btn btn-brand-teal btn-pill-sm">
                                        Book now
                                    </a>
                                </div>
                            </article>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- 5. Events (Birthdays, Weddings, Performers) --}}
    <section class="maarto-section" id="events">
        <div class="container maarto-container">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4 section-reveal">
                <div>
                    <h2 class="maarto-section-title">Events &amp; celebrations</h2>
                    <p class="maarto-section-subtitle mb-0">Plan birthdays, weddings, and private gatherings with live performers.</p>
                </div>
            </div>

            <div class="maarto-evs">
                <a href="{{ route('events.category', 'birthday-party') }}" class="maarto-ev clip-reveal" style="--mt-i: 0;">
                    <img src="{{ asset('assets/images/events/birthdays.webp') }}" alt="Birthday parties decor and photography" class="maarto-blur-load" loading="lazy">
                    <div class="maarto-ev-overlay">
                        <h3>Birthday Parties</h3>
                        <p>Decor, hosts, photography, and home celebration setups tailored to your budget.</p>
                    </div>
                </a>
                <a href="{{ route('events.category', 'wedding-engagement') }}" class="maarto-ev clip-reveal" style="--mt-i: 1;">
                    <img src="{{ asset('assets/images/events/weddings.webp') }}" alt="Weddings and receptions celebration team" class="maarto-blur-load" loading="lazy">
                    <div class="maarto-ev-overlay">
                        <h3>Weddings &amp; Receptions</h3>
                        <p>Coordinated event teams, lighting, floral styling, and guest hospitality.</p>
                    </div>
                </a>
                <a href="{{ route('events.landing') }}" class="maarto-ev clip-reveal" style="--mt-i: 2;">
                    <img src="{{ asset('assets/images/events/performers.webp') }}" alt="Live performers, bands, and DJs" class="maarto-blur-load" loading="lazy">
                    <div class="maarto-ev-overlay">
                        <h3>Performers &amp; Live Acts</h3>
                        <p>Acoustic bands, DJs, emcees, and entertainers for house parties and private events.</p>
                    </div>
                </a>
            </div>
        </div>
    </section>

    {{-- 6. Products (Hidden until at least 4 active products exist) --}}
    @if($featuredProducts->count() >= 4)
        <section class="maarto-section maarto-section--pale" id="products">
            <div class="container maarto-container">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4 section-reveal">
                    <div>
                        <h2 class="maarto-section-title">Home Care Products</h2>
                        <p class="maarto-section-subtitle mb-0">Quality essentials curated for your home.</p>
                    </div>
                    <a href="{{ route('browse', ['type' => 'products']) }}" class="btn btn-outline-secondary btn-pill-sm">View all products</a>
                </div>

                <div class="row g-4 stagger-children">
                    @foreach($featuredProducts as $product)
                        <div class="col-12 col-sm-6 col-lg-3">
                            <div class="maarto-card d-flex flex-column justify-content-between">
                                <div>
                                    @if($product->image_url)
                                        <div class="maarto-card-media-wrap">
                                            <img src="{{ $product->image_url }}" alt="{{ $product->title }}" class="maarto-card-media" loading="lazy">
                                        </div>
                                    @endif
                                    <h3 class="h6 fw-bold mb-2">{{ $product->title }}</h3>
                                    <p class="small text-muted mb-3">{{ \Illuminate\Support\Str::limit($product->short_description, 75) }}</p>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                    <div class="fw-bold">₹{{ number_format((float) $product->price, 0) }}</div>
                                    <a href="{{ route('products.show', $product->slug) }}" class="btn btn-brand-teal btn-pill-sm">View</a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- 7. How Booking Works --}}
    <section class="maarto-section maarto-section--pale" id="how-it-works">
        <div class="container maarto-container">
            <div class="mb-4 section-reveal">
                <h2 class="maarto-section-title">How booking works</h2>
                <p class="maarto-section-subtitle mb-0">Three simple steps from discovery to doorstep service.</p>
            </div>
            <div class="row g-4 maarto-steps stagger-children">
                <div class="col-12 col-md-4 text-center px-md-3 maarto-step-item">
                    <span class="maarto-step-badge">1</span>
                    <h3 class="h5 fw-bold mb-2">Choose a service</h3>
                    <p class="small text-muted mb-0">Browse categories with clear scope, duration, and upfront pricing.</p>
                </div>
                <div class="col-12 col-md-4 text-center px-md-3 maarto-step-item">
                    <span class="maarto-step-badge">2</span>
                    <h3 class="h5 fw-bold mb-2">Pick date &amp; address</h3>
                    <p class="small text-muted mb-0">Select your preferred time slot and saved home or office address.</p>
                </div>
                <div class="col-12 col-md-4 text-center px-md-3 maarto-step-item">
                    <span class="maarto-step-badge">3</span>
                    <h3 class="h5 fw-bold mb-2">Track your booking</h3>
                    <p class="small text-muted mb-0">Confirm your request and manage upcoming visits from your dashboard.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- 8. Reviews (Only when real approved reviews exist) --}}
    @if($approvedReviews->isNotEmpty())
        <section class="maarto-section" id="reviews">
            <div class="container maarto-container">
                <div class="mb-4 section-reveal">
                    <h2 class="maarto-section-title">Customer reviews</h2>
                    <p class="maarto-section-subtitle mb-0">Verified feedback from Maarto bookings.</p>
                </div>
                <div class="maarto-marq">
                    <div class="maarto-marq-track">
                        @foreach($approvedReviews as $review)
                            <div class="maarto-marq-item">
                                <div class="maarto-card">
                                    <div class="text-warning small mb-2">
                                        @for($i = 1; $i <= 5; $i++)
                                            <i class="fa-{{ $i <= $review->rating ? 'solid' : 'regular' }} fa-star"></i>
                                        @endfor
                                    </div>
                                    @if($review->title)
                                        <div class="fw-bold small mb-1">{{ $review->title }}</div>
                                    @endif
                                    <p class="small mb-3">"{{ $review->comment }}"</p>
                                    <div class="fw-bold small">{{ $review->user?->name ?? 'Customer' }}</div>
                                    <div class="text-meta">{{ $review->reviewable?->title }}</div>
                                </div>
                            </div>
                        @endforeach
                        @foreach($approvedReviews as $review)
                            <div class="maarto-marq-item" aria-hidden="true">
                                <div class="maarto-card">
                                    <div class="text-warning small mb-2">
                                        @for($i = 1; $i <= 5; $i++)
                                            <i class="fa-{{ $i <= $review->rating ? 'solid' : 'regular' }} fa-star"></i>
                                        @endfor
                                    </div>
                                    @if($review->title)
                                        <div class="fw-bold small mb-1">{{ $review->title }}</div>
                                    @endif
                                    <p class="small mb-3">"{{ $review->comment }}"</p>
                                    <div class="fw-bold small">{{ $review->user?->name ?? 'Customer' }}</div>
                                    <div class="text-meta">{{ $review->reviewable?->title }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- 9. Final CTA (Mobile OTP Sign-up) --}}
    <section class="maarto-section">
        <div class="container maarto-container text-center scale-reveal">
            <h2 class="maarto-section-title">Ready to book your next home service?</h2>
            <p class="maarto-section-subtitle mx-auto mb-4">
                Sign up quickly with your mobile number and OTP to save addresses and track bookings.
            </p>
            <a href="{{ route('login.otp') }}" class="btn btn-main-yellow btn-pill">
                Continue with Mobile OTP
            </a>
        </div>
    </section>

@endsection
