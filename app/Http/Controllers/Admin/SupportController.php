<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Services\Admin\ActivityLogService;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupportController extends Controller
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly ActivityLogService $activityLog
    ) {
    }

    public function index(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $category = trim((string) $request->query('category', ''));
        $search = trim((string) $request->query('search', ''));

        $query = SupportTicket::query()
            ->with('user:id,name,phone')
            ->withCount([
                'replies',
                'replies as unread_customer_replies_count' => fn ($q) => $q->where('sender_type', 'customer')->whereNull('read_at'),
            ])
            ->latest('updated_at');

        if ($status !== '') {
            $query->where('status', $status);
        }
        if ($priority !== '') {
            $query->where('priority', $priority);
        }
        if ($category !== '') {
            $query->where('category', $category);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"));
            });
        }

        $tickets = $query->paginate(15)->withQueryString();

        return view('admin.support.index', compact('tickets', 'status', 'priority', 'category', 'search'));
    }

    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['user', 'replies.adminUser']);
        $ticket->replies()
            ->where('sender_type', 'customer')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return view('admin.support.show', compact('ticket'));
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'status' => ['nullable', Rule::in(SupportTicket::STATUSES)],
        ]);

        $adminId = auth('admin')->id();

        $reply = DB::transaction(function () use ($ticket, $validated, $adminId) {
            $created = SupportTicketReply::create([
                'support_ticket_id' => $ticket->id,
                'admin_user_id' => $adminId,
                'sender_type' => 'admin',
                'message' => trim($validated['message']),
            ]);

            $newStatus = ! empty($validated['status'])
                ? (string) $validated['status']
                : ($ticket->status === 'open' ? 'in_progress' : $ticket->status);

            $ticket->update(['status' => $newStatus]);

            return $created;
        });

        $this->activityLog->log(
            module: 'support',
            description: "Replied to ticket {$ticket->ticket_number}",
            subject: $ticket,
            properties: ['status' => $ticket->status],
            event: 'replied'
        );

        if ($ticket->user_id && $ticket->user) {
            $this->dispatcher->dispatch(
                $ticket->user,
                'support_ticket_updated',
                [
                    'ticket_number' => $ticket->ticket_number,
                    'status' => 'New Reply from Support',
                ],
                $ticket,
                route('support.show', $ticket, false),
                "ticket:{$ticket->id}:reply:{$reply->id}"
            );
        }

        return back()->with('success', "Reply sent on ticket {$ticket->ticket_number}.");
    }

    public function updateStatus(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(SupportTicket::STATUSES)],
        ]);

        $old = (string) $ticket->status;
        $ticket->update(['status' => $validated['status']]);

        $this->activityLog->log(
            module: 'support',
            description: "Updated ticket {$ticket->ticket_number} ({$old} -> {$validated['status']})",
            subject: $ticket,
            properties: ['from' => $old, 'to' => $validated['status']],
            event: 'status_updated'
        );

        if ($old !== $validated['status'] && $ticket->user_id && $ticket->user) {
            $label = ucwords(str_replace('_', ' ', (string) $validated['status']));
            $this->dispatcher->dispatch(
                $ticket->user,
                'support_ticket_updated',
                [
                    'ticket_number' => $ticket->ticket_number,
                    'status' => $label,
                ],
                $ticket,
                route('support.show', $ticket, false),
                "ticket:{$ticket->id}:status:{$validated['status']}"
            );
        }

        return back()->with('success', "Ticket {$ticket->ticket_number} status updated.");
    }
}
