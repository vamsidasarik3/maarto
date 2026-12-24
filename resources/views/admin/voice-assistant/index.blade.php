@extends('layouts.admin')

@section('title', 'AI Voice Assistant Usage & Logs')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">AI Voice Assistant — Usage &amp; Monitoring</h1>
        <p class="text-muted small mb-0">Privacy-safe telemetry, daily quota controls, errors, rate limits, and real measured latencies. Private conversation transcripts are never displayed here.</p>
    </div>
    <span class="badge {{ config('voice_assistant.enabled') ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} px-3 py-2">
        Assistant: {{ config('voice_assistant.enabled') ? 'Enabled' : 'Disabled' }}
        · Key: {{ trim((string) config('voice_assistant.gemini.api_key')) !== '' ? 'Configured' : 'Missing' }}
    </span>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small fw-semibold">Today’s Quota Usage</div>
            <div class="h4 fw-bold mb-1">{{ $stats['today_requests'] }} / {{ $stats['global_daily_limit'] }}</div>
            <div class="progress" style="height:6px;"><div class="progress-bar bg-success" style="width: {{ $stats['quota_pct'] }}%"></div></div>
            <div class="small text-muted mt-1">{{ $stats['actor_daily_limit'] }}/day per customer</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small fw-semibold">7-Day Tokens (In / Out)</div>
            <div class="h5 fw-bold mb-1">{{ number_format($stats['week_input_tokens']) }} / {{ number_format($stats['week_output_tokens']) }}</div>
            <div class="small text-muted">Est. paid equiv: ~${{ number_format($stats['estimated_cost_usd_7d'], 4) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small fw-semibold">Errors &amp; Rate Limits (7d)</div>
            <div class="h4 fw-bold mb-1 text-danger">{{ $stats['week_errors'] }} <span class="fs-6 text-warning fw-semibold">/ {{ $stats['week_rate_limits'] }} 429s</span></div>
            <div class="small text-muted">STT fails: {{ $stats['week_stt_failures'] }} · Tool fails: {{ $stats['week_tool_failures'] }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small fw-semibold">Avg Backend Latency (7d)</div>
            <div class="h4 fw-bold mb-1">{{ $stats['avg_latency_ms'] }} ms</div>
            <div class="small text-muted">Live sessions: {{ $stats['live_sessions_week'] }} · Active chats: {{ $stats['active_conversations'] }}</div>
        </div></div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold">Usage &amp; Error Events</span>
        <form method="GET" action="{{ route('admin.voice-assistant.logs') }}" class="d-flex gap-2">
            <select name="status" class="form-select form-select-sm" style="width:auto;">
                <option value="">All statuses</option>
                @foreach(['ok', 'rate_limited', 'error', 'quota_blocked', 'not_configured', 'timeout'] as $st)
                    <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
                @endforeach
            </select>
            <select name="operation" class="form-select form-select-sm" style="width:auto;">
                <option value="">All operations</option>
                @foreach(['chat', 'audio_transcribe', 'live_token', 'live_tool', 'client_event'] as $op)
                    <option value="{{ $op }}" @selected(request('operation') === $op)>{{ $op }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-sm btn-success">Filter</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Time</th>
                    <th>Operation</th>
                    <th>Model</th>
                    <th>Tokens</th>
                    <th>Latency</th>
                    <th>Tools</th>
                    <th>Status / Code</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    <tr>
                        <td class="small text-muted">{{ $log->created_at?->format('d M H:i:s') }}</td>
                        <td class="small fw-semibold">{{ $log->operation }}</td>
                        <td class="small text-muted">{{ $log->model ?? '—' }}</td>
                        <td class="small">{{ $log->input_tokens }} / {{ $log->output_tokens }}</td>
                        <td class="small">{{ $log->latency_ms }} ms</td>
                        <td class="small">{{ $log->tool_calls_count }}</td>
                        <td>
                            <span class="badge {{ $log->status === 'ok' ? 'bg-success-subtle text-success' : ($log->status === 'rate_limited' ? 'bg-warning-subtle text-warning' : 'bg-danger-subtle text-danger') }}">{{ $log->status }}</span>
                            @if($log->error_code)
                                <span class="small text-muted ms-1">{{ $log->error_code }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No usage logs recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($logs->hasPages())
        <div class="card-footer">{{ $logs->links() }}</div>
    @endif
</div>

<div class="card">
    <div class="card-header fw-bold">Recent Real-Time Live Sessions</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Session</th>
                    <th>Model</th>
                    <th>Lang</th>
                    <th>Status</th>
                    <th>Reconnects</th>
                    <th>Duration</th>
                    <th>Measured Latency</th>
                </tr>
            </thead>
            <tbody>
                @forelse($liveSessions as $ls)
                    @php
                        $dur = ($ls->created_at && $ls->ended_at) ? $ls->created_at->diffInSeconds($ls->ended_at) . 's' : 'active';
                        $m = $ls->metrics['latest'] ?? [];
                    @endphp
                    <tr>
                        <td class="small font-monospace">{{ \Illuminate\Support\Str::limit($ls->uuid, 12, '') }}</td>
                        <td class="small">{{ $ls->model }}</td>
                        <td class="small">{{ $ls->language }}</td>
                        <td><span class="badge bg-light text-dark border">{{ $ls->status }}</span></td>
                        <td class="small">{{ $ls->reconnect_count }}</td>
                        <td class="small">{{ $dur }}</td>
                        <td class="small text-muted">
                            @if(!empty($m))
                                @if(isset($m['ai_response_ms'])) AI {{ $m['ai_response_ms'] }}ms @endif
                                @if(isset($m['audio_playback_ms'])) · Play {{ $m['audio_playback_ms'] }}ms @endif
                                @if(isset($m['reconnect_ms'])) · Reconn {{ $m['reconnect_ms'] }}ms @endif
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-3">No Live API sessions recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
