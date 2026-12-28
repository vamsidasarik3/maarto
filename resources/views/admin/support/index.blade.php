@extends('layouts.admin')

@section('title', 'Support Tickets')

@section('content')
    <x-admin.page-title title="Support Tickets" subtitle="Manage customer support inquiries, unread replies, and ticket statuses." />

    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.support.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Search</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Ticket #, subject, or customer...">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small fw-semibold">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        @foreach(\App\Models\SupportTicket::STATUSES as $s)
                            <option value="{{ $s }}" @selected($status === $s)>{{ ucwords(str_replace('_', ' ', $s)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small fw-semibold">Priority</label>
                    <select name="priority" class="form-select form-select-sm">
                        <option value="">All</option>
                        @foreach(\App\Models\SupportTicket::PRIORITIES as $p)
                            <option value="{{ $p }}" @selected($priority === $p)>{{ ucfirst($p) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small fw-semibold">Category</label>
                    <select name="category" class="form-select form-select-sm">
                        <option value="">All</option>
                        @foreach(\App\Models\SupportTicket::CATEGORIES as $c)
                            <option value="{{ $c }}" @selected($category === $c)>{{ ucfirst($c) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Ticket</th>
                        <th>Customer</th>
                        <th>Category / Priority</th>
                        <th>Status</th>
                        <th>Messages</th>
                        <th>Updated</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tickets as $ticket)
                        <tr>
                            <td>
                                <div class="fw-semibold font-monospace">{{ $ticket->ticket_number }}</div>
                                <div class="text-muted">{{ \Illuminate\Support\Str::limit($ticket->subject, 45) }}</div>
                            </td>
                            <td>{{ $ticket->user?->name ?? '-' }}</td>
                            <td>{{ ucfirst($ticket->category ?? 'general') }} &middot; <span class="badge text-bg-light border">{{ ucfirst($ticket->priority ?? 'normal') }}</span></td>
                            <td><span class="badge text-bg-secondary">{{ ucwords(str_replace('_', ' ', $ticket->status)) }}</span></td>
                            <td>
                                {{ $ticket->replies_count }}
                                @if(($ticket->unread_customer_replies_count ?? 0) > 0)
                                    <span class="badge text-bg-danger ms-1">{{ $ticket->unread_customer_replies_count }} unread</span>
                                @endif
                            </td>
                            <td>{{ $ticket->updated_at?->diffForHumans() }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.support.show', $ticket) }}" class="btn btn-outline-primary btn-sm">Open</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No support tickets found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($tickets->hasPages())
            <div class="card-footer">{{ $tickets->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
