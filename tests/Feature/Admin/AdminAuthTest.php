<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminAuthTest extends AdminTestCase
{
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/')->assertRedirect('/admin');
    }

    public function test_login_page_renders(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Sign in');
    }

    public function test_admin_can_log_in_and_out(): void
    {
        $admin = $this->admin();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertNotNull($admin->fresh()->last_login_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'login', 'causer_id' => $admin->id]);

        $this->get('/admin')->assertOk()->assertSee('Dashboard');

        $this->post('/admin/logout')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_wrong_password_is_rejected(): void
    {
        $admin = $this->admin();

        $this->from('/admin/login')->post('/admin/login', ['email' => $admin->email, 'password' => 'nope'])
            ->assertRedirect('/admin/login')->assertSessionHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_inactive_admin_cannot_log_in(): void
    {
        $admin = $this->admin(attributes: ['is_active' => false]);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'secret-pass-1'])->assertSessionHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_deactivated_admin_is_logged_out_mid_session(): void
    {
        $admin = $this->actingAsAdmin();
        $admin->update(['is_active' => false]);

        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_login_is_throttled(): void
    {
        $admin = $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong']);
        }

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'secret-pass-1'])->assertStatus(429);
    }

    public function test_mobile_app_user_cannot_access_admin(): void
    {
        $rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550001111']);
        $this->actingAs($rider); // web guard

        $this->get('/admin')->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_change_own_password(): void
    {
        $admin = $this->actingAsAdmin();

        $this->put('/admin/profile/password', ['current_password' => 'wrong', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertSessionHasErrorsIn('password', 'current_password');

        $this->put('/admin/profile/password', ['current_password' => 'secret-pass-1', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertSessionHas('success');
        $this->assertTrue(Hash::check('newpass123', $admin->fresh()->password));
    }
}
