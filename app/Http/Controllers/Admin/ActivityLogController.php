<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = $this->buildFilteredQuery($request);

        $logs = $query->paginate(20)->withQueryString();
        $admins = AdminUser::withTrashed()->orderBy('name')->get(['id', 'name', 'email']);
        $modules = Activity::query()
            ->select('log_name')
            ->distinct()
            ->whereNotNull('log_name')
            ->orderBy('log_name')
            ->pluck('log_name');

        return view('admin.activity-logs.index', compact('logs', 'admins', 'modules'));
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->buildFilteredQuery($request);
        $filename = 'maarto-activity-logs-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Date/Time', 'Administrator', 'Email', 'Module', 'Event', 'Description', 'IP Address']);

            $query->chunk(200, function ($rows) use ($handle) {
                foreach ($rows as $row) {
                    $properties = $row->properties?->toArray() ?? [];
                    $causer = $row->causer;
                    fputcsv($handle, [
                        $row->id,
                        $row->created_at?->format('Y-m-d H:i:s'),
                        $causer?->name ?? 'System',
                        $causer?->email ?? '-',
                        $row->log_name ?? 'default',
                        $row->event ?? '-',
                        $row->description,
                        $properties['ip_address'] ?? '-',
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildFilteredQuery(Request $request)
    {
        $query = Activity::query()->with(['causer', 'subject'])->latest();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('log_name', 'like', "%{$search}%")
                    ->orWhere('event', 'like', "%{$search}%");
            });
        }

        if ($adminId = $request->input('admin_id')) {
            $query->where('causer_type', AdminUser::class)
                ->where('causer_id', (int) $adminId);
        }

        if ($module = $request->input('module')) {
            $query->where('log_name', $module);
        }

        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        return $query;
    }
}
