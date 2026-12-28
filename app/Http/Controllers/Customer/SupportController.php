<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SupportController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $tickets = $customer->supportTickets()
            ->withCount([
                'replies',
                'replies as unread_admin_replies_count' => fn ($q) => $q->where('sender_type', 'admin')->whereNull('read_at'),
            ])
            ->latest('updated_at')
            ->paginate(8);

        return view('customer.support.index', compact('customer', 'tickets'));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');

        $validated = $request->validate([
            'category' => ['required', 'in:booking,order,wallet,referral,account,general'],
            'priority' => ['required', 'in:low,normal,high'],
            'subject' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $ticket = DB::transaction(function () use ($customer, $validated) {
            $ticket = SupportTicket::create([
                'ticket_number' => 'MRT-TKT-' . strtoupper(Str::random(6)),
                'user_id' => $customer->id,
                'category' => $validated['category'],
                'priority' => $validated['priority'],
                'subject' => $validated['subject'],
                'message' => $validated['message'],
                'status' => 'open',
            ]);

            SupportTicketReply::create([
                'support_ticket_id' => $ticket->id,
                'user_id' => $customer->id,
                'sender_type' => 'customer',
                'message' => $validated['message'],
            ]);

            return $ticket;
        });

        return redirect()->route('support.show', $ticket)
            ->with('success', "Support ticket {$ticket->ticket_number} created. Our team will respond shortly.");
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        abort_if($ticket->user_id !== $customer->id, 403, 'You do not have permission to view this support ticket.');

        $ticket->load('replies');
        $ticket->replies()
            ->where('sender_type', 'admin')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return view('customer.support.show', compact('customer', 'ticket'));
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        abort_if($ticket->user_id !== $customer->id, 403, 'You do not have permission to reply to this support ticket.');

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($customer, $ticket, $validated) {
            SupportTicketReply::create([
                'support_ticket_id' => $ticket->id,
                'user_id' => $customer->id,
                'sender_type' => 'customer',
                'message' => $validated['message'],
            ]);

            if ($ticket->status === 'closed' || $ticket->status === 'resolved') {
                $ticket->update(['status' => 'open']);
            }
        });

        return back()->with('success', 'Your reply has been sent.');
    }
}
