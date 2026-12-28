<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Services\Admin\ActivityLogService;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly ActivityLogService $activityLog
    ) {
    }

    public function index(Request $request): View
    {
        $channel = trim((string) $request->query('channel', ''));
        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));

        $query = NotificationLog::query()->with('user:id,name,phone')->latest('id');

        if ($channel !== '') {
            $query->where('channel', $channel);
        }
        if ($status !== '') {
            $query->where('status', $status);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('event_type', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"));
            });
        }

        $logs = $query->paginate(20)->withQueryString();
        $failedCount = NotificationLog::where('status', 'failed')->count();

        return view('admin.notifications.index', compact('logs', 'channel', 'status', 'search', 'failedCount'));
    }

    public function retry(NotificationLog $notificationLog): RedirectResponse
    {
        $ok = $this->dispatcher->retryFailedLog($notificationLog);

        if (! $ok) {
            return back()->with('error', 'Only failed SMS or push notification logs with valid customer targets can be retried.');
        }

        $this->activityLog->log(
            module: 'notifications',
            description: "Retried failed {$notificationLog->channel} notification log #{$notificationLog->id} ({$notificationLog->event_type})",
            subject: $notificationLog,
            properties: ['channel' => $notificationLog->channel, 'event_type' => $notificationLog->event_type],
            event: 'retried'
        );

        return back()->with('success', "Notification #{$notificationLog->id} queued for retry.");
    }

    public function templates(): View
    {
        NotificationTemplate::seedDefaults();
        $templates = NotificationTemplate::query()
            ->orderBy('category')
            ->orderBy('event_type')
            ->orderBy('channel')
            ->get();

        return view('admin.notifications.templates', compact('templates'));
    }

    public function updateTemplate(Request $request, NotificationTemplate $template): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'max:1000'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);

        $template->update([
            'title' => trim($validated['title']),
            'message' => trim($validated['message']),
            'is_enabled' => $request->boolean('is_enabled'),
        ]);

        $this->activityLog->log(
            module: 'notifications',
            description: "Updated notification template {$template->event_type} ({$template->channel})",
            subject: $template,
            properties: ['is_enabled' => $template->is_enabled],
            event: 'template_updated'
        );

        return back()->with('success', "Template {$template->event_type} ({$template->channel}) updated.");
    }
}
