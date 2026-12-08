<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoleRequest;
use App\Models\ActivityLog;
use App\Models\AdminRole;
use App\Models\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin roles and their permissions. Super Admin holds every permission implicitly, so that role is fixed. */
class RoleController extends Controller
{
    /** Every role with its admin and permission counts, built-in roles first. */
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => AdminRole::withCount(['admins', 'permissions'])->orderByDesc('is_system')->orderBy('id')->get(),
            'permissionCount' => Permission::count(),
        ]);
    }

    /** An empty role form; only the permissions the admin holds can be ticked. */
    public function create(Request $request): View
    {
        return $this->form($request, new AdminRole);
    }

    /** Creates the role with a unique slug and its permissions (never more than the admin holds) and logs them. */
    public function store(RoleRequest $request): RedirectResponse
    {
        $role = AdminRole::create($request->roleData() + ['slug' => AdminRole::uniqueSlug($request->input('name'))]);
        $role->permissions()->sync($request->permissionIds());
        $role->flushPermissionCache();
        ActivityLog::record('created', "Created role {$role->name}", $role, ['permissions' => $role->permissionSlugs()]);

        return redirect()->route('admin.roles.index')->with('success', __('Role :name created.', ['name' => $role->name]));
    }

    /** Read-only for admins who may not change this role (see Admin::canEditRole). */
    public function edit(Request $request, AdminRole $role): View
    {
        abort_if($role->isSuperAdmin(), 403);

        return $this->form($request, $role);
    }

    /**
     * Saves the name, description and permissions, logging what was granted and revoked.
     * Refused for Super Admin, the admin's own role and roles with access the admin lacks.
     */
    public function update(RoleRequest $request, AdminRole $role): RedirectResponse
    {
        $before = $role->permissionSlugs();
        $role->update($request->roleData());
        $role->permissions()->sync($request->permissionIds());
        $role->flushPermissionCache();
        $after = $role->permissionSlugs();
        ActivityLog::record('updated', "Updated role {$role->name}", $role, array_filter([
            'granted' => array_values(array_diff($after, $before)),
            'revoked' => array_values(array_diff($before, $after)),
        ]));

        return redirect()->route('admin.roles.index')->with('success', __('Role :name updated.', ['name' => $role->name]));
    }

    /** Deletes a custom role the admin may edit; refuses built-in roles and any role an account still holds, deleted ones included. */
    public function destroy(Request $request, AdminRole $role): RedirectResponse
    {
        abort_unless($request->user()->canEditRole($role), 403);
        if ($role->is_system) {
            return back()->with('error', __('Built-in roles can\'t be deleted.'));
        }
        // Deleted accounts keep their role too, and the database keeps a role while any account has it.
        if ($count = $role->admins()->withTrashed()->count()) {
            return back()->with('error', trans_choice('Move the :count admin with this role to another role first (deleted accounts count too).|Move the :count admins with this role to another role first (deleted accounts count too).', $count));
        }

        $role->delete();
        ActivityLog::record('deleted', "Deleted role {$role->name}", $role);

        return redirect()->route('admin.roles.index')->with('success', __('Role :name deleted.', ['name' => $role->name]));
    }

    /** The role form, permissions grouped by module, with what the admin may grant and whether they may save at all. */
    private function form(Request $request, AdminRole $role): View
    {
        $admin = $request->user();

        return view('admin.roles.form', [
            'role' => $role,
            'modules' => Permission::orderBy('id')->get()->groupBy('module'),
            'granted' => $role->permissions()->pluck('permissions.id')->all(),
            'grantable' => $admin->grantablePermissions(),
            'canEdit' => $role->exists ? $admin->canEditRole($role) : $admin->hasPermission('roles.edit'),
            'isOwnRole' => $role->is($admin->role),
        ]);
    }
}
