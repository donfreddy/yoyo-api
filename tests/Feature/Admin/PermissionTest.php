<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Driver;
use App\Models\User;

/** Role-based access: routes AND the UI respect permissions. */
class PermissionTest extends AdminTestCase
{
    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550002222', 'name' => 'Dee Driver']);
        $this->driver = $user->driver()->create(['approval_status' => 'under_review']);
    }

    public function test_support_can_view_but_not_approve_drivers(): void
    {
        $this->actingAsAdmin('support');

        $this->get(route('admin.drivers.show', $this->driver))->assertOk()->assertDontSee('Approve driver');
        $this->post(route('admin.drivers.approve', $this->driver))->assertForbidden();
        $this->get(route('admin.documents.index'))->assertForbidden();
    }

    public function test_finance_cannot_manage_drivers(): void
    {
        $this->actingAsAdmin('finance');

        $this->get(route('admin.drivers.show', $this->driver))->assertOk(); // drivers.view granted
        $this->get(route('admin.drivers.edit', $this->driver))->assertForbidden();
        $this->put(route('admin.drivers.status', $this->driver), ['status' => 'banned', 'reason' => 'x'])->assertForbidden();
    }

    public function test_sidebar_only_shows_permitted_modules(): void
    {
        $this->actingAsAdmin('finance');

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.riders.index'))
            ->assertDontSee(route('admin.documents.index'));
    }

    public function test_super_admin_sees_everything(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.documents.index'));
        $this->get(route('admin.documents.index'))->assertOk();
    }

    public function test_role_without_dashboard_permission_is_blocked(): void
    {
        $role = AdminRole::create(['name' => 'Nobody', 'slug' => 'nobody']);
        $admin = Admin::create(['admin_role_id' => $role->id, 'name' => 'N', 'email' => 'n@test.local', 'password' => 'x', 'is_active' => true]);
        $this->actingAs($admin, 'admin');

        $this->get(route('admin.dashboard'))->assertForbidden();
    }
}
