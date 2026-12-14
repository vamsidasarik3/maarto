<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'total_admins' => AdminUser::count(),
            'active_admins' => AdminUser::active()->count(),
            'inactive_admins' => AdminUser::inactive()->count(),
            'total_roles' => Role::where('guard_name', 'admin')->count(),
            'total_permissions' => Permission::where('guard_name', 'admin')->count(),
            'total_customers' => User::count(),
            'active_customers' => User::where('status', 'active')->count(),
            'inactive_customers' => User::where('status', 'inactive')->count(),
            'suspended_customers' => User::where('status', 'suspended')->count(),
            'verified_customers' => User::whereNotNull('email_verified_at')->count(),
            'google_customers' => User::where('auth_provider', 'google')->count(),
        ];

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
            'stats',
            'monthLabels',
            'adminMonthly',
            'customerMonthly',
            'activityMonthly',
            'recentLogins',
            'recentAdmins',
            'recentRolePermissionActivities',
            'recentActivities'
        ));
    }
}
