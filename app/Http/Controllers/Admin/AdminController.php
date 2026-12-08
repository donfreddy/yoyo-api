<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminRequest;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\AdminRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/**
 * Admin panel accounts. An admin manages only accounts whose role they could grant (Admin::canGrant)
 * and never their own role, status or account, so the signed-in Super Admin always remains.
 */
class AdminController extends Controller
{
    /** Admin accounts by name with their role, filtered by role or a name, email or phone search. */
    public function index(Request $request): View
    {
        return view('admin.admins.index', [
            'admins' => Admin::with('role')
                ->when($request->filled('role'), fn ($query) => $query->where('admin_role_id', $request->integer('role')))
                ->when($request->filled('search'), function ($query) use ($request) {
                    $term = '%'.trim($request->string('search')).'%';
                    $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
                })
                ->orderBy('name')
                ->paginate((int) setting('admin.per_page'))->withQueryString(),
            'roles' => AdminRole::orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    /** Blank form for a new admin, switched on (active) by default. */
    public function create(Request $request): View
    {
        return $this->form($request, new Admin(['is_active' => true]));
    }

    /** Creates the account and logs it; the role must be one the signed-in admin may grant (AdminRequest). */
    public function store(AdminRequest $request): RedirectResponse
    {
        $admin = Admin::create($request->adminData());
        ActivityLog::record('created', "Added admin {$admin->email}", $admin);

        return redirect()->route('admin.admins.index')->with('success', __('Admin :name added.', ['name' => $admin->name]));
    }

    /** Edit form; 403 when the account's role is beyond what the signed-in admin may grant. */
    public function edit(Request $request, Admin $admin): View
    {
        abort_unless($request->user()->canGrant($admin->role), 403);

        return $this->form($request, $admin);
    }

    /** Saves the account and logs the changed fields. A blank password keeps the old one; no one can change their own role or status. */
    public function update(AdminRequest $request, Admin $admin): RedirectResponse
    {
        $admin->update($request->adminData());
        ActivityLog::record('updated', "Updated admin {$admin->email}", $admin, ['changed' => array_keys(Arr::except($admin->getChanges(), 'updated_at'))]);

        return redirect()->route('admin.admins.index')->with('success', __('Admin :name updated.', ['name' => $admin->name]));
    }

    /** Soft delete: the admin's name stays on the activity log and the records they handled. */
    public function destroy(Request $request, Admin $admin): RedirectResponse
    {
        abort_unless($request->user()->canGrant($admin->role), 403);
        if ($admin->is($request->user())) {
            return back()->with('error', __('You can\'t delete your own account.'));
        }

        $admin->delete();
        ActivityLog::record('deleted', "Deleted admin {$admin->email}", $admin);

        return redirect()->route('admin.admins.index')->with('success', __('Admin :name deleted.', ['name' => $admin->name]));
    }

    /** Shared create / edit form offering only grantable roles; on the admin's own account, role and status are locked. */
    private function form(Request $request, Admin $admin): View
    {
        return view('admin.admins.form', [
            'admin' => $admin,
            'roles' => AdminRole::grantableBy($request->user())->pluck('name', 'id')->all(),
            'isSelf' => $admin->is($request->user()),
        ]);
    }
}
