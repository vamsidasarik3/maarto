<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminUserRequest;
use App\Http\Requests\Admin\UpdateAdminUserRequest;
use App\Models\AdminUser;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AdminUserController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(Request $request): View
    {
        $query = AdminUser::query()->with('roles');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            if (in_array($status, ['active', 'inactive'], true)) {
                $query->where('status', $status);
            }
        }

        if ($role = $request->input('role')) {
            $query->whereHas('roles', function ($q) use ($role) {
                $q->where('name', $role)->where('guard_name', 'admin');
            });
        }

        $allowedSorts = ['id', 'name', 'email', 'status', 'last_login_at', 'created_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true) ? $request->input('sort_by') : 'created_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir);

        $perPage = (int) $request->input('per_page', 15);
        $perPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $admins = $query->paginate($perPage)->withQueryString();
        $roles = Role::where('guard_name', 'admin')->orderBy('name')->get();

        return view('admin.users.index', compact('admins', 'roles', 'sortBy', 'sortDir'));
    }

    public function create(): View
    {
        $currentAdmin = Auth::guard('admin')->user();
        $roles = $this->availableRolesFor($currentAdmin);

        return view('admin.users.create', compact('roles'));
    }

    public function store(StoreAdminUserRequest $request): RedirectResponse
    {
        $currentAdmin = Auth::guard('admin')->user();
        $data = $request->validated();
        $requestedRoles = $data['roles'] ?? [];

        if (in_array('Super Admin', $requestedRoles, true) && ! $currentAdmin->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can assign the Super Admin role.');
        }

        $this->ensureCanAssignRoles($currentAdmin, $requestedRoles);

        $admin = DB::transaction(function () use ($request, $data, $requestedRoles) {
            $profileImagePath = null;
            if ($request->hasFile('profile_image')) {
                $profileImagePath = $request->file('profile_image')->store('admin-profiles', 'public');
            }

            $admin = AdminUser::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'profile_image' => $profileImagePath,
                'status' => $data['status'],
                'email_verified_at' => now(),
            ]);

            if (! empty($requestedRoles)) {
                $admin->syncRoles($requestedRoles);
            }

            return $admin;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->activityLog->log(
            module: 'admin_users',
            description: "Created administrator {$admin->name}",
            subject: $admin,
            properties: [
                'email' => $admin->email,
                'status' => $admin->status,
                'roles' => $requestedRoles,
            ],
            event: 'created'
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Administrator {$admin->name} created successfully.");
    }

    public function show(AdminUser $user): View
    {
        $user->load(['roles.permissions', 'permissions']);

        $rolePermissions = $user->getPermissionsViaRoles()->sortBy('name')->values();
        $directPermissions = $user->getDirectPermissions()->sortBy('name')->values();
        $effectivePermissions = $user->getAllPermissions()->sortBy('name')->values();

        $recentActivities = Activity::query()
            ->where(function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('causer_type', AdminUser::class)->where('causer_id', $user->id);
                })->orWhere(function ($sub) use ($user) {
                    $sub->where('subject_type', AdminUser::class)->where('subject_id', $user->id);
                });
            })
            ->latest()
            ->limit(15)
            ->get();

        $groupedAllPermissions = Permission::where('guard_name', 'admin')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Permission $p) => explode('.', $p->name)[0] ?? 'general');

        return view('admin.users.show', compact(
            'user',
            'rolePermissions',
            'directPermissions',
            'effectivePermissions',
            'recentActivities',
            'groupedAllPermissions'
        ));
    }

    public function edit(AdminUser $user): View
    {
        $currentAdmin = Auth::guard('admin')->user();

        if ($user->isSuperAdmin() && ! $currentAdmin->isSuperAdmin()) {
            abort(403, 'You are not authorized to modify a Super Admin account.');
        }

        $user->load(['roles', 'permissions']);
        $roles = $this->availableRolesFor($currentAdmin);

        return view('admin.users.edit', compact('user', 'roles'));
    }

    public function update(UpdateAdminUserRequest $request, AdminUser $user): RedirectResponse
    {
        $currentAdmin = Auth::guard('admin')->user();

        if ($user->isSuperAdmin() && ! $currentAdmin->isSuperAdmin()) {
            abort(403, 'You are not authorized to modify a Super Admin account.');
        }

        $data = $request->validated();
        $requestedRoles = $data['roles'] ?? [];

        if (in_array('Super Admin', $requestedRoles, true) && ! $currentAdmin->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can assign the Super Admin role.');
        }

        $this->ensureCanAssignRoles($currentAdmin, $requestedRoles);

        if ($user->id === $currentAdmin->id && $data['status'] === 'inactive') {
            return back()->withInput()->with('error', 'You cannot deactivate your own account.');
        }

        $isCurrentlySuperAdmin = $user->isSuperAdmin();
        $willRemainSuperAdmin = in_array('Super Admin', $requestedRoles, true);

        if ($isCurrentlySuperAdmin && (! $willRemainSuperAdmin || $data['status'] === 'inactive')) {
            if (AdminUser::activeSuperAdminCount($user->id) === 0) {
                return back()->withInput()->with('error', 'Cannot deactivate or remove the Super Admin role from the last active Super Admin.');
            }
        }

        $oldRoles = $user->roles->pluck('name')->all();
        $oldStatus = $user->status;

        DB::transaction(function () use ($request, $user, $data, $requestedRoles, $currentAdmin) {
            if ($request->hasFile('profile_image')) {
                if ($user->profile_image && Storage::disk('public')->exists($user->profile_image)) {
                    Storage::disk('public')->delete($user->profile_image);
                }
                $user->profile_image = $request->file('profile_image')->store('admin-profiles', 'public');
            }

            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->phone = $data['phone'] ?? null;
            $user->status = $data['status'];
            $user->save();

            if ($currentAdmin->can('roles.assign') || $currentAdmin->isSuperAdmin()) {
                $user->syncRoles($requestedRoles);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->activityLog->log(
            module: 'admin_users',
            description: "Updated administrator {$user->name}",
            subject: $user,
            properties: [
                'email' => $user->email,
                'old_status' => $oldStatus,
                'new_status' => $user->status,
                'old_roles' => $oldRoles,
                'new_roles' => $requestedRoles,
            ],
            event: 'updated'
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Administrator {$user->name} updated successfully.");
    }

    public function updateStatus(Request $request, AdminUser $user): RedirectResponse
    {
        $currentAdmin = Auth::guard('admin')->user();

        if (! $currentAdmin->can('admin_users.update_status')) {
            abort(403);
        }

        if ($user->isSuperAdmin() && ! $currentAdmin->isSuperAdmin()) {
            abort(403, 'You are not authorized to change the status of a Super Admin account.');
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        if ($user->id === $currentAdmin->id && $validated['status'] === 'inactive') {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        if ($validated['status'] === 'inactive' && $user->isSuperAdmin() && AdminUser::activeSuperAdminCount($user->id) === 0) {
            return back()->with('error', 'Cannot deactivate the last active Super Admin.');
        }

        $oldStatus = $user->status;
        $user->update(['status' => $validated['status']]);

        $this->activityLog->log(
            module: 'admin_users',
            description: "Changed status of {$user->name} from {$oldStatus} to {$validated['status']}",
            subject: $user,
            properties: [
                'old_status' => $oldStatus,
                'new_status' => $validated['status'],
            ],
            event: 'status_updated'
        );

        return back()->with('success', "Account status for {$user->name} updated to " . ucfirst($validated['status']) . '.');
    }

    public function resetPassword(Request $request, AdminUser $user): RedirectResponse
    {
        $currentAdmin = Auth::guard('admin')->user();

        if (! $currentAdmin->can('admin_users.reset_password')) {
            abort(403);
        }

        if ($user->isSuperAdmin() && ! $currentAdmin->isSuperAdmin()) {
            abort(403, 'You are not authorized to reset the password of a Super Admin account.');
        }

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        $this->activityLog->log(
            module: 'admin_users',
            description: "Reset password for administrator {$user->name}",
            subject: $user,
            properties: ['email' => $user->email],
            event: 'password_reset'
        );

        return back()->with('success', "Password for {$user->name} has been updated.");
    }

    public function syncDirectPermissions(Request $request, AdminUser $user): RedirectResponse
    {
        $currentAdmin = Auth::guard('admin')->user();

        if (! $currentAdmin->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can manage direct administrator permissions.');
        }

        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'admin')],
        ]);

        $permissions = $validated['permissions'] ?? [];
        $oldDirect = $user->getDirectPermissions()->pluck('name')->all();

        DB::transaction(function () use ($user, $permissions) {
            $user->syncPermissions($permissions);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->activityLog->log(
            module: 'permissions',
            description: "Updated direct permissions for {$user->name}",
            subject: $user,
            properties: [
                'old_direct_permissions' => $oldDirect,
                'new_direct_permissions' => $permissions,
            ],
            event: 'direct_permissions_updated'
        );

        return back()->with('success', "Direct permissions for {$user->name} updated successfully.");
    }

    public function destroy(AdminUser $user): RedirectResponse
    {
        $currentAdmin = Auth::guard('admin')->user();

        if (! $currentAdmin->can('admin_users.delete')) {
            abort(403);
        }

        if ($user->id === $currentAdmin->id) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->isSuperAdmin() && ! $currentAdmin->isSuperAdmin()) {
            abort(403, 'You are not authorized to delete a Super Admin account.');
        }

        if ($user->isSuperAdmin() && AdminUser::activeSuperAdminCount($user->id) === 0) {
            return back()->with('error', 'Cannot delete the last active Super Admin.');
        }

        $name = $user->name;
        $email = $user->email;

        DB::transaction(function () use ($user) {
            $user->delete();
        });

        $this->activityLog->log(
            module: 'admin_users',
            description: "Deleted administrator {$name}",
            subject: $user,
            properties: ['email' => $email],
            event: 'deleted'
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Administrator {$name} deleted successfully.");
    }

    private function availableRolesFor(AdminUser $currentAdmin)
    {
        $query = Role::where('guard_name', 'admin')->orderBy('name');

        if (! $currentAdmin->isSuperAdmin()) {
            $query->where('name', '!=', 'Super Admin');
        }

        return $query->get();
    }

    private function ensureCanAssignRoles(AdminUser $currentAdmin, array $roleNames): void
    {
        if ($currentAdmin->isSuperAdmin() || empty($roleNames)) {
            return;
        }

        $roles = Role::with('permissions')
            ->where('guard_name', 'admin')
            ->whereIn('name', $roleNames)
            ->get();

        foreach ($roles as $role) {
            foreach ($role->permissions as $permission) {
                if (! $currentAdmin->can($permission->name)) {
                    abort(403, "You are not authorized to assign the role '{$role->name}'.");
                }
            }
        }
    }
}
