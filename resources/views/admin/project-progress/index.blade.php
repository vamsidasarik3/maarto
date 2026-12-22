@extends('layouts.admin')

@section('title', 'Project Progress Audit')

@section('content')
    <x-admin.page-title
        title="Maarto Project Progress Audit"
        subtitle="Evidence-based implementation &amp; QA audit across all modules (Last audited: {{ $auditDate }}).">
        <x-slot:actions>
            @if(!empty($testSuiteSummary))
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                    <i class="fa-solid fa-check-double me-1"></i>
                    Tests: {{ $testSuiteSummary['passed'] }} Passed ({{ $testSuiteSummary['assertions'] }} assertions)
                </span>
            @endif
        </x-slot:actions>
    </x-admin.page-title>

    {{-- Overall Statistics --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Total Tasks" :value="$summary['total']" icon="fa-list-check" color="primary" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Completed" :value="$summary['completed']" icon="fa-circle-check" color="success"
                :href="route('admin.project-progress.index', ['status' => 'COMPLETED'])" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Partially Done" :value="$summary['partial']" icon="fa-circle-half-stroke" color="info"
                :href="route('admin.project-progress.index', ['status' => 'PARTIALLY COMPLETED'])" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="In Progress" :value="$summary['in_progress']" icon="fa-spinner" color="warning"
                :href="route('admin.project-progress.index', ['status' => 'IN PROGRESS'])" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Pending" :value="$summary['pending']" icon="fa-clock" color="secondary"
                :href="route('admin.project-progress.index', ['status' => 'PENDING'])" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-admin.stat-card label="Blocked" :value="$summary['blocked']" icon="fa-ban" color="danger"
                :href="route('admin.project-progress.index', ['status' => 'BLOCKED'])" />
        </div>
    </div>

    {{-- Overall Completion Progress Bar --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h2 class="h6 fw-bold mb-0">Overall Verified Completion</h2>
                    <div class="small text-muted">{{ $summary['completed'] }} completed out of {{ $summary['total'] }} audited tasks ({{ $summary['remaining'] }} remaining across partial, in-progress, pending &amp; blocked)</div>
                </div>
                <span class="h4 fw-bold text-success mb-0">{{ $summary['completion_pct'] }}%</span>
            </div>
            <div class="progress" style="height: 14px;" role="progressbar" aria-valuenow="{{ $summary['completion_pct'] }}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar bg-success" style="width: {{ $summary['completion_pct'] }}%"></div>
                <div class="progress-bar bg-info" style="width: {{ $summary['total'] > 0 ? round(($summary['partial'] / $summary['total']) * 100, 1) : 0 }}%"></div>
                <div class="progress-bar bg-warning" style="width: {{ $summary['total'] > 0 ? round(($summary['in_progress'] / $summary['total']) * 100, 1) : 0 }}%"></div>
                <div class="progress-bar bg-danger" style="width: {{ $summary['total'] > 0 ? round(($summary['blocked'] / $summary['total']) * 100, 1) : 0 }}%"></div>
            </div>
        </div>
    </div>

    {{-- Visual Analytics Charts --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent"><h3 class="h6 fw-bold mb-0">Task Status Distribution</h3></div>
                <div class="card-body d-flex align-items-center justify-content-center" style="min-height: 280px;">
                    <canvas id="taskDistributionChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent"><h3 class="h6 fw-bold mb-0">Module-Wise Completion (%)</h3></div>
                <div class="card-body" style="min-height: 280px;">
                    <canvas id="moduleCompletionChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    {{-- Module-wise Breakdown Table --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
            <h3 class="h6 fw-bold mb-0">Module-Wise Breakdown ({{ $modules->count() }} Modules)</h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Module</th>
                        <th class="text-center">Total</th>
                        <th class="text-center">Completed</th>
                        <th class="text-center">Partial</th>
                        <th class="text-center">In Progress</th>
                        <th class="text-center">Pending</th>
                        <th class="text-center">Blocked</th>
                        <th style="min-width: 150px;">Completion %</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($modules as $mod)
                        <tr>
                            <td class="fw-semibold small">
                                <a href="{{ route('admin.project-progress.index', ['module' => $mod['module']]) }}" class="text-decoration-none">
                                    {{ $mod['module'] }}
                                </a>
                            </td>
                            <td class="text-center small fw-semibold">{{ $mod['total'] }}</td>
                            <td class="text-center"><span class="badge bg-success-subtle text-success">{{ $mod['completed'] }}</span></td>
                            <td class="text-center"><span class="badge bg-info-subtle text-info">{{ $mod['partial'] }}</span></td>
                            <td class="text-center"><span class="badge bg-warning-subtle text-warning">{{ $mod['in_progress'] }}</span></td>
                            <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">{{ $mod['pending'] }}</span></td>
                            <td class="text-center"><span class="badge bg-danger-subtle text-danger">{{ $mod['blocked'] }}</span></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 8px;">
                                        <div class="progress-bar {{ $mod['completion_pct'] >= 100 ? 'bg-success' : ($mod['completion_pct'] >= 50 ? 'bg-primary' : 'bg-warning') }}"
                                             style="width: {{ $mod['completion_pct'] }}%"></div>
                                    </div>
                                    <span class="small fw-semibold" style="width: 48px;">{{ $mod['completion_pct'] }}%</span>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Detailed Task Report with Filters --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h3 class="h6 fw-bold mb-0">Detailed Task Audit ({{ $tasks->count() }} shown)</h3>
            <form method="GET" action="{{ route('admin.project-progress.index') }}" class="d-flex flex-wrap gap-2">
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search Task ID, name, evidence..." style="width: 220px;">
                <select name="module" class="form-select form-select-sm" style="width: auto; max-width: 220px;">
                    <option value="">All Modules</option>
                    @foreach($moduleNames as $mName)
                        <option value="{{ $mName }}" @selected($moduleFilter === $mName)>{{ $mName }}</option>
                    @endforeach
                </select>
                <select name="status" class="form-select form-select-sm" style="width: auto;">
                    <option value="">All Statuses</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st }}" @selected($statusFilter === $st)>{{ $st }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                @if($search !== '' || $moduleFilter !== '' || $statusFilter !== '')
                    <a href="{{ route('admin.project-progress.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                @endif
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Task ID</th>
                        <th>Task Name</th>
                        <th>Module</th>
                        <th>Status</th>
                        <th>Implementation Evidence</th>
                        <th>Remaining Work</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tasks as $task)
                        @php
                            $badgeClass = match($task['status']) {
                                'COMPLETED' => 'bg-success',
                                'PARTIALLY COMPLETED' => 'bg-info text-dark',
                                'IN PROGRESS' => 'bg-warning text-dark',
                                'BLOCKED' => 'bg-danger',
                                default => 'bg-secondary',
                            };
                        @endphp
                        <tr>
                            <td class="fw-bold small text-nowrap">{{ $task['id'] }}</td>
                            <td class="small fw-semibold">{{ $task['title'] }}</td>
                            <td class="small text-muted">{{ $task['module'] }}</td>
                            <td><span class="badge {{ $badgeClass }}">{{ $task['status'] }}</span></td>
                            <td class="small">{{ $task['evidence'] ?? '—' }}</td>
                            <td class="small text-muted">{{ $task['remaining_work'] ?? 'None' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No tasks matched the selected filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const distCtx = document.getElementById('taskDistributionChart');
    if (distCtx && window.Chart) {
        new Chart(distCtx, {
            type: 'doughnut',
            data: {
                labels: ['Completed', 'Partially Completed', 'In Progress', 'Pending', 'Blocked'],
                datasets: [{
                    data: [
                        {{ $summary['completed'] }},
                        {{ $summary['partial'] }},
                        {{ $summary['in_progress'] }},
                        {{ $summary['pending'] }},
                        {{ $summary['blocked'] }}
                    ],
                    backgroundColor: ['#198754', '#0dcaf0', '#ffc107', '#6c757d', '#dc3545']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }

    const modCtx = document.getElementById('moduleCompletionChart');
    if (modCtx && window.Chart) {
        new Chart(modCtx, {
            type: 'bar',
            data: {
                labels: @json($modules->pluck('module')->values()),
                datasets: [{
                    label: 'Completed %',
                    data: @json($modules->pluck('completion_pct')->values()),
                    backgroundColor: '#FE760E',
                    borderRadius: 6
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                scales: { x: { min: 0, max: 100 } },
                plugins: { legend: { display: false } }
            }
        });
    }
});
</script>
@endpush
