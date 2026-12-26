@extends('layouts.public')

@section('title', config('app.name', 'Maarto') . ' — Book Home Services & Events')

@section('hero_header')
    @php
        $hmSettings = $heroMediaSettings ?? \App\Services\HeroMediaSettings::DEFAULTS;
        $activeVideoUrl = ($heroVideo ?? null)?->media_url;
        $activePosterUrl = ($heroVideo ?? null)?->poster_url ?? ($heroBanner?->image_url ?? null);
        $videoAutoplay = (bool) ($hmSettings['hero_video_autoplay'] ?? true);
        $videoMuted = (bool) ($hmSettings['hero_video_muted'] ?? true);
        $videoLoop = (bool) ($hmSettings['hero_video_loop'] ?? true);

        $galleryItems = ($heroGalleryImages ?? collect())->filter(fn ($i) => ! empty($i->media_url))->values();
        $showVideo = (bool) ($hmSettings['hero_video_enabled'] ?? true) && ! empty($activeVideoUrl);
        $showGallery = (bool) ($hmSettings['hero_gallery_enabled'] ?? true) && $galleryItems->isNotEmpty();

        $gridModifier = match (true) {
            $showVideo && $showGallery => '',
            $showVideo && ! $showGallery => 'mhv-grid--single',
            ! $showVideo && $showGallery => 'mhv-grid--single',
            default => 'mhv-grid--single',
        };
    @endphp
    <div class="maarto-scroll-progress" aria-hidden="true">
        <span class="maarto-scroll-progress-bar gsap-scroll-progress"></span>
    </div>
    <div class="maarto-hero-wrap maarto-hero-wrap--green maarto-hero-wrap--rich">
        @include('public.partials.header')

        {{-- 1. Database-Driven 70/30 Video + Animated Image Gallery Hero --}}
        <section class="mhv-hero-section gsap-hero" aria-label="Maarto Featured Showcase">
            <div class="maarto-hero-bg-layer" aria-hidden="true">
                <span class="maarto-hero-grid-dots"></span>
                <span class="maarto-hero-blob maarto-hero-blob--a gsap-hero-blob"></span>
                <span class="maarto-hero-blob maarto-hero-blob--b gsap-hero-blob"></span>

                <div class="maarto-hero-wave">
                    <svg viewBox="0 0 1440 84" fill="none" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M0 36C240 88 490 86 760 44C1030 2 1260 10 1440 42V84H0V36Z" fill="#FFFFFF"/>
                    </svg>
                </div>
            </div>

            <div class="container maarto-container position-relative" style="z-index: 4;">
                <div class="mhv-stage-aura">
                    <div class="mhv-shell" id="mhvShell">
                        <div class="mhv-grid {{ $gridModifier }}">
                            @if($showVideo)
                                {{-- LEFT (70%): Database-Driven Hero Video --}}
                                <div class="mhv-video-card">
                                    <video id="mhvHeroVideo"
                                           class="mhv-video-el"
                                           data-autoplay="{{ $videoAutoplay ? '1' : '0' }}"
                                           data-muted="{{ $videoMuted ? '1' : '0' }}"
                                           @if($videoAutoplay) autoplay @endif
                                           @if($videoLoop) loop @endif
                                           @if($videoMuted) muted @endif
                                           playsinline
                                           preload="metadata"
                                           @if($activePosterUrl) poster="{{ $activePosterUrl }}" @endif
                                           aria-label="{{ $heroVideo->title ?? 'Maarto hero video' }}">
                                        <source src="{{ $activeVideoUrl }}" type="{{ $heroVideo->mime_type ?: 'video/mp4' }}">
                                        @if($activePosterUrl)
                                            <img src="{{ $activePosterUrl }}" alt="{{ $heroVideo->title ?? 'Maarto showcase' }}" class="mhv-video-el">
                                        @endif
                                    </video>

                                    <span class="mhv-live-dot-pill" aria-hidden="true">
                                        <span class="mhv-live-pulse"></span>
                                        <span>Maarto Showcase</span>
                                    </span>

                                    <div class="mhv-video-controls">
                                        <button type="button"
                                                class="mhv-video-ctrl-btn"
                                                id="mhvPlayToggle"
                                                aria-label="Pause video"
                                                title="Pause">
                                            <i class="fa-solid fa-pause" aria-hidden="true"></i>
                                        </button>
                                        <button type="button"
                                                class="mhv-video-ctrl-btn"
                                                id="mhvMuteToggle"
                                                aria-label="{{ $videoMuted ? 'Unmute video' : 'Mute video' }}"
                                                title="{{ $videoMuted ? 'Unmute' : 'Mute' }}">
                                            <i class="fa-solid {{ $videoMuted ? 'fa-volume-xmark' : 'fa-volume-high' }}" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            @elseif(! $showGallery)
                                {{-- Graceful Fallback when both video & gallery are disabled or empty --}}
                                <div class="mhv-video-card d-flex align-items-center justify-content-center" style="background: linear-gradient(135deg, #109E1C 0%, #0C7F16 100%);">
                                    @if($heroBanner?->image_url)
                                        <img src="{{ $heroBanner->image_url }}" alt="{{ $heroBanner->title ?? 'Maarto Home Services' }}" class="mhv-video-el">
                                    @else
                                        <div class="text-center text-white p-4">
                                            <i class="fa-solid fa-house-circle-check fs-1 mb-2 opacity-75"></i>
                                            <div class="h4 fw-bold mb-1">Welcome to Maarto</div>
                                            <div class="small opacity-90">Trusted home services, genuine products, and live events.</div>
                                        </div>
                                    @endif
                                </div>
                            @endif

                            @if($showGallery)
                                {{-- RIGHT (30%): Database-Driven Rotating Gallery --}}
                                <div class="mhv-gallery-card"
                                     id="mhvGallery"
                                     data-interval-ms="{{ (int) ($hmSettings['hero_gallery_interval_ms'] ?? 4600) }}"
                                     data-transition-ms="{{ (int) ($hmSettings['hero_gallery_transition_ms'] ?? 1050) }}"
                                     data-style="{{ $hmSettings['hero_gallery_transition_style'] ?? 'focus_blur' }}"
                                     aria-label="Featured Maarto solutions">
                                    <div class="mhv-gallery-stage">
                                        @foreach($galleryItems as $idx => $slide)
                                            <a href="{{ $slide->link_url ?: route('browse') }}"
                                               class="mhv-slide {{ $idx === 0 ? 'is-active' : '' }}"
                                               data-slide-index="{{ $idx }}">
                                                <img src="{{ $slide->media_url }}"
                                                     alt="{{ $slide->title }}"
                                                     class="mhv-slide-img"
                                                     loading="{{ $idx === 0 ? 'eager' : 'lazy' }}"
                                                     decoding="async">
                                                <span class="mhv-slide-scrim" aria-hidden="true"></span>
                                                <span class="mhv-slide-caption">
                                                    @if($slide->tag)
                                                        <span class="mhv-slide-tag {{ $slide->tag_color === 'green' ? 'mhv-slide-tag--green' : '' }}">{{ $slide->tag }}</span>
                                                    @endif
                                                    <span class="mhv-slide-title">{{ $slide->title }}</span>
                                                    @if($slide->subtitle)
                                                        <span class="mhv-slide-meta">{{ $slide->subtitle }}</span>
                                                    @endif
                                                </span>
                                            </a>
                                        @endforeach
                                    </div>

                                    @if($galleryItems->count() > 1)
                                        <button type="button" class="mhv-gallery-nav mhv-gallery-nav--prev" data-mhv-prev aria-label="Previous slide">
                                            <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="mhv-gallery-nav mhv-gallery-nav--next" data-mhv-next aria-label="Next slide">
                                            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                        </button>
                                        <div class="mhv-gallery-dots" role="tablist" aria-label="Gallery slides">
                                            @foreach($galleryItems as $idx => $slide)
                                                <button type="button"
                                                        class="mhv-gallery-dot {{ $idx === 0 ? 'is-active' : '' }}"
                                                        aria-label="Show slide {{ $idx + 1 }}: {{ $slide->title }}"
                                                        aria-current="{{ $idx === 0 ? 'true' : 'false' }}">
                                                    <span class="mhv-gallery-dot-fill"></span>
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <h1 class="visually-hidden">{{ $heroBanner?->title ?? config('app.name', 'Maarto') . ' — Home Services, Products & Events' }}</h1>
            </div>
        </section>
    </div>
