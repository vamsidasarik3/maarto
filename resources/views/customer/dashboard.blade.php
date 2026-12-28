@extends('layouts.customer')

@section('title', 'My Dashboard')

@section('portal_content')
    {{-- Personalized Welcome Banner --}}
    <div class="maarto-hero-banner-mini fade-up mb-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <div class="small text-uppercase fw-semibold opacity-75 mb-1" style="letter-spacing: 0.08em;">Customer Account</div>
                <h1 class="h3 fw-bold text-white mb-1">Welcome back, {{ $customer->name }}</h1>
                <p class="small mb-0 opacity-75">
                    @if($customer->default_city)
                        <i class="fa-solid fa-location-dot me-1"></i>{{ $customer->default_city }} &middot;
                    @endif
                    Manage orders, bookings, events, wallet credits, and saved addresses from one place.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-main-yellow btn-pill-sm">
                    <i class="fa-solid fa-bolt me-1"></i>Book Service
                </a>
                <a href="{{ route('profile.edit') }}" class="btn btn-hero-outline btn-pill-sm">
                    <i class="fa-regular fa-pen-to-square me-1"></i>Edit Profile
                </a>
            </div>
        </div>
    </div>

    {{-- Key Metrics (Staggered Cards) --}}
    <div class="row g-3 mb-4 stagger-children">
        <div class="col-6 col-md-4 col-xl">
            <a href="{{ route('orders.index') }}" class="maarto-stat-tile">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="maarto-stat-icon"><i class="fa-solid fa-box-open"></i></span>
                    <i class="fa-solid fa-arrow-up-right-from-square small text-muted"></i>
                </div>
                <div class="h4 fw-bold mb-0">{{ $totalOrders }}</div>
                <div class="small text-muted">Product Orders</div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-xl">
            <a href="{{ route('bookings.index') }}" class="maarto-stat-tile">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="maarto-stat-icon"><i class="fa-solid fa-calendar-check"></i></span>
                    <i class="fa-solid fa-arrow-up-right-from-square small text-muted"></i>
                </div>
                <div class="h4 fw-bold mb-0">{{ $activeBookings }}</div>
                <div class="small text-muted">Active Bookings</div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-xl">
            <a href="{{ route('events.index') }}" class="maarto-stat-tile">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="maarto-stat-icon"><i class="fa-solid fa-champagne-glasses"></i></span>
                    <i class="fa-solid fa-arrow-up-right-from-square small text-muted"></i>
                </div>
                <div class="h4 fw-bold mb-0">{{ $pendingEvents }}</div>
                <div class="small text-muted">Pending Events</div>
            </a>
        </div>

        <div class="col-6 col-md-6 col-xl">
            <a href="{{ route('wallet.index') }}" class="maarto-stat-tile">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="maarto-stat-icon"><i class="fa-solid fa-wallet"></i></span>
                    <i class="fa-solid fa-arrow-up-right-from-square small text-muted"></i>
                </div>
                <div class="h4 fw-bold mb-0">&#8377;{{ number_format($walletBalance, 2) }}</div>
                <div class="small text-muted">Wallet Balance</div>
            </a>
        </div>

        <div class="col-12 col-md-6 col-xl">
            <a href="{{ route('referrals.index') }}" class="maarto-stat-tile">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="maarto-stat-icon"><i class="fa-solid fa-user-group"></i></span>
                    <i class="fa-solid fa-arrow-up-right-from-square small text-muted"></i>
                </div>
                <div class="h4 fw-bold mb-0">&#8377;{{ number_format($referralEarnings, 2) }}</div>
                <div class="small text-muted">Referral Earnings</div>
            </a>
        </div>
    </div>

    {{-- Quick Action Shortcuts --}}
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h6 fw-bold mb-0">Quick Actions</h2>
            <span class="small text-muted">Instant shortcuts</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-main-yellow btn-pill-sm">
                <i class="fa-solid fa-screwdriver-wrench me-1"></i>Book a Service
            </a>
            <a href="{{ route('browse', ['type' => 'products']) }}" class="btn btn-brand-teal btn-pill-sm">
                <i class="fa-solid fa-bag-shopping me-1"></i>Shop Products
            </a>
            <a href="{{ route('addresses.index') }}" class="btn btn-light border btn-pill-sm">
                <i class="fa-solid fa-location-dot me-1"></i>Saved Addresses ({{ $addressesCount }})
            </a>
            <a href="{{ route('events.index') }}" class="btn btn-light border btn-pill-sm">
                <i class="fa-solid fa-champagne-glasses me-1"></i>Request Event
            </a>
            <a href="{{ route('referrals.index') }}" class="btn btn-light border btn-pill-sm">
                <i class="fa-solid fa-share-nodes me-1"></i>Invite &amp; Earn
            </a>
            <a href="{{ route('support.index') }}" class="btn btn-light border btn-pill-sm">
                <i class="fa-regular fa-life-ring me-1"></i>Get Help
            </a>
            <a href="{{ route('notifications.index') }}" class="btn btn-light border btn-pill-sm">
                <i class="fa-regular fa-bell me-1"></i>Notifications
                @if(($unreadNotificationsCount ?? 0) > 0)
                    <span class="badge rounded-pill ms-1" style="background-color: var(--maarto-action); color: var(--maarto-dark-text);">{{ $unreadNotificationsCount }}</span>
                @endif
            </a>
        </div>
    </div>

    <div class="row g-4 mb-4">
        {{-- Upcoming Service Bookings --}}
        <div class="col-12 col-xl-6">
            <div class="maarto-portal-card maarto-portal-card--hover h-100 fade-up">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 fw-bold mb-0">Upcoming Service Bookings</h2>
                    <a href="{{ route('bookings.index') }}" class="small fw-semibold text-decoration-none" style="color: var(--maarto-brand);">View All</a>
                </div>
                @forelse($upcomingBookings as $booking)
                    <a href="{{ route('bookings.show', $booking) }}" class="d-flex justify-content-between align-items-center py-2 text-decoration-none text-dark {{ !$loop->last ? 'border-bottom' : '' }}">
                        <div>
                            <div class="fw-semibold small">{{ $booking->service?->title ?? 'Home Service' }}</div>
                            <div class="text-muted small">
                                {{ $booking->booking_number }} &middot; {{ optional($booking->scheduled_date)->format('d M Y') }} ({{ $booking->scheduled_slot }})
                            </div>
                        </div>
                        <div class="text-end flex-shrink-0 ms-2">
                            <span class="maarto-status-pill maarto-status-pill--teal">{{ str_replace('_', ' ', $booking->status) }}</span>
                            <div class="small fw-semibold mt-1">&#8377;{{ number_format((float) $booking->total_amount, 0) }}</div>
                        </div>
                    </a>
                @empty
                    <div class="text-center py-4 text-muted small">
                        No upcoming bookings right now.
                        <div class="mt-2">
                            <a href="{{ route('browse', ['type' => 'services']) }}" class="btn btn-brand-teal btn-pill-sm">Explore Services</a>
                        </div>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Recent Product Orders --}}
        <div class="col-12 col-xl-6">
            <div class="maarto-portal-card maarto-portal-card--hover h-100 fade-up">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 fw-bold mb-0">Recent Orders</h2>
                    <a href="{{ route('orders.index') }}" class="small fw-semibold text-decoration-none" style="color: var(--maarto-brand);">View All</a>
                </div>
                @forelse($recentOrders as $order)
                    <a href="{{ route('orders.show', $order) }}" class="d-flex justify-content-between align-items-center py-2 text-decoration-none text-dark {{ !$loop->last ? 'border-bottom' : '' }}">
                        <div>
                            <div class="fw-semibold small">{{ $order->order_number }}</div>
                            <div class="text-muted small">
                                {{ $order->items->first()?->product_title ?? 'Maarto Product Order' }}
                                &middot; Payment: <span class="text-capitalize">{{ $order->payment_status }}</span>
                            </div>
                        </div>
                        <div class="text-end flex-shrink-0 ms-2">
                            <span class="maarto-status-pill maarto-status-pill--yellow">{{ str_replace('_', ' ', $order->status) }}</span>
                            <div class="small fw-semibold mt-1">&#8377;{{ number_format((float) $order->total_amount, 2) }}</div>
                        </div>
                    </a>
                @empty
                    <div class="text-center py-4 text-muted small">
                        You have not placed any product orders yet.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="row g-4">
        {{-- Profile Summary --}}
        <div class="col-12 col-lg-5">
            <div class="maarto-portal-card h-100 fade-up">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 fw-bold mb-0">Profile Summary</h2>
                    <a href="{{ route('profile.edit') }}" class="small fw-semibold text-decoration-none" style="color: var(--maarto-brand);">Manage</a>
                </div>
                <div class="d-flex align-items-center gap-3 mb-3">
                    @if($customer->profile_image || $customer->avatar)
                        <img src="{{ $customer->avatar_url }}" alt="{{ $customer->name }}" class="maarto-portal-avatar border" style="width: 56px; height: 56px;">
                    @else
                        <span class="maarto-portal-avatar" style="width: 56px; height: 56px;">{{ $customer->initials }}</span>
                    @endif
                    <div class="min-w-0">
                        <div class="fw-bold">{{ $customer->name }}</div>
                        <div class="small text-muted text-truncate">{{ $customer->email }}</div>
                        <div class="mt-1 d-flex flex-wrap gap-1">
                            <span class="maarto-status-pill maarto-status-pill--teal">{{ $customer->status }}</span>
                            @if($customer->hasVerifiedEmail())
                                <span class="maarto-status-pill maarto-status-pill--neutral">Email Verified</span>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="small text-muted">
                    <div><strong>Mobile:</strong> {{ $customer->phone ?: 'Not linked' }}</div>
                    <div><strong>Referral Code:</strong> <span class="fw-semibold text-dark">{{ $customer->referral_code }}</span></div>
                </div>
            </div>
        </div>

        {{-- Recent Notifications --}}
        <div class="col-12 col-lg-7">
            <div class="maarto-portal-card h-100 fade-up">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 fw-bold mb-0">
                        Recent Notifications
                        @if($unreadNotificationsCount > 0)
                            <span class="badge rounded-pill ms-1" style="background-color: var(--maarto-action); color: var(--maarto-dark-text);">{{ $unreadNotificationsCount }} unread</span>
                        @endif
                    </h2>
                    <a href="{{ route('notifications.index') }}" class="small fw-semibold text-decoration-none" style="color: var(--maarto-brand);">Notification Center</a>
                </div>
                @forelse($recentNotifications as $notif)
                    <div class="d-flex justify-content-between align-items-start gap-2 py-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                        <div>
                            <div class="small fw-semibold {{ $notif->read_at ? 'text-muted' : 'text-dark' }}">
                                @if(! $notif->read_at)
                                    <span class="d-inline-block rounded-circle me-1" style="width: 8px; height: 8px; background: var(--maarto-brand);"></span>
                                @endif
                                {{ $notif->data['title'] ?? 'Account Update' }}
                            </div>
                            <div class="small text-muted">{{ $notif->data['body'] ?? '' }}</div>
                        </div>
                        <span class="small text-muted flex-shrink-0">{{ $notif->created_at?->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="small text-muted mb-0">No notifications yet.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
