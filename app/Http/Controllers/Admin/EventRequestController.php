<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\EventRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventRequestController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $query = EventRequest::query()->with(['category', 'performers', 'assignedAdmin'])->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('request_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('mobile_number', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        $requests = $query->paginate(15)->withQueryString();

        return view('admin.events.requests.index', compact('requests', 'search', 'status'));
    }

    public function show(EventRequest $eventRequest): View
    {
        $eventRequest->load(['category', 'performers', 'assignedAdmin', 'user']);
        $admins = AdminUser::query()->where('status', 'active')->orderBy('name')->get();
        $googleMapsKey = config('services.google_maps.api_key');

        return view('admin.events.requests.show', compact('eventRequest', 'admins', 'googleMapsKey'));
    }

    public function update(Request $request, EventRequest $eventRequest): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(EventRequest::STATUSES))],
            'assigned_admin_id' => ['nullable', 'integer', 'exists:admin_users,id'],
            'contacted_at' => ['nullable', 'date'],
            'admin_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        if ($validated['status'] !== 'pending' && empty($validated['contacted_at']) && $eventRequest->contacted_at === null) {
            $validated['contacted_at'] = now();
        }

        $oldStatus = (string) $eventRequest->status;
        $eventRequest->update($validated);

        if ($oldStatus !== $validated['status'] && $eventRequest->user_id && $eventRequest->user) {
            app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                $eventRequest->user,
                'event_status_updated',
                [
                    'request_number' => $eventRequest->request_number,
                    'status' => ucwords(str_replace('_', ' ', (string) $validated['status'])),
                ],
                $eventRequest,
                route('events.confirmation', ['requestNumber' => $eventRequest->request_number], false),
                "event:{$eventRequest->id}:status:{$validated['status']}"
            );
        }

        return back()->with('success', "Event request {$eventRequest->request_number} updated.");
    }
}
