@extends('layouts.customer')

@section('title', 'Help & Support')

@section('portal_content')
    <div class="maarto-portal-card fade-up mb-4">
        <h1 class="h4 fw-bold mb-1">Help &amp; Support</h1>
        <p class="small text-muted mb-0">Create a support ticket or track conversations with the Maarto care team.</p>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-5">
            <div class="maarto-portal-card fade-up">
                <h2 class="h6 fw-bold mb-3">Create Support Ticket</h2>
                <form action="{{ route('support.store') }}" method="POST">
                    @csrf
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label for="category" class="form-label small fw-semibold">Topic</label>
                            <select name="category" id="category" class="form-select form-select-sm" required>
                                @foreach(['booking' => 'Service Booking', 'order' => 'Product Order', 'wallet' => 'Wallet & Credits', 'referral' => 'Referrals', 'account' => 'Account', 'general' => 'General'] as $val => $label)
                                    <option value="{{ $val }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label for="priority" class="form-label small fw-semibold">Priority</label>
                            <select name="priority" id="priority" class="form-select form-select-sm" required>
                                <option value="normal" selected>Normal</option>
                                <option value="low">Low</option>
                                <option value="high">High</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label for="subject" class="form-label small fw-semibold">Subject <span class="text-danger">*</span></label>
                        <input type="text" name="subject" id="subject" value="{{ old('subject') }}" class="form-control form-control-sm @error('subject') is-invalid @enderror" placeholder="Brief summary of your issue" required>
                        @error('subject')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="message" class="form-label small fw-semibold">Message <span class="text-danger">*</span></label>
                        <textarea name="message" id="message" rows="4" class="form-control form-control-sm @error('message') is-invalid @enderror" placeholder="Describe how we can help..." required>{{ old('message') }}</textarea>
                        @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <button type="submit" class="btn btn-main-yellow btn-pill-sm w-100">
                        <i class="fa-solid fa-paper-plane me-1"></i>Submit Ticket
                    </button>
                </form>
            </div>
        </div>

        <div class="col-12 col-xl-7">
            <div class="d-grid gap-3 stagger-children">
                @forelse($tickets as $ticket)
                    <a href="{{ route('support.show', $ticket) }}" class="maarto-portal-card maarto-portal-card--hover text-decoration-none text-dark d-block">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div>
                                <div class="small text-muted">{{ $ticket->ticket_number }} &middot; {{ ucfirst($ticket->category ?? 'general') }}</div>
                                <h3 class="h6 fw-bold mb-0">{{ $ticket->subject }}</h3>
                            </div>
                            <span class="maarto-status-pill {{ $ticket->status === 'closed' || $ticket->status === 'resolved' ? 'maarto-status-pill--neutral' : 'maarto-status-pill--teal' }}">
                                {{ str_replace('_', ' ', $ticket->status) }}
                            </span>
                        </div>
                        <p class="small text-muted mb-2">{{ \Illuminate\Support\Str::limit($ticket->message, 120) }}</p>
                        <div class="d-flex justify-content-between align-items-center small text-muted">
                            <span>
                                {{ $ticket->replies_count }} message(s)
                                @if(($ticket->unread_admin_replies_count ?? 0) > 0)
                                    <span class="badge rounded-pill ms-1" style="background-color: var(--maarto-action); color: var(--maarto-dark-text);">{{ $ticket->unread_admin_replies_count }} unread reply</span>
                                @endif
                            </span>
                            <span>Updated {{ $ticket->updated_at?->diffForHumans() }}</span>
                        </div>
                    </a>
                @empty
                    <div class="maarto-portal-card text-center py-5 text-muted">
                        <i class="fa-regular fa-life-ring fs-2 mb-2 d-block opacity-50"></i>
                        No support tickets created yet.
                    </div>
                @endforelse
            </div>

            @if($tickets->hasPages())
                <div class="mt-3">{{ $tickets->links('pagination::bootstrap-5') }}</div>
            @endif
        </div>
    </div>
@endsection
