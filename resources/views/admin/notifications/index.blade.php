@extends('layouts.admin')

@section('title', 'Notification Logs')

@section('content')
    <x-admin.page-title title="Notification Logs" subtitle="Monitor customer notification deliveries, failures, and safe retries ({{ $failedCount }} failed).">
        <x-slot:actions>
            <a href="{{ route('admin.notifications.templates') }}" class="btn btn-outline-primary btn-sm">
                <i class="fa-solid fa-file-lines me-1"></i>Manage Templates
            </a>
        </x-slot:actions>
    </x-admin.page-title>

    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.notifications.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Search</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Customer name or event type...">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Channel</label>
                    <select name="channel" class="form-select form-select-sm">
                        <option value="">All Channels</option>
                        @foreach(['in_app' => 'In-App', 'sms' => 'SMS', 'fcm' => 'Push (FCM)'] as $k => $v)
                            <option value="{{ $k }}" @selected($channel === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        @foreach(['queued', 'sent', 'delivered', 'failed', 'skipped'] as $s)
                            <option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>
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
                        <th>ID</th>
                        <th>Customer</th>
                        <th>Event</th>
                        <th>Channel</th>
                        <th>Status</th>
                        <th>Error</th>
                        <th>Timestamp</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td>#{{ $log->id }}</td>
                            <td>{{ $log->user?->name ?? 'System' }}</td>
                            <td class="font-monospace">{{ $log->event_type }}</td>
                            <td class="text-uppercase">{{ $log->channel }}</td>
                            <td>
                                <span class="badge {{ $log->status === 'failed' ? 'text-bg-danger' : ($log->status === 'sent' ? 'text-bg-success' : 'text-bg-secondary') }}">
                                    {{ ucfirst($log->status) }}
                                </span>
                            </td>
                            <td class="text-danger">{{ \Illuminate\Support\Str::limit($log->error_message ?? '-', 60) }}</td>
                            <td>{{ $log->created_at?->format('d M Y, h:i A') }}</td>
                            <td class="text-end">
                                @if($log->status === 'failed' && in_array($log->channel, ['sms', 'fcm'], true))
                                    @can('settings.edit')
                                        <form action="{{ route('admin.notifications.retry', $log) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-warning btn-sm">Retry</button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">No notification logs found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
            <div class="card-footer">{{ $logs->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
