@extends('layouts.customer')

@section('title', 'Ticket ' . $ticket->ticket_number)

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <div class="small text-muted">{{ $ticket->ticket_number }} &middot; {{ ucfirst($ticket->category ?? 'general') }} &middot; Priority: {{ ucfirst($ticket->priority ?? 'normal') }}</div>
                <h1 class="h4 fw-bold mb-1">{{ $ticket->subject }}</h1>
                <span class="maarto-status-pill maarto-status-pill--teal">{{ str_replace('_', ' ', $ticket->status) }}</span>
            </div>
            <a href="{{ route('support.index') }}" class="btn btn-light border btn-pill-sm">
                <i class="fa-solid fa-arrow-left me-1"></i>All Tickets
            </a>
        </div>
    </div>

    <div class="maarto-portal-card fade-up mb-4">
        <h2 class="h6 fw-bold mb-3">Support Conversation</h2>
        <div class="d-grid gap-3 mb-4">
            @forelse($ticket->replies as $reply)
                <div class="p-3 rounded-4 {{ $reply->sender_type === 'customer' ? 'border bg-white ms-md-4' : 'me-md-4' }}"
                     style="{{ $reply->sender_type !== 'customer' ? 'background-color: var(--maarto-pale);' : '' }}">
                    <div class="d-flex justify-content-between small mb-1">
                        <strong style="color: {{ $reply->sender_type === 'customer' ? 'var(--maarto-dark-text)' : 'var(--maarto-brand)' }};">
                            {{ $reply->sender_type === 'customer' ? $customer->name : 'Maarto Support Team' }}
                        </strong>
                        <span class="text-muted">{{ $reply->created_at?->format('d M Y, h:i A') }}</span>
                    </div>
                    <div class="small">{{ $reply->message }}</div>
                </div>
            @empty
                <div class="p-3 rounded-4 border bg-white">
                    <div class="small">{{ $ticket->message }}</div>
                </div>
            @endforelse
        </div>

        <form action="{{ route('support.reply', $ticket) }}" method="POST">
            @csrf
            <div class="mb-2">
                <label for="message" class="form-label small fw-semibold">Add a Reply</label>
                <textarea name="message" id="message" rows="3" class="form-control form-control-sm @error('message') is-invalid @enderror" placeholder="Write your follow-up message..." required></textarea>
                @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <button type="submit" class="btn btn-brand-teal btn-pill-sm">
                <i class="fa-solid fa-reply me-1"></i>Send Reply
            </button>
        </form>
    </div>
@endsection
