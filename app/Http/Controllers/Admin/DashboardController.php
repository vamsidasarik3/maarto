<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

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

        $stats = [
            'total_admins' => AdminUser::count(),
            'active_admins' => AdminUser::active()->count(),
            'inactive_admins' => AdminUser::inactive()->count(),
            'total_roles' => Role::where('guard_name', 'admin')->count(),
            'total_permissions' => Permission::where('guard_name', 'admin')->count(),
            'total_customers' => User::when($since, fn ($q) => $q->where('created_at', '>=', $since))->count(),
            'active_customers' => User::where('status', 'active')->count(),
            'inactive_customers' => User::where('status', 'inactive')->count(),
            'suspended_customers' => User::where('status', 'suspended')->count(),
            'verified_customers' => User::whereNotNull('email_verified_at')->count(),
            'google_customers' => User::where('auth_provider', 'google')->count(),
            'total_products' => Product::count(),
            'active_products' => Product::active()->count(),
            'total_categories' => Category::count(),
            'total_services' => Service::count(),
            'total_orders' => Order::when($since, fn ($q) => $q->where('created_at', '>=', $since))->count(),
            'pending_orders' => Order::where('status', 'pending')->count(),
            'total_bookings' => ServiceBooking::when($since, fn ($q) => $q->where('created_at', '>=', $since))->count(),
            'pending_bookings' => ServiceBooking::where('status', 'pending')->count(),
            'total_revenue' => (float) Order::where('payment_status', 'paid')->sum('total_amount')
                + (float) ServiceBooking::where('status', 'completed')->sum('total_amount'),
            'total_reviews' => Review::count(),
        ];

        $recentBookings = ServiceBooking::with(['user', 'service'])->latest()->limit(5)->get();
        $pendingReviews = Review::with(['user', 'reviewable'])->where('is_approved', false)->latest()->limit(5)->get();

        // Last 6 months labels and real counts
        $months = collect(range(5, 0))->map(fn (int $i) => Carbon::now()->subMonths($i)->startOfMonth());
        $monthLabels = $months->map(fn (Carbon $m) => $m->format('M Y'))->all();

        $adminMonthly = $months->map(function (Carbon $month) {
            return AdminUser::whereBetween('created_at', [
                $month->copy()->startOfMonth(),
                $month->copy()->endOfMonth(),
            ])->count();
        })->all();

        $customerMonthly = $months->map(function (Carbon $month) {
            return User::whereBetween('created_at', [
                $month->copy()->startOfMonth(),
                $month->copy()->endOfMonth(),
            ])->count();
        })->all();

        $activityMonthly = $months->map(function (Carbon $month) {
            return Activity::whereBetween('created_at', [
                $month->copy()->startOfMonth(),
                $month->copy()->endOfMonth(),
            ])->count();
        })->all();

        $recentLogins = Activity::query()
            ->with('causer')
            ->where('log_name', 'auth')
            ->where('event', 'login')
            ->latest()
            ->limit(5)
            ->get();

        $recentAdmins = AdminUser::query()
            ->with('roles')
            ->latest()
            ->limit(5)
            ->get();

        $recentRolePermissionActivities = Activity::query()
            ->with('causer')
            ->whereIn('log_name', ['roles', 'permissions'])
            ->latest()
            ->limit(6)
            ->get();

        $recentActivities = Activity::query()
            ->with('causer')
            ->latest()
            ->limit(8)
            ->get();

        return view('admin.dashboard.index', compact(
            'range',
            'stats',
            'monthLabels',
            'adminMonthly',
            'customerMonthly',
            'activityMonthly',
            'recentLogins',
            'recentAdmins',
            'recentRolePermissionActivities',
            'recentActivities',
            'recentBookings',
            'pendingReviews'
        ));
    }
}
