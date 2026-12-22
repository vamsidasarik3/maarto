@extends('layouts.public')

@section('title', 'Events & Entertainment — ' . config('app.name', 'Maarto'))

@section('content')
    @php $heroBanner = $banners->first(); @endphp

    {{-- 1. Hero Banner --}}
    <section class="py-5 text-white" style="background: linear-gradient(125deg, #0F5F57 0%, #10272E 100%);">
        <div class="container maarto-container py-lg-3">
            <div class="row align-items-center g-4">
                <div class="col-12 col-lg-7">
                    <span class="badge rounded-pill px-3 py-2 mb-3" style="background-color: rgba(248, 207, 69, 0.2); color: var(--maarto-action);">
                        <i class="fa-solid fa-champagne-glasses me-1"></i>Maarto Events &amp; Performers
                    </span>
                    <h1 class="display-5 fw-bold text-white mb-3">
                        {{ $heroBanner?->title ?? 'Curated Live Performers for Every Celebration' }}
                    </h1>
                    <p class="lead opacity-75 mb-4" style="font-size: 1.05rem;">
                        {{ $heroBanner?->subtitle ?? 'Select multiple entertainers, share your event date and venue, and our team will call you to confirm availability and pricing.' }}
                    </p>
                    <a href="#event-categories" class="btn btn-main-yellow btn-pill">
                        {{ $heroBanner?->button_text ?? 'Explore Event Categories' }} <i class="fa-solid fa-arrow-down ms-2"></i>
                    </a>
                </div>
                <div class="col-12 col-lg-5">
                    <img src="{{ $heroBanner?->image_url ?? asset('assets/images/events/weddings.webp') }}"
                         alt="Maarto Events" class="img-fluid rounded-4 shadow-lg w-100 object-fit-cover" style="max-height: 320px;">
                </div>
            </div>
        </div>
    </section>

    {{-- 2. Promotional Banners --}}
    @if($banners->count() > 1)
        <section class="maarto-section py-4 maarto-section--pale">
            <div class="container maarto-container">
                <div class="row g-3">
                    @foreach($banners->skip(1) as $banner)
                        <div class="col-12 col-md-6">
                            <div class="maarto-portal-card d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 h-100">
                                <div>
                                    <h2 class="h6 fw-bold mb-1">{{ $banner->title }}</h2>
                                    <p class="small text-muted mb-2">{{ $banner->subtitle }}</p>
                                    @if($banner->button_link)
                                        <a href="{{ $banner->button_link }}" class="btn btn-brand-teal btn-pill-sm">{{ $banner->button_text ?: 'Explore' }}</a>
                                    @endif
                                </div>
                                <img src="{{ $banner->image_url }}" alt="{{ $banner->title }}" class="rounded-3 object-fit-cover flex-shrink-0" style="width: 110px; height: 84px;">
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- 3. Event Category Cards --}}
    <section class="maarto-section" id="event-categories">
        <div class="container maarto-container">
            <div class="mb-4 section-reveal">
                <h2 class="maarto-section-title">Choose Your Occasion</h2>
                <p class="maarto-section-subtitle mb-0">Explore curated event categories and shortlist performers for your celebration.</p>
            </div>

            <div class="row g-4 stagger-children">
                @forelse($categories as $category)
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="maarto-portal-card maarto-portal-card--hover h-100 d-flex flex-column justify-content-between p-0 overflow-hidden">
                            <div>
                                <img src="{{ $category->image_url }}" alt="{{ $category->name }}" class="w-100 object-fit-cover" style="height: 200px;" loading="lazy">
                                <div class="p-4 pb-2">
                                    <h3 class="h5 fw-bold mb-2">{{ $category->name }}</h3>
                                    <p class="small text-muted mb-3">{{ \Illuminate\Support\Str::limit($category->description, 110) }}</p>
                                </div>
                            </div>
                            <div class="px-4 pb-4">
                                <a href="{{ route('events.category', $category->slug) }}" class="btn btn-brand-teal btn-pill-sm w-100">
                                    Explore Events <i class="fa-solid fa-arrow-right ms-1"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12"><p class="text-muted">Event categories will appear here soon.</p></div>
                @endforelse
            </div>
        </div>
    </section>

    {{-- 4. Popular Performers / Acts --}}
    @if($performers->isNotEmpty())
        <section class="maarto-section maarto-section--pale">
            <div class="container maarto-container">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4 section-reveal">
                    <div>
                        <h2 class="maarto-section-title">Popular Performers &amp; Acts</h2>
                        <p class="maarto-section-subtitle mb-0">Combine magicians, singers, dancers, DJs, and live bands in one enquiry.</p>
                    </div>
                </div>
                <div class="row g-4 stagger-children">
                    @foreach($performers as $performer)
                        <div class="col-12 col-sm-6 col-lg-3">
                            <div class="maarto-portal-card maarto-portal-card--hover h-100 d-flex flex-column justify-content-between p-0 overflow-hidden">
                                <div>
                                    <img src="{{ $performer->image_url }}" alt="{{ $performer->name }}" class="w-100 object-fit-cover" style="height: 165px;" loading="lazy">
                                    <div class="p-3">
                                        @if($performer->category_label)
                                            <span class="maarto-status-pill maarto-status-pill--teal mb-2">{{ $performer->category_label }}</span>
                                        @endif
                                        <h3 class="h6 fw-bold mb-1">{{ $performer->name }}</h3>
                                        <p class="small text-muted mb-0">{{ \Illuminate\Support\Str::limit($performer->description, 80) }}</p>
                                    </div>
                                </div>
                                <div class="px-3 pb-3">
                                    @if($performer->category)
                                        <a href="{{ route('events.category', $performer->category->slug) }}" class="btn btn-outline-secondary btn-sm rounded-pill w-100">Select in {{ $performer->category->name }}</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- 5. How Maarto Events Works --}}
    <section class="maarto-section">
        <div class="container maarto-container">
            <div class="mb-4 section-reveal">
                <h2 class="maarto-section-title">How Maarto Events Works</h2>
                <p class="maarto-section-subtitle mb-0">No upfront payment required — enquire first and confirm directly with our coordinator.</p>
            </div>
            <div class="row g-4 maarto-steps stagger-children">
                <div class="col-12 col-md-4 text-center maarto-step-item">
                    <span class="maarto-step-badge">1</span>
                    <h3 class="h5 fw-bold mb-2">Pick Performers</h3>
                    <p class="small text-muted mb-0">Choose one or multiple entertainers matching your event vibe.</p>
                </div>
                <div class="col-12 col-md-4 text-center maarto-step-item">
                    <span class="maarto-step-badge">2</span>
                    <h3 class="h5 fw-bold mb-2">Share Date &amp; Venue</h3>
                    <p class="small text-muted mb-0">Pin your event venue on the map with estimated guests and budget.</p>
                </div>
                <div class="col-12 col-md-4 text-center maarto-step-item">
                    <span class="maarto-step-badge">3</span>
                    <h3 class="h5 fw-bold mb-2">Team Callback &amp; Confirmation</h3>
                    <p class="small text-muted mb-0">Our coordinator verifies performer availability and shares your tailored quote by phone.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- 6. Why Choose Maarto & CTA --}}
    <section class="maarto-section maarto-section--pale">
        <div class="container maarto-container">
            <div class="maarto-hero-banner-mini text-center py-5 px-4">
                <h2 class="h3 fw-bold text-white mb-2">Ready to plan your celebration?</h2>
                <p class="small opacity-75 mb-4">Vetted artists, transparent consultation, and dedicated event coordination across Indian cities.</p>
                @if($categories->isNotEmpty())
                    <a href="{{ route('events.category', $categories->first()->slug) }}" class="btn btn-main-yellow btn-pill">
                        Submit Event Enquiry
                    </a>
                @endif
            </div>
        </div>
    </section>
@endsection
