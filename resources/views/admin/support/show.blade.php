@extends('layouts.admin')

@section('title', 'Ticket ' . $ticket->ticket_number)

@section('content')
    <x-admin.page-title :title="$ticket->ticket_number . ' — ' . $ticket->subject" subtitle="Customer support conversation and status controls.">
        <x-slot:actions>
            <a href="{{ route('admin.support.index') }}" class="btn btn-light border btn-sm">Back to Tickets</a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="row g-4">
        <div class="col-12 col-lg-8">
            <div class="card mb-4">
                <div class="card-header">Conversation History</div>
                <div class="card-body">
                    <div class="d-grid gap-3 mb-4">
                        @foreach($ticket->replies as $reply)
                            <div class="p-3 rounded-3 border {{ $reply->sender_type === 'admin' ? 'bg-light ms-md-4' : 'bg-white me-md-4' }}">
                                <div class="d-flex justify-content-between small mb-1">
                                    <strong>
                                        {{ $reply->sender_type === 'admin' ? ($reply->adminUser?->name ?? 'Maarto Support') : ($ticket->user?->name ?? 'Customer') }}
                                    </strong>
                                    <span class="text-muted">{{ $reply->created_at?->format('d M Y, h:i A') }}</span>
                                </div>
                                <div class="small">{{ $reply->message }}</div>
                            </div>
                        @endforeach
                    </div>

                    @can('customers.edit')
                        <form action="{{ route('admin.support.reply', $ticket) }}" method="POST">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Reply to Customer</label>
                                <textarea name="message" rows="3" class="form-control form-control-sm" placeholder="Write your response..." required></textarea>
                            </div>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <select name="status" class="form-select form-select-sm" style="width: auto;">
                                    <option value="">Keep / auto-set In Progress</option>
                                    @foreach(\App\Models\SupportTicket::STATUSES as $s)
                                        <option value="{{ $s }}" @selected($ticket->status === $s)>{{ ucwords(str_replace('_', ' ', $s)) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Send Reply</button>
                            </div>
                        </form>
                    @endcan
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card">
                <div class="card-header">Ticket Details</div>
                <div class="card-body small">
                    <dl class="row mb-3">
                        <dt class="col-5 text-muted">Customer</dt>
                        <dd class="col-7">{{ $ticket->user?->name ?? '-' }}</dd>
                        <dt class="col-5 text-muted">Category</dt>
                        <dd class="col-7">{{ ucfirst($ticket->category ?? 'general') }}</dd>
                        <dt class="col-5 text-muted">Priority</dt>
                        <dd class="col-7">{{ ucfirst($ticket->priority ?? 'normal') }}</dd>
                        <dt class="col-5 text-muted">Status</dt>
                        <dd class="col-7 fw-semibold">{{ ucwords(str_replace('_', ' ', $ticket->status)) }}</dd>
                    </dl>
                    @can('customers.edit')
                        <form action="{{ route('admin.support.status', $ticket) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <label class="form-label small fw-semibold">Update Status</label>
                            <div class="d-flex gap-2">
                                <select name="status" class="form-select form-select-sm">
                                    @foreach(\App\Models\SupportTicket::STATUSES as $s)
                                        <option value="{{ $s }}" @selected($ticket->status === $s)>{{ ucwords(str_replace('_', ' ', $s)) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-outline-primary btn-sm">Save</button>
                            </div>
                        </form>
                    @endcan
                </div>
            </div>
        </div>
    </div>
@endsection