@endsection

@section('content')

    {{-- 2. Categories (Pop-Out Cut-Out Images 720x800 WebP on pale teal/yellow/cream) --}}
    @if($categories->isNotEmpty())
        <section class="maarto-section maarto-section--categories" id="services">
            <div class="container maarto-container">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4 gsap-section-head">
                    <div>
                        <span class="maarto-section-eyebrow">Service Categories</span>
                        <h2 class="maarto-section-title">Browse by category</h2>
                        <p class="maarto-section-subtitle mb-0">Pick a category to view available services.</p>
                    </div>
                    <a href="{{ route('browse') }}" class="btn btn-maarto-primary btn-pill-sm">View all <i class="fa-solid fa-arrow-right ms-1"></i></a>
                </div>

                <div class="row g-3 g-md-4 justify-content-center maarto-cat-grid">
                    @foreach($categories as $cat)
                        @php
                            $pastelIndex = ($loop->index % 8) + 1;
                            $rawCatImage = $cat->image ?: null;
                            $catRelPath = $rawCatImage && !str_starts_with($rawCatImage, 'http')
                                ? ltrim($rawCatImage, '/')
                                : (file_exists(public_path('assets/images/categories/' . $cat->slug . '.webp'))
                                    ? 'assets/images/categories/' . $cat->slug . '.webp'
                                    : 'assets/images/categories/' . $cat->slug . '.png');
                            if ($rawCatImage && str_starts_with($rawCatImage, 'http')) {
                                $catPhoto = $rawCatImage;
                            } else {
                                $catAbsPath = public_path($catRelPath);
                                $catVer = file_exists($catAbsPath) ? filemtime($catAbsPath) : null;
                                $catPhoto = asset($catRelPath) . ($catVer ? '?v=' . $catVer : '');
                            }
                            $catAlt = $cat->image_alt ?: ($cat->name . ' professional');
                            $photoCategorySlugs = ['home-cleaning', 'plumbing', 'electrical-work', 'ac-repair', 'painting', 'appliance-repair', 'beauty-services', 'salon-at-home'];
                            $isPhotoCat = in_array($cat->slug, $photoCategorySlugs, true);
                        @endphp
                        <div class="col-6 col-sm-6 col-md-4 col-lg-3 gsap-cat-item">
                            <a href="{{ route('categories.show', $cat->slug) }}" class="text-decoration-none d-block h-100">
                                <div class="maarto-cat-card maarto-cat-pastel-{{ $pastelIndex }}">
                                    <div class="maarto-cat-stage {{ $isPhotoCat ? 'maarto-cat-stage--photo' : '' }}">
                                        @unless($isPhotoCat)
                                            <span class="maarto-cat-circle"></span>
                                        @endunless
                                        <img src="{{ $catPhoto }}" alt="{{ $catAlt }}" class="maarto-cat-cutout {{ $isPhotoCat ? 'maarto-cat-cutout--photo' : '' }}" loading="lazy">
                                    </div>
                                    <div class="maarto-cat-label">
                                        <h3 class="h6 fw-bold mb-0">{{ $cat->name }}</h3>
                                        <span class="maarto-cat-arrow"><i class="fa-solid fa-arrow-right"></i></span>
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
        <section class="maarto-section maarto-section--offers py-4" id="offers">
            <div class="container maarto-container">
                <div class="row g-3">
                    @foreach($promoBanners as $promo)
                        <div class="col-12 col-md-4 gsap-offer-item">
                            <div class="maarto-card maarto-offer-card d-flex flex-column justify-content-between">
                                <div>
                                    <h3 class="h6 fw-bold mb-1">{{ $promo->title }}</h3>
                                    <p class="small text-muted mb-3">{{ $promo->subtitle }}</p>
                                </div>
                                @if($promo->cta_url)
                                    <a href="{{ $promo->cta_url }}" class="btn btn-brand-teal btn-pill-sm align-self-start">
                                        {{ $promo->cta_text ?: 'View Offer' }} <i class="fa-solid fa-arrow-right ms-1"></i>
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
        <section class="maarto-section maarto-section--mint-pattern" id="popular-services">
            <span class="maarto-section-bg-wash maarto-section-bg-wash--mint gsap-bg-wash" aria-hidden="true"></span>
            <div class="container maarto-container position-relative" style="z-index: 2;">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4 gsap-section-head">
                    <div>
                        <span class="maarto-section-eyebrow">Most Booked</span>
                        <h2 class="maarto-section-title">Popular services</h2>
                        <p class="maarto-section-subtitle mb-0">Clear upfront pricing and estimated service duration.</p>
                    </div>
                    <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-maarto-primary btn-pill-sm">All services <i class="fa-solid fa-arrow-right ms-1"></i></a>
                </div>

                <div class="row g-4">
                    @foreach($featuredServices as $service)
                        @php
                            $svcSlug = $service->category?->slug;
                            $rawSvcImg = $service->image ? ltrim($service->image, '/') : null;
                            if ($rawSvcImg && str_starts_with($rawSvcImg, 'http')) {
                                $svcPhoto = $rawSvcImg;
                            } else {
                                $svcRelPath = $rawSvcImg ?: ($svcSlug && file_exists(public_path('assets/images/services/' . $svcSlug . '.webp'))
                                    ? 'assets/images/services/' . $svcSlug . '.webp'
                                    : 'assets/images/services/home-cleaning.webp');
                                $svcAbsPath = public_path($svcRelPath);
                                $svcVer = file_exists($svcAbsPath) ? filemtime($svcAbsPath) : null;
                                $svcPhoto = file_exists($svcAbsPath)
                                    ? asset($svcRelPath) . ($svcVer ? '?v=' . $svcVer : '')
                                    : $service->image_url;
                            }
                            $svcAlt = $service->image_alt ?: $service->title;
                        @endphp
                        <div class="col-12 col-md-6 col-lg-4 gsap-svc-item">
                            <article class="maarto-svc-card d-flex flex-column justify-content-between">
                                <div>
                                    <div class="maarto-svc-media-wrap">
                                        <img src="{{ $svcPhoto }}" alt="{{ $svcAlt }}" width="800" height="560" class="maarto-svc-media gsap-img-parallax maarto-blur-load" loading="lazy">
                                        <span class="maarto-svc-img-scrim" aria-hidden="true"></span>
                                        @if($service->duration_minutes)
                                            <span class="maarto-duration-pill"><i class="fa-regular fa-clock me-1"></i>{{ $service->duration_minutes }} mins</span>
                                        @endif
                                    </div>
                                    <div class="p-3 pb-2">
                                        <h3 class="h5 fw-bold mb-2">{{ $service->title }}</h3>
                                        @if($service->short_description)
                                            <p class="small text-muted maarto-svc-copy mb-0">{{ \Illuminate\Support\Str::limit($service->short_description, 95) }}</p>
                                        @endif
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center px-3 pt-2 pb-2 border-top border-light-subtle">
                                    <div>
                                        <span class="maarto-price-label d-block">Starts at</span>
                                        <span class="fw-bold fs-5 maarto-price-value">₹{{ number_format((float) $service->starting_price, 0) }}</span>
                                    </div>
                                    <a href="{{ route('services.show', $service->slug) }}" class="btn btn-brand-teal btn-pill-sm">
                                        Book now <i class="fa-solid fa-arrow-right ms-1"></i>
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
    <section class="maarto-section maarto-section--events" id="events">
        <span class="maarto-section-bg-wash maarto-section-bg-wash--warm gsap-bg-wash" aria-hidden="true"></span>
        <div class="container maarto-container position-relative" style="z-index: 2;">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4 gsap-section-head">
                <div>
                    <span class="maarto-section-eyebrow maarto-section-eyebrow--orange">Celebrations</span>
                    <h2 class="maarto-section-title">Events &amp; celebrations</h2>
                    <p class="maarto-section-subtitle mb-0">Plan birthdays, weddings, and private gatherings with live performers.</p>
                </div>
                <a href="{{ route('events.landing') }}" class="btn btn-maarto-primary btn-pill-sm">Explore events <i class="fa-solid fa-arrow-right ms-1"></i></a>
            </div>

            <div class="maarto-evs">
                <a href="{{ route('events.category', 'birthday-party') }}" class="maarto-ev gsap-ev-item">
                    <img src="{{ asset('assets/images/events/birthdays.webp') }}" alt="Birthday parties decor and photography" width="1000" height="900" class="maarto-blur-load" loading="lazy">
                    <div class="maarto-ev-overlay">
                        <span class="maarto-ev-tag">Parties</span>
                        <h3>Birthday Parties</h3>
                        <p>Decor, hosts, photography, and home celebration setups tailored to your budget.</p>
                        <span class="maarto-ev-cta">Plan a birthday <i class="fa-solid fa-arrow-right ms-1"></i></span>
                    </div>
                </a>
                <a href="{{ route('events.category', 'wedding-engagement') }}" class="maarto-ev gsap-ev-item">
                    <img src="{{ asset('assets/images/events/weddings.webp') }}" alt="Weddings and receptions celebration team" width="1000" height="900" class="maarto-blur-load" loading="lazy">
                    <div class="maarto-ev-overlay">
                        <span class="maarto-ev-tag">Weddings</span>
                        <h3>Weddings &amp; Receptions</h3>
                        <p>Coordinated event teams, lighting, floral styling, and guest hospitality.</p>
                        <span class="maarto-ev-cta">Explore wedding teams <i class="fa-solid fa-arrow-right ms-1"></i></span>
                    </div>
                </a>
                <a href="{{ route('events.landing') }}" class="maarto-ev gsap-ev-item">
                    <img src="{{ asset('assets/images/events/performers.webp') }}" alt="Live performers, bands, and DJs" width="1000" height="900" class="maarto-blur-load" loading="lazy">
                    <div class="maarto-ev-overlay">
                        <span class="maarto-ev-tag">Live Acts</span>
                        <h3>Performers &amp; Live Acts</h3>
                        <p>Acoustic bands, DJs, emcees, and entertainers for house parties and private events.</p>
                        <span class="maarto-ev-cta">Browse performers <i class="fa-solid fa-arrow-right ms-1"></i></span>
                    </div>
                </a>
            </div>
        </div>
    </section>

    {{-- 6. Products (Hidden until at least 4 active products exist) --}}
    @if($featuredProducts->count() >= 4)
        <section class="maarto-section maarto-section--products" id="products">
            <div class="container maarto-container">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4 gsap-section-head">
                    <div>
                        <span class="maarto-section-eyebrow">Shop Essentials</span>
                        <h2 class="maarto-section-title">Home Care Products</h2>
                        <p class="maarto-section-subtitle mb-0">Quality essentials curated for your home.</p>
                    </div>
                    <a href="{{ route('browse', ['type' => 'products']) }}" class="btn btn-maarto-primary btn-pill-sm">View all products <i class="fa-solid fa-arrow-right ms-1"></i></a>
                </div>

                <div class="row g-4">
                    @foreach($featuredProducts as $product)
                        <div class="col-12 col-sm-6 col-lg-3 gsap-prod-item">
                            <div class="maarto-card maarto-prod-card d-flex flex-column justify-content-between">
                                <div>
                                    @if($product->image_url)
                                        <div class="maarto-card-media-wrap">
                                            <img src="{{ $product->image_url }}"
                                                 alt="{{ $product->title }}"
                                                 width="700"
                                                 height="438"
                                                 class="maarto-card-media maarto-prod-media"
                                                 loading="lazy"
                                                 onerror="this.onerror=null;this.src='{{ asset('assets/images/placeholder-product.svg') }}';">
                                        </div>
                                    @endif
                                    <h3 class="h6 fw-bold mb-2">{{ $product->title }}</h3>
                                    <p class="small text-muted mb-3">{{ \Illuminate\Support\Str::limit($product->short_description, 75) }}</p>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                    <div class="fw-bold maarto-price-value">₹{{ number_format((float) $product->price, 0) }}</div>
                                    <a href="{{ route('products.show', $product->slug) }}" class="btn btn-maarto-primary btn-pill-sm">View <i class="fa-solid fa-arrow-right ms-1"></i></a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- 7. How Booking Works --}}
    <section class="maarto-section maarto-section--steps" id="how-it-works">
        <svg class="maarto-journey-arc gsap-journey-arc" viewBox="0 0 1440 240" fill="none" preserveAspectRatio="none" aria-hidden="true">
            <path class="gsap-journey-arc-path" d="M-40 190 C 320 20, 680 230, 1080 70 S 1380 120, 1480 40" stroke="rgba(16,158,28,0.14)" stroke-width="2" stroke-dasharray="6 8" stroke-linecap="round"/>
        </svg>
        <div class="container maarto-container position-relative" style="z-index: 2;">
            <div class="text-center mb-5 gsap-section-head">
                <span class="maarto-section-eyebrow">Simple Process</span>
                <h2 class="maarto-section-title">How booking works</h2>
                <p class="maarto-section-subtitle mx-auto mb-0">Three simple steps from discovery to doorstep service.</p>
            </div>
            <div class="row g-4 maarto-steps-gsap position-relative">
                <span class="maarto-steps-line-track" aria-hidden="true">
                    <span class="maarto-steps-line-fill gsap-steps-line"></span>
                </span>
                <div class="col-12 col-md-4 text-center px-md-3 maarto-step-item gsap-step-card">
                    <div class="maarto-step-badge-wrap">
                        <span class="maarto-step-badge gsap-step-badge"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <span class="maarto-step-num">01</span>
                    </div>
                    <h3 class="h5 fw-bold mb-2">Choose a service</h3>
                    <p class="small text-muted mb-0">Browse categories with clear scope, duration, and upfront pricing.</p>
                </div>
                <div class="col-12 col-md-4 text-center px-md-3 maarto-step-item gsap-step-card">
                    <div class="maarto-step-badge-wrap">
                        <span class="maarto-step-badge gsap-step-badge"><i class="fa-regular fa-calendar-check"></i></span>
                        <span class="maarto-step-num">02</span>
                    </div>
                    <h3 class="h5 fw-bold mb-2">Pick date &amp; address</h3>
                    <p class="small text-muted mb-0">Select your preferred time slot and saved home or office address.</p>
                </div>
                <div class="col-12 col-md-4 text-center px-md-3 maarto-step-item gsap-step-card">
                    <div class="maarto-step-badge-wrap">
                        <span class="maarto-step-badge gsap-step-badge"><i class="fa-solid fa-house-circle-check"></i></span>
                        <span class="maarto-step-num">03</span>
                    </div>
                    <h3 class="h5 fw-bold mb-2">Track your booking</h3>
                    <p class="small text-muted mb-0">Confirm your request and manage upcoming visits from your dashboard.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- 8. Reviews (Only when real approved reviews exist) --}}
    @if($approvedReviews->isNotEmpty())
        <section class="maarto-section maarto-section--reviews" id="reviews">
            <div class="container maarto-container">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 gsap-section-head">
                    <div>
                        <span class="maarto-section-eyebrow maarto-section-eyebrow--orange">Verified Feedback</span>
                        <h2 class="maarto-section-title">Customer reviews</h2>
                        <p class="maarto-section-subtitle mb-0">Real feedback from Maarto bookings and orders.</p>
                    </div>
                    <div class="maarto-carousel-controls d-flex align-items-center gap-2" aria-label="Reviews carousel controls">
                        <button type="button" class="maarto-carousel-btn" data-rev-dir="-1" aria-label="Previous review">
                            <i class="fa-solid fa-chevron-left"></i>
                        </button>
                        <button type="button" class="maarto-carousel-btn maarto-carousel-btn--toggle" data-rev-toggle aria-label="Pause auto-scroll" aria-pressed="false">
                            <i class="fa-solid fa-pause"></i>
                        </button>
                        <button type="button" class="maarto-carousel-btn" data-rev-dir="1" aria-label="Next review">
                            <i class="fa-solid fa-chevron-right"></i>
                        </button>
                    </div>
                </div>
                <div class="maarto-rev-viewport" data-rev-viewport>
                    <div class="maarto-rev-track" data-rev-track>
                        @foreach($approvedReviews as $review)
                            <div class="maarto-rev-slide">
                                <div class="maarto-card maarto-rev-card">
                                    <div class="text-warning small mb-2 maarto-rev-stars gsap-stars" aria-label="{{ $review->rating }} out of 5 stars">
                                        @for($i = 1; $i <= 5; $i++)
                                            <i class="fa-{{ $i <= $review->rating ? 'solid' : 'regular' }} fa-star"></i>
                                        @endfor
                                    </div>
                                    @if($review->title)
                                        <div class="fw-bold small mb-1">{{ $review->title }}</div>
                                    @endif
                                    <p class="small mb-3">"{{ $review->comment }}"</p>
                                    <div class="mt-auto pt-2 border-top border-light-subtle">
                                        <div class="fw-bold small">{{ $review->user?->name ?? 'Customer' }}</div>
                                        <div class="text-meta">{{ $review->reviewable?->title }}</div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- 9. Final CTA (Elevated Brand Conversion Card into Footer) --}}
    <section class="maarto-section maarto-section--final-cta">
        <div class="container maarto-container">
            <div class="maarto-cta-band gsap-cta-band">
                <span class="maarto-cta-orb maarto-cta-orb--one" aria-hidden="true"></span>
                <span class="maarto-cta-orb maarto-cta-orb--two" aria-hidden="true"></span>
                <div class="position-relative text-center" style="z-index: 2;">
                    <span class="maarto-cta-eyebrow">Get Started in Seconds</span>
                    <h2 class="maarto-cta-title">Ready to book your next home service?</h2>
                    <p class="maarto-cta-subtitle mx-auto mb-4">
                        Sign up quickly with your mobile number and OTP to save addresses and track bookings.
                    </p>
                    <div class="d-flex flex-wrap justify-content-center align-items-center gap-3">
                        <a href="{{ route('login.otp') }}" class="btn btn-maarto-primary btn-pill px-4">
                            Continue with Mobile OTP <i class="fa-solid fa-arrow-right ms-1"></i>
                        </a>
                        <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-hero-outline btn-pill px-4">
                            Browse Services
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

@endsection
