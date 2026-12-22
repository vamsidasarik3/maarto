<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class ProjectProgressController extends Controller
{
    public function index(Request $request): View
    {
        $path = database_path('data/project_progress_audit.json');
        $payload = File::exists($path)
            ? json_decode((string) File::get($path), true)
            : ['audit_date' => now()->toDateString(), 'tasks' => []];

        $allTasks = collect($payload['tasks'] ?? []);

        $summary = $this->summarize($allTasks);

        $modules = $allTasks
            ->groupBy('module')
            ->map(function ($tasks, $moduleName) {
                return array_merge(['module' => $moduleName], $this->summarize($tasks));
            })
            ->values();

        $moduleFilter = trim((string) $request->query('module', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));

        $filteredTasks = $allTasks->filter(function (array $task) use ($moduleFilter, $statusFilter, $search) {
            if ($moduleFilter !== '' && ($task['module'] ?? '') !== $moduleFilter) {
                return false;
            }
            if ($statusFilter !== '' && ($task['status'] ?? '') !== $statusFilter) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(
                    ($task['id'] ?? '') . ' ' .
                    ($task['title'] ?? '') . ' ' .
                    ($task['module'] ?? '') . ' ' .
                    ($task['evidence'] ?? '') . ' ' .
                    ($task['remaining_work'] ?? '')
                );
                if (! str_contains($haystack, strtolower($search))) {
                    return false;
                }
            }

            return true;
        })->values();

        $moduleNames = $modules->pluck('module')->values();
        $statuses = ['COMPLETED', 'PARTIALLY COMPLETED', 'IN PROGRESS', 'PENDING', 'BLOCKED'];

        return view('admin.project-progress.index', [
            'auditDate' => $payload['audit_date'] ?? now()->toDateString(),
            'testSuiteSummary' => $payload['test_suite_summary'] ?? null,
            'summary' => $summary,
            'modules' => $modules,
            'tasks' => $filteredTasks,
            'moduleNames' => $moduleNames,
            'statuses' => $statuses,
            'moduleFilter' => $moduleFilter,
            'statusFilter' => $statusFilter,
            'search' => $search,
        ]);
    }

    private function summarize($tasks): array
    {
        $total = $tasks->count();
        $completed = $tasks->where('status', 'COMPLETED')->count();
        $partial = $tasks->where('status', 'PARTIALLY COMPLETED')->count();
        $inProgress = $tasks->where('status', 'IN PROGRESS')->count();
        $pending = $tasks->where('status', 'PENDING')->count();
        $blocked = $tasks->where('status', 'BLOCKED')->count();

        $completionPct = $total > 0 ? round(($completed / $total) * 100, 1) : 0.0;

        return [
            'total' => $total,
            'completed' => $completed,
            'partial' => $partial,
            'in_progress' => $inProgress,
            'pending' => $pending,
            'blocked' => $blocked,
            'remaining' => $total - $completed,
            'completion_pct' => $completionPct,
        ];
    }
}
