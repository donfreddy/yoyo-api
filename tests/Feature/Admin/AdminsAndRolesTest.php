<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Permission;
use Database\Seeders\AdminRolePermissionSeeder;
use Illuminate\Support\Facades\Hash;

class AdminsAndRolesTest extends AdminTestCase
{
    /** A custom role holding exactly these permission slugs. */
    private function role(string $name, array $slugs): AdminRole
    {
        $role = AdminRole::create(['name' => $name, 'slug' => AdminRole::uniqueSlug($name)]);
        $role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));

        return $role;
    }

    private function permissionIds(array $slugs): array
    {
        return Permission::whereIn('slug', $slugs)->orderBy('id')->pluck('id')->all();
    }

    private function actingAsRole(AdminRole $role): Admin
    {
        $admin = Admin::create(['admin_role_id' => $role->id, 'name' => 'Hana HR', 'email' => 'hr@test.local', 'password' => 'secret-pass-1', 'is_active' => true]);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function input(AdminRole $role, array $overrides = []): array
    {
        return $overrides + ['name' => 'Omar Ops', 'email' => 'omar@test.local', 'phone' => '', 'admin_role_id' => $role->id,
            'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123', 'is_active' => 1];
    }

    public function test_pages_render(): void
    {
        $this->actingAsAdmin();
        $operations = AdminRole::firstWhere('slug', 'operations');
        $other = $this->admin('operations');

        $this->get(route('admin.admins.index'))->assertOk()->assertSee($other->email);
        $this->get(route('admin.admins.index', ['role' => $operations->id, 'search' => 'Operations']))->assertOk()->assertSee($other->email);
        $this->get(route('admin.admins.create'))->assertOk();
        $this->get(route('admin.admins.edit', $other))->assertOk();
        $this->get(route('admin.roles.index'))->assertOk()->assertSee('Operations')->assertSee('Everything');
        $this->get(route('admin.roles.create'))->assertOk();
        $this->get(route('admin.roles.edit', $operations))->assertOk()->assertSee('Approve');
    }

    public function test_admin_accounts_are_added_edited_and_deleted(): void
    {
        $this->actingAsAdmin();
        $support = AdminRole::firstWhere('slug', 'support');

        $this->post(route('admin.admins.store'), $this->input($support))->assertRedirect(route('admin.admins.index'))->assertSessionHasNoErrors();
        $admin = Admin::firstWhere('email', 'omar@test.local');
        $this->assertTrue(Hash::check('new-pass-123', $admin->password));

        // A blank password keeps the current one.
        $this->put(route('admin.admins.update', $admin), $this->input($support, ['name' => 'Omar O.', 'password' => '', 'password_confirmation' => '', 'is_active' => 0]))
            ->assertSessionHasNoErrors();
        $admin->refresh();
        $this->assertSame(['Omar O.', false], [$admin->name, $admin->is_active]);
        $this->assertTrue(Hash::check('new-pass-123', $admin->password));
        $this->assertDatabaseHas('activity_logs', ['action' => 'updated', 'subject_type' => 'admin', 'subject_id' => $admin->id, 'properties' => json_encode(['changed' => ['name', 'is_active']])]);

        $this->delete(route('admin.admins.destroy', $admin))->assertSessionHas('success');
        $this->assertSoftDeleted($admin);
        // Deleted accounts keep their email.
        $this->post(route('admin.admins.store'), $this->input($support))->assertSessionHasErrors('email');
    }

    public function test_admins_cannot_lock_themselves_out(): void
    {
        $me = $this->actingAsAdmin();
        $support = AdminRole::firstWhere('slug', 'support');

        $this->put(route('admin.admins.update', $me), $this->input($support, ['email' => $me->email, 'password' => '', 'password_confirmation' => '', 'is_active' => 0]))
            ->assertSessionHasNoErrors();
        $this->assertTrue($me->fresh()->isSuperAdmin());
        $this->assertTrue($me->fresh()->is_active);

        $this->delete(route('admin.admins.destroy', $me))->assertSessionHas('error');
        $this->assertNotSoftDeleted($me);
    }

    public function test_admins_only_hand_out_access_they_hold(): void
    {
        $hr = $this->role('HR', ['dashboard.view', 'admins.view', 'admins.create', 'admins.edit', 'admins.delete', 'roles.view', 'roles.edit', 'riders.view']);
        $this->actingAsRole($hr);
        $superAdmin = $this->admin();
        $finance = AdminRole::firstWhere('slug', 'finance');
        $narrow = $this->role('Viewers', ['dashboard.view', 'riders.view']);

        // Assigning roles: only ones within HR's own access.
        $this->get(route('admin.admins.create'))->assertOk()->assertSee('Viewers')->assertDontSee('Super Admin')->assertDontSee('Finance');
        $this->post(route('admin.admins.store'), $this->input(AdminRole::firstWhere('slug', AdminRole::SUPER_ADMIN)))->assertSessionHasErrors('admin_role_id');
        $this->post(route('admin.admins.store'), $this->input($finance))->assertSessionHasErrors('admin_role_id');
        $this->post(route('admin.admins.store'), $this->input($narrow))->assertSessionHasNoErrors();

        // Accounts with more access can't be edited (e.g. to reset their password) or deleted.
        $this->get(route('admin.admins.edit', $superAdmin))->assertForbidden();
        $this->put(route('admin.admins.update', $superAdmin), $this->input($narrow, ['email' => $superAdmin->email]))->assertForbidden();
        $this->delete(route('admin.admins.destroy', $superAdmin))->assertForbidden();
        $this->get(route('admin.admins.index'))->assertDontSee(route('admin.admins.edit', $superAdmin));

        // Roles: never their own, none with more access, and no permission HR lacks.
        $this->get(route('admin.roles.edit', $hr))->assertOk()->assertSee('This is your own role');
        $this->put(route('admin.roles.update', $hr), ['name' => 'HR', 'permissions' => $this->permissionIds(['wallet.adjust'])])->assertForbidden();
        $this->put(route('admin.roles.update', $finance), ['name' => 'Finance', 'permissions' => $this->permissionIds(['riders.view'])])->assertForbidden();
        $this->post(route('admin.roles.store'), ['name' => 'Payouts', 'permissions' => $this->permissionIds(['riders.view', 'withdrawals.approve'])])
            ->assertSessionHasErrors('permissions.1');
        $this->post(route('admin.roles.store'), ['name' => 'Rider desk', 'permissions' => $this->permissionIds(['riders.view'])])->assertSessionHasNoErrors();
        $this->put(route('admin.roles.update', $narrow), ['name' => 'Viewers', 'permissions' => $this->permissionIds(['riders.view'])])->assertSessionHasNoErrors();
    }

    public function test_super_admin_role_is_fixed(): void
    {
        $this->actingAsAdmin();
        $role = AdminRole::firstWhere('slug', AdminRole::SUPER_ADMIN);

        $this->get(route('admin.roles.edit', $role))->assertForbidden();
        $this->put(route('admin.roles.update', $role), ['name' => 'Boss', 'permissions' => $this->permissionIds(['riders.view'])])->assertForbidden();
        $this->delete(route('admin.roles.destroy', $role))->assertForbidden();
    }

    public function test_role_changes_apply_at_once_and_are_logged(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.roles.store'), ['name' => 'Editors', 'description' => 'Content team', 'permissions' => $this->permissionIds(['cms.view', 'cms.edit'])])
            ->assertRedirect(route('admin.roles.index'))->assertSessionHasNoErrors();
        $role = AdminRole::firstWhere('name', 'Editors');
        $this->assertSame(['editors', false], [$role->slug, $role->is_system]);
        $editor = Admin::create(['admin_role_id' => $role->id, 'name' => 'Eve', 'email' => 'eve@test.local', 'password' => 'secret-pass-1', 'is_active' => true]);
        $this->assertTrue($editor->hasPermission('cms.edit'));

        $this->put(route('admin.roles.update', $role), ['name' => 'Editors', 'permissions' => $this->permissionIds(['cms.view', 'languages.view'])])->assertSessionHasNoErrors();

        $editor = $editor->fresh();
        $this->assertFalse($editor->hasPermission('cms.edit')); // cached permissions were flushed
        $this->assertTrue($editor->hasPermission('languages.view'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'updated', 'subject_type' => 'admin_role', 'subject_id' => $role->id,
            'properties' => json_encode(['granted' => ['languages.view'], 'revoked' => ['cms.edit']])]);

        $this->post(route('admin.roles.store'), ['name' => 'Editors', 'permissions' => $this->permissionIds(['cms.view'])])->assertSessionHasErrors('name');
        $this->post(route('admin.roles.store'), ['name' => 'Empty'])->assertSessionHasErrors('permissions');
    }

    public function test_built_in_and_used_roles_are_not_deleted(): void
    {
        $this->actingAsAdmin();
        $used = $this->role('Night shift', ['rides.view']);
        $this->admin('support', ['admin_role_id' => $used->id, 'email' => 'night@test.local'])->delete(); // a deleted account still holds it
        $unused = $this->role('Temp', ['rides.view']);

        $this->delete(route('admin.roles.destroy', AdminRole::firstWhere('slug', 'operations')))->assertSessionHas('error');
        $this->delete(route('admin.roles.destroy', $used))->assertSessionHas('error');
        $this->delete(route('admin.roles.destroy', $unused))->assertSessionHas('success');

        $this->assertModelExists($used);
        $this->assertModelMissing($unused);
    }

    public function test_reseeding_keeps_role_edits_and_grants_new_permissions(): void
    {
        $operations = AdminRole::firstWhere('slug', 'operations');
        $operations->update(['name' => 'Ops team']);
        $operations->permissions()->detach(Permission::firstWhere('slug', 'drivers.approve'));
        Permission::firstWhere('slug', 'reports.view')->delete(); // as if a later version added it

        $this->seed(AdminRolePermissionSeeder::class);

        $operations->flushPermissionCache();
        $this->assertSame('Ops team', $operations->fresh()->name);
        $this->assertFalse($operations->hasPermission('drivers.approve'));
        $this->assertTrue($operations->hasPermission('reports.view'));
    }

    public function test_role_without_the_dashboard_lands_on_its_first_page(): void
    {
        $this->actingAsRole($this->role('Editors', ['cms.view', 'cms.edit']));

        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.cms.pages.index'));
    }

    public function test_other_roles_cannot_open_admins_and_roles(): void
    {
        $this->actingAsAdmin('operations');

        $this->get(route('admin.admins.index'))->assertForbidden();
        $this->get(route('admin.roles.index'))->assertForbidden();
        $this->post(route('admin.roles.store'), ['name' => 'X', 'permissions' => $this->permissionIds(['rides.view'])])->assertForbidden();
    }
}
