@extends('layouts.admin')

@section('title', 'API Integrations')

@section('content')
    <x-admin.page-title
        title="Third-Party API Integrations"
        subtitle="Monitor status, environment, configuration completeness, and sanitized API logs. Secrets are never displayed in the admin panel."
    />

    <div class="row g-3 mb-4">
        @foreach($integrations as $item)
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <h2 class="h6 fw-bold mb-1">{{ $item['name'] }}</h2>
                                <span class="badge bg-light text-dark border text-uppercase">{{ $item['environment'] }}</span>
                            </div>
                            @if($item['configured'])
                                <span class="badge text-bg-success">Configured</span>
                            @else
                                <span class="badge text-bg-warning">Incomplete</span>
                            @endif
                        </div>

                        <div class="small text-muted mb-2">
                            Status:
                            <strong class="{{ $item['enabled'] ? 'text-success' : 'text-secondary' }}">
                                {{ $item['enabled'] ? 'Enabled' : 'Disabled' }}
                            </strong>
                        </div>

                        @if(! empty($item['missing_keys']))
                            <div class="alert alert-warning py-1 px-2 small mb-2">
                                <strong>Missing env keys:</strong>
                                <span class="font-monospace">{{ implode(', ', $item['missing_keys']) }}</span>
                            </div>
                        @endif

                        <div class="small text-muted mb-3">
                            <div><strong>Last Success:</strong> {{ $item['last_success'] ? \Carbon\Carbon::parse($item['last_success'])->diffForHumans() : 'Never' }}</div>
                            @if($item['last_error'])
                                <div class="text-danger"><strong>Last Error:</strong> {{ $item['last_error']['message'] ?? 'Unknown' }}</div>
                            @endif
                        </div>

                        <div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top">
                            @if($item['toggleable'] && auth('admin')->user()?->can('settings.edit'))
                                <form action="{{ route('admin.integrations.toggle', $item['key']) }}" method="POST" class="d-inline">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="enabled" value="{{ $item['enabled'] ? '0' : '1' }}">
                                    <button type="submit" class="btn btn-sm {{ $item['enabled'] ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                        {{ $item['enabled'] ? 'Disable' : 'Enable' }}
                                    </button>
                                </form>
                            @else
                                <span class="small text-muted">Managed via .env</span>
                            @endif
                            <span class="small text-muted font-monospace">env-managed</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Recent Sanitized API Logs</span>
            <span class="small text-muted">Last 30 requests (secrets, tokens, OTPs &amp; IDs redacted)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Integration</th>
                        <th>Operation</th>
                        <th>Status</th>
                        <th>HTTP</th>
                        <th>Duration</th>
                        <th>Reference</th>
                        <th>Error</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentLogs as $log)
                        <tr>
                            <td class="text-muted text-nowrap">{{ $log->created_at?->format('d M H:i:s') }}</td>
                            <td class="fw-semibold text-uppercase">{{ $log->integration }}</td>
                            <td class="font-monospace">{{ $log->operation }}</td>
                            <td>
                                @php
                                    $cls = match($log->status) {
                                        'success' => 'text-bg-success',
                                        'skipped' => 'text-bg-secondary',
                                        'rate_limited', 'timeout' => 'text-bg-warning',
                                        default => 'text-bg-danger',
                                    };
                                @endphp
                                <span class="badge {{ $cls }}">{{ $log->status }}</span>
                            </td>
                            <td>{{ $log->http_status ?? '-' }}</td>
                            <td>{{ $log->duration_ms }} ms</td>
                            <td class="font-monospace">{{ $log->reference_id ? \Illuminate\Support\Str::limit($log->reference_id, 24) : '-' }}</td>
                            <td class="text-danger">{{ $log->error_message ? \Illuminate\Support\Str::limit($log->error_message, 60) : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No integration API calls logged yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
