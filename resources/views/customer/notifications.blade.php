@extends('layouts.customer')

@section('title', 'Notifications')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1 class="h4 fw-bold mb-1">Notification Center</h1>
                <p class="small text-muted mb-0">Stay updated on orders, bookings, events, wallet credits, and referrals ({{ $unreadCount }} unread).</p>
            </div>
            @if($unreadCount > 0)
                <form action="{{ route('notifications.readAll') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-brand-teal btn-pill-sm">
                        <i class="fa-solid fa-check-double me-1"></i>Mark All as Read
                    </button>
                </form>
            @endif
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
            @foreach(['all' => 'All', 'order' => 'Orders', 'booking' => 'Bookings', 'event' => 'Events', 'payment' => 'Payments', 'wallet' => 'Wallet', 'referral' => 'Referrals'] as $key => $label)
                <a href="{{ route('notifications.index', $key === 'all' ? [] : ['category' => $key]) }}"
                   class="btn btn-sm rounded-pill {{ $category === $key && !$onlyUnread ? 'btn-brand-teal' : 'btn-light border' }}">{{ $label }}</a>
            @endforeach
            <a href="{{ route('notifications.index', ['unread' => 1]) }}"
               class="btn btn-sm rounded-pill {{ $onlyUnread ? 'btn-main-yellow' : 'btn-light border' }}">Unread Only</a>
        </div>
    </div>

    <div class="maarto-portal-card fade-up">
        @forelse($notifications as $notif)
            @php
                $isUnread = $notif->read_at === null;
                $cat = $notif->data['category'] ?? 'general';
            @endphp
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 py-3 {{ !$loop->last ? 'border-bottom' : '' }}">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        @if($isUnread)
                            <span class="badge rounded-pill" style="background-color: var(--maarto-action); color: var(--maarto-dark-text);">New</span>
                        @endif
                        <span class="maarto-status-pill maarto-status-pill--neutral">{{ $cat }}</span>
                        <span class="small text-muted">{{ $notif->created_at?->diffForHumans() }}</span>
                    </div>
                    <div class="fw-bold small">{{ $notif->data['title'] ?? 'Maarto Notification' }}</div>
                    <div class="small text-muted">{{ $notif->data['body'] ?? '' }}</div>
                </div>
                <div class="d-flex gap-2 flex-shrink-0">
                    @if(!empty($notif->data['url']))
                        <a href="{{ $notif->data['url'] }}" class="btn btn-light border btn-sm rounded-pill">Open</a>
                    @endif
                    @if($isUnread)
                        <form action="{{ route('notifications.read', $notif->id) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-brand-teal btn-sm rounded-pill">Mark Read</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center py-5 text-muted small">
                <i class="fa-regular fa-bell-slash fs-2 mb-2 d-block opacity-50"></i>
                No notifications match this filter.
            </div>
        @endforelse

        @if($notifications->hasPages())
            <div class="mt-3">{{ $notifications->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
