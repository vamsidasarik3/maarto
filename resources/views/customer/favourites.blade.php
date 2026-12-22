@extends('layouts.customer')

@section('title', 'My Favourites')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1 class="h4 fw-bold mb-1">My Favourites</h1>
                <p class="small text-muted mb-0">Quickly revisit saved home services and home care products.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-brand-teal btn-pill-sm">Browse Services</a>
                <a href="{{ route('browse', ['type' => 'products']) }}" class="btn btn-light border btn-pill-sm">Browse Products</a>
            </div>
        </div>
    </div>

    <div class="maarto-portal-card fade-up mb-4">
        <h2 class="h6 fw-bold mb-3">Favourite Services ({{ $favouriteServices->count() }})</h2>
        <div class="row g-3 stagger-children">
            @forelse($favouriteServices as $fav)
                @php $svc = $fav->favourable; @endphp
                <div class="col-12 col-md-6">
                    <div class="border rounded-4 p-3 h-100 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <img src="{{ $svc?->image_url ?? asset('assets/images/placeholder-product.svg') }}" alt="{{ $svc?->title ?? 'Service' }}" class="rounded-3 border object-fit-cover flex-shrink-0" style="width: 64px; height: 64px;">
                            <div class="min-w-0">
                                <a href="{{ route('services.show', $svc->slug) }}" class="fw-bold small text-dark text-decoration-none d-block text-truncate">{{ $svc->title }}</a>
                                <div class="small fw-semibold mt-1" style="color: var(--maarto-brand);">From &#8377;{{ number_format((float) $svc->starting_price, 0) }}</div>
                            </div>
                        </div>
                        <div class="d-flex gap-1 flex-shrink-0">
                            <a href="{{ route('services.show', $svc->slug) }}" class="btn btn-main-yellow btn-sm rounded-pill px-3">View</a>
                            <form action="{{ route('favourites.destroy', $fav) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill" title="Remove from favourites">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12"><p class="small text-muted mb-0">No favourite services saved yet.</p></div>
            @endforelse
        </div>
    </div>

    <div class="maarto-portal-card fade-up">
        <h2 class="h6 fw-bold mb-3">Favourite Products ({{ $favouriteProducts->count() }})</h2>
        <div class="row g-3 stagger-children">
            @forelse($favouriteProducts as $fav)
                @php $prod = $fav->favourable; @endphp
                <div class="col-12 col-md-6">
                    <div class="border rounded-4 p-3 h-100 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <img src="{{ $prod?->image_url ?? asset('assets/images/placeholder-product.svg') }}" alt="{{ $prod?->title ?? 'Product' }}" class="rounded-3 border object-fit-cover flex-shrink-0" style="width: 64px; height: 64px;">
                            <div class="min-w-0">
                                <a href="{{ route('products.show', $prod->slug) }}" class="fw-bold small text-dark text-decoration-none d-block text-truncate">{{ $prod->title }}</a>
                                <div class="small fw-semibold mt-1" style="color: var(--maarto-brand);">&#8377;{{ number_format((float) $prod->price, 2) }}</div>
                            </div>
                        </div>
                        <div class="d-flex gap-1 flex-shrink-0">
                            <a href="{{ route('products.show', $prod->slug) }}" class="btn btn-brand-teal btn-sm rounded-pill px-3">View</a>
                            <form action="{{ route('favourites.destroy', $fav) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill" title="Remove from favourites">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12"><p class="small text-muted mb-0">No favourite products saved yet.</p></div>
            @endforelse
        </div>
    </div>
@endsection
