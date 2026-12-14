<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoleRequest;
use App\Models\AdminUser;
use App\Services\Admin\ActivityLogService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(Request $request): View
    {
        $query = Role::query()
            ->where('guard_name', 'admin')
            ->withCount('permissions');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', "%{$search}%");
        }

        $roles = $query->orderBy('name')->paginate(15)->withQueryString();

        // Count assigned administrators per role without cross-guard issues
        $roleAdminCounts = DB::table(config('permission.table_names.model_has_roles', 'model_has_roles'))
            ->select('role_id', DB::raw('COUNT(*) as total'))
            ->where('model_type', AdminUser::class)
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        $protectedRoles = PermissionSeeder::PROTECTED_ROLES;

        return view('admin.roles.index', compact('roles', 'roleAdminCounts', 'protectedRoles'));
    }

    public function create(): View
    {
        $groupedPermissions = $this->groupedPermissions();

        return view('admin.roles.create', compact('groupedPermissions'));
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $currentAdmin = Auth::guard('admin')->user();
        $data = $request->validated();
        $permissions = $data['permissions'] ?? [];

        $this->ensureCanAssignPermissions($currentAdmin, $permissions);

        $role = DB::transaction(function () use ($data, $permissions) {
            $role = Role::create([
                'name' => $data['name'],
                'guard_name' => 'admin',
            ]);

            if (! empty($permissions)) {
                $role->syncPermissions($permissions);
            }

            return $role;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->activityLog->log(
            module: 'roles',
            description: "Created role {$role->name}",
            subject: $role,
            properties: ['permissions' => $permissions],
            event: 'created'
        );

        return redirect()->route('admin.roles.index')
            ->with('success', "Role {$role->name} created successfully.");
    }

    public function edit(Role $role): View
    {
        $this->ensureAdminGuard($role);

        $currentAdmin = Auth::guard('admin')->user();
        if ($role->name === 'Super Admin' && ! $currentAdmin->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can modify the Super Admin role.');
        }

        $groupedPermissions = $this->groupedPermissions();
        $rolePermissions = $role->permissions()->pluck('name')->all();
        $isProtected = in_array($role->name, PermissionSeeder::PROTECTED_ROLES, true);

        return view('admin.roles.edit', compact('role', 'groupedPermissions', 'rolePermissions', 'isProtected'));
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        $this->ensureAdminGuard($role);

        $currentAdmin = Auth::guard('admin')->user();
        if ($role->name === 'Super Admin' && ! $currentAdmin->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can modify the Super Admin role.');
        }

        $data = $request->validated();
        $permissions = $data['permissions'] ?? [];
        $isProtected = in_array($role->name, PermissionSeeder::PROTECTED_ROLES, true);

        $this->ensureCanAssignPermissions($currentAdmin, $permissions);

        if ($isProtected && $data['name'] !== $role->name) {
            return back()->withInput()->with('error', 'System role names cannot be renamed.');
        }

        $oldPermissions = $role->permissions()->pluck('name')->all();

        DB::transaction(function () use ($role, $data, $permissions, $isProtected) {
            if (! $isProtected) {
                $role->update(['name' => $data['name']]);
            }

            // Super Admin must always retain full permissions
            if ($role->name === 'Super Admin') {
                $allAdminPermissions = Permission::where('guard_name', 'admin')->pluck('name')->all();
                $role->syncPermissions($allAdminPermissions);
            } else {
                $role->syncPermissions($permissions);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->activityLog->log(
            module: 'roles',
            description: "Updated role {$role->name}",
            subject: $role,
            properties: [
                'old_permissions' => $oldPermissions,
                'new_permissions' => $role->permissions()->pluck('name')->all(),
            ],
            event: 'updated'
        );

        return redirect()->route('admin.roles.index')
            ->with('success', "Role {$role->name} updated successfully.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->ensureAdminGuard($role);

        if (in_array($role->name, PermissionSeeder::PROTECTED_ROLES, true)) {
            return back()->with('error', "The protected system role '{$role->name}' cannot be deleted.");
        }

        $assignedCount = DB::table(config('permission.table_names.model_has_roles', 'model_has_roles'))
            ->where('role_id', $role->id)
            ->count();

        if ($assignedCount > 0) {
            return back()->with('error', "Cannot delete '{$role->name}' because it is assigned to {$assignedCount} administrator(s).");
        }

        $name = $role->name;

        DB::transaction(function () use ($role) {
            $role->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->activityLog->log(
            module: 'roles',
            description: "Deleted role {$name}",
            properties: ['role_name' => $name],
            event: 'deleted'
        );

        return redirect()->route('admin.roles.index')
            ->with('success', "Role {$name} deleted successfully.");
    }

    private function groupedPermissions()
    {
        return Permission::where('guard_name', 'admin')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Permission $permission) => explode('.', $permission->name)[0] ?? 'general');
    }

    private function ensureAdminGuard(Role $role): void
    {
        if ($role->guard_name !== 'admin') {
            abort(404);
        }
    }

    private function ensureCanAssignPermissions(AdminUser $currentAdmin, array $requestedPermissions): void
    {
        if ($currentAdmin->isSuperAdmin() || empty($requestedPermissions)) {
            return;
        }

        foreach ($requestedPermissions as $permissionName) {
            if (! $currentAdmin->can($permissionName)) {
                abort(403, "You are not authorized to assign the permission '{$permissionName}'.");
            }
        }
    }
}
