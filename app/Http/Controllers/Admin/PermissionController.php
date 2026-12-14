<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PermissionRequest;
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

class PermissionController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(Request $request): View
    {
        $query = Permission::query()->where('guard_name', 'admin')->orderBy('name');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', "%{$search}%");
        }

        $permissions = $query->get();
        $groupedPermissions = $permissions->groupBy(
            fn (Permission $permission) => explode('.', $permission->name)[0] ?? 'general'
        );
        $corePermissions = PermissionSeeder::PERMISSIONS;

        return view('admin.permissions.index', compact('groupedPermissions', 'permissions', 'corePermissions'));
    }

    public function create(): View
    {
        $this->ensureSuperAdmin();

        return view('admin.permissions.create');
    }

    public function store(PermissionRequest $request): RedirectResponse
    {
        $this->ensureSuperAdmin();

        $data = $request->validated();

        $permission = DB::transaction(function () use ($data) {
            $permission = Permission::create([
                'name' => $data['name'],
                'guard_name' => 'admin',
            ]);

            // Ensure Super Admin automatically receives newly created admin permissions
            $superAdminRole = Role::where('name', 'Super Admin')->where('guard_name', 'admin')->first();
            if ($superAdminRole) {
                $superAdminRole->givePermissionTo($permission);
            }

            return $permission;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->activityLog->log(
            module: 'permissions',
            description: "Created permission {$permission->name}",
            subject: $permission,
            properties: ['guard_name' => 'admin'],
            event: 'created'
        );

        return redirect()->route('admin.permissions.index')
            ->with('success', "Permission {$permission->name} created successfully.");
    }

    public function edit(Permission $permission): View
    {
        $this->ensureSuperAdmin();
        $this->ensureAdminGuard($permission);

        $isCore = in_array($permission->name, PermissionSeeder::PERMISSIONS, true);

        return view('admin.permissions.edit', compact('permission', 'isCore'));
    }

    public function update(PermissionRequest $request, Permission $permission): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $this->ensureAdminGuard($permission);

        if (in_array($permission->name, PermissionSeeder::PERMISSIONS, true)) {
            return back()->with('error', 'Core system permissions cannot be renamed.');
        }

        $oldName = $permission->name;
        $data = $request->validated();

        $permission->update(['name' => $data['name']]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->activityLog->log(
            module: 'permissions',
            description: "Renamed permission {$oldName} to {$permission->name}",
            subject: $permission,
            properties: ['old_name' => $oldName, 'new_name' => $permission->name],
            event: 'updated'
        );

        return redirect()->route('admin.permissions.index')
            ->with('success', "Permission updated to {$permission->name}.");
    }

    public function destroy(Permission $permission): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $this->ensureAdminGuard($permission);

        if (in_array($permission->name, PermissionSeeder::PERMISSIONS, true)) {
            return back()->with('error', 'Core system permissions cannot be deleted.');
        }

        $name = $permission->name;
        $permission->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->activityLog->log(
            module: 'permissions',
            description: "Deleted permission {$name}",
            properties: ['name' => $name],
            event: 'deleted'
        );

        return redirect()->route('admin.permissions.index')
            ->with('success', "Permission {$name} deleted successfully.");
    }

    private function ensureAdminGuard(Permission $permission): void
    {
        if ($permission->guard_name !== 'admin') {
            abort(404);
        }
    }

    private function ensureSuperAdmin(): void
    {
        $admin = Auth::guard('admin')->user();
        if (! $admin || ! $admin->isSuperAdmin()) {
            abort(403, 'Only a Super Admin can manage permissions.');
        }
    }
}
