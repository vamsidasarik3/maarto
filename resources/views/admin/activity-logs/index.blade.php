@extends('layouts.admin')

@section('title', 'Activity Logs')

@section('breadcrumbs')
    @include('admin.partials.breadcrumbs', ['items' => [['label' => 'Activity Logs']]])
@endsection

@section('content')
    <x-admin.page-title title="Activity Logs" subtitle="Audit trail of administrator logins, account changes, roles, permissions, and settings.">
        <x-slot:actions>
            @can('activity_logs.export')
                <a href="{{ route('admin.activity-logs.export', request()->query()) }}" class="btn btn-outline-success btn-sm">
                    <i class="fa-solid fa-file-csv me-1"></i>Export CSV
                </a>
            @endcan
        </x-slot:actions>
    </x-admin.page-title>

    {{-- Filters --}}
    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('admin.activity-logs.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label for="search" class="form-label small fw-medium mb-1">Search</label>
                    <input type="text" name="search" id="search" class="form-control form-control-sm"
                           placeholder="Description or event..." value="{{ request('search') }}">
                </div>
                <div class="col-6 col-md-2">
                    <label for="admin_id" class="form-label small fw-medium mb-1">Administrator</label>
                    <select name="admin_id" id="admin_id" class="form-select form-select-sm">
                        <option value="">All Admins</option>
                        @foreach($admins as $adminOption)
                            <option value="{{ $adminOption->id }}" @selected((string) request('admin_id') === (string) $adminOption->id)>
                                {{ $adminOption->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="module" class="form-label small fw-medium mb-1">Module</label>
                    <select name="module" id="module" class="form-select form-select-sm">
                        <option value="">All Modules</option>
                        @foreach($modules as $mod)
                            <option value="{{ $mod }}" @selected(request('module') === $mod)>{{ ucfirst(str_replace('_', ' ', $mod)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="date_from" class="form-label small fw-medium mb-1">From</label>
                    <input type="date" name="date_from" id="date_from" class="form-control form-control-sm" value="{{ request('date_from') }}">
                </div>
                <div class="col-6 col-md-2">
                    <label for="date_to" class="form-label small fw-medium mb-1">To</label>
                    <input type="date" name="date_to" id="date_to" class="form-control form-control-sm" value="{{ request('date_to') }}">
                </div>
                <div class="col-12 col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill" title="Filter">
                        <i class="fa-solid fa-filter"></i>
                    </button>
                    <a href="{{ route('admin.activity-logs.index') }}" class="btn btn-light btn-sm border" title="Clear">
                        <i class="fa-solid fa-xmark"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Date/Time</th>
                        <th>Administrator</th>
                        <th>Activity</th>
                        <th>Module</th>
                        <th>IP Address</th>
                        <th class="text-end">Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        @php $props = $log->properties?->toArray() ?? []; @endphp
                        <tr>
                            <td class="small text-muted text-nowrap">{{ $log->created_at?->format('d M Y, h:i A') }}</td>
                            <td>
                                <div class="fw-medium small">{{ $log->causer?->name ?? 'System' }}</div>
                                <div class="text-meta">{{ $log->causer?->email ?? '' }}</div>
                            </td>
                            <td class="small">
                                {{ $log->description }}
                                @if($log->event)
                                    <span class="badge badge-soft-secondary ms-1">{{ $log->event }}</span>
                                @endif
                            </td>
                            <td><span class="badge badge-soft-info">{{ $log->log_name ?? 'default' }}</span></td>
                            <td class="small text-muted">{{ $props['ip_address'] ?? '-' }}</td>
                            <td class="text-end">
                                <button type="button" class="btn btn-light btn-sm border view-log-details"
                                        data-bs-toggle="modal" data-bs-target="#activityDetailModal"
                                        data-description="{{ $log->description }}"
                                        data-admin="{{ $log->causer?->name ?? 'System' }}"
                                        data-module="{{ $log->log_name ?? 'default' }}"
                                        data-event="{{ $log->event ?? '-' }}"
                                        data-date="{{ $log->created_at?->format('d M Y, h:i:s A') }}"
                                        data-ip="{{ $props['ip_address'] ?? '-' }}"
                                        data-properties="{{ json_encode($props, JSON_PRETTY_PRINT) }}">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">No activity logs found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="small text-muted">
                    Showing {{ $logs->firstItem() }}–{{ $logs->lastItem() }} of {{ $logs->total() }} entries
                </div>
                {{ $logs->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>

    {{-- Activity Detail Modal --}}
    <div class="modal fade" id="activityDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Activity Log Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="row small mb-3">
                        <dt class="col-sm-3 text-muted">Date/Time</dt>
                        <dd class="col-sm-9" id="logDetailDate">-</dd>
                        <dt class="col-sm-3 text-muted">Administrator</dt>
                        <dd class="col-sm-9" id="logDetailAdmin">-</dd>
                        <dt class="col-sm-3 text-muted">Module</dt>
                        <dd class="col-sm-9" id="logDetailModule">-</dd>
                        <dt class="col-sm-3 text-muted">Event</dt>
                        <dd class="col-sm-9" id="logDetailEvent">-</dd>
                        <dt class="col-sm-3 text-muted">IP Address</dt>
                        <dd class="col-sm-9" id="logDetailIp">-</dd>
                        <dt class="col-sm-3 text-muted">Description</dt>
                        <dd class="col-sm-9" id="logDetailDescription">-</dd>
                    </dl>
                    <label class="form-label small fw-semibold text-muted">Safe Properties</label>
                    <pre class="rounded p-3 small mb-0 code-preview-box" id="logDetailProperties">{}</pre>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
$(function () {
    $(document).on('click', '.view-log-details', function () {
        const $btn = $(this);
        $('#logDetailDate').text($btn.data('date'));
        $('#logDetailAdmin').text($btn.data('admin'));
        $('#logDetailModule').text($btn.data('module'));
        $('#logDetailEvent').text($btn.data('event'));
        $('#logDetailIp').text($btn.data('ip'));
        $('#logDetailDescription').text($btn.data('description'));
        $('#logDetailProperties').text($btn.attr('data-properties'));
    });
});
</script>
@endpush
