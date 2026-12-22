<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $category = (string) $request->query('category', 'all');
        $onlyUnread = $request->boolean('unread');

        $query = $customer->notifications();
        if ($onlyUnread) {
            $query->whereNull('read_at');
        }
        if ($category !== '' && $category !== 'all') {
            $query->where('data->category', $category);
        }

        $notifications = $query->paginate(12)->withQueryString();
        $unreadCount = $customer->unreadNotifications()->count();

        return view('customer.notifications', compact('customer', 'notifications', 'unreadCount', 'category', 'onlyUnread'));
    }

    public function markRead(Request $request, string $id): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $notification = $customer->notifications()->where('id', $id)->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $customer->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }
}
