<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $customer->ensureReferralCode();

        $totalOrders = $customer->orders()->count();
        $activeBookings = $customer->bookings()
            ->whereIn('status', ['pending', 'confirmed', 'technician_assigned', 'in_progress'])
            ->count();
        $pendingEvents = $customer->eventRequests()
            ->whereIn('status', ['pending', 'contacted', 'discussion_in_progress', 'quotation_shared', 'awaiting_confirmation'])
            ->count();
        $walletBalance = $customer->walletBalance();
        $creditedReferralEarnings = (float) \App\Models\ReferralCommission::where('beneficiary_user_id', $customer->id)
            ->where('status', 'credited')
            ->sum('commission_amount');
        $legacyReferralEarnings = (float) $customer->referrals()
            ->where('status', 'completed')
            ->sum('reward_amount');
        $referralEarnings = $creditedReferralEarnings > 0 ? $creditedReferralEarnings : $legacyReferralEarnings;
        $unreadNotificationsCount = $customer->unreadNotifications()->count();
        $addressesCount = $customer->addresses()->count();

        $recentOrders = $customer->orders()->with('items')->limit(4)->get();
        $upcomingBookings = $customer->bookings()
            ->with(['service', 'address'])
            ->whereIn('status', ['pending', 'confirmed', 'technician_assigned', 'in_progress'])
            ->orderBy('scheduled_date')
            ->limit(4)
            ->get();
        $recentNotifications = $customer->notifications()->limit(5)->get();

        return view('customer.dashboard', compact(
            'customer',
            'totalOrders',
            'activeBookings',
            'pendingEvents',
            'walletBalance',
            'referralEarnings',
            'unreadNotificationsCount',
            'addressesCount',
            'recentOrders',
            'upcomingBookings',
            'recentNotifications'
        ));
    }
}
