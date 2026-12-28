<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ServiceBooking;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $range = $request->input('range', 'all');
        $since = match ($range) {
            '7d' => Carbon::now()->subDays(7),
            '30d' => Carbon::now()->subDays(30),
            '90d' => Carbon::now()->subDays(90),
            default => null,
        };

        $newUsers = User::when($since, fn ($q) => $q->where('created_at', '>=', $since))->count();

        $totalRevenue = (float) Order::where('payment_status', 'paid')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->sum('total_amount')
            + (float) ServiceBooking::where('status', 'completed')
                ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
                ->sum('total_amount');

        $recentActivities = Activity::query()
            ->with('causer')
            ->latest()
            ->limit(10)
            ->get();

        return view('admin.dashboard.index', compact(
            'range',
            'newUsers',
            'totalRevenue',
            'recentActivities'
        ));
    }
}
