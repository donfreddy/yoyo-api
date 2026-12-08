<?php

namespace Tests\Feature\Admin;

use App\Enums\RideStatus;
use App\Models\Ride;
use App\Models\User;
use App\Models\VehicleType;

class RiderManagementTest extends AdminTestCase
{
    private User $rider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rider = User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550003333', 'name' => 'Rita Rider', 'email' => 'rita@example.com']);
    }

    public function test_index_search_and_show(): void
    {
        $this->actingAsAdmin();
        User::create(['user_type' => 'rider', 'country_code' => '+1', 'phone' => '5550004444', 'name' => 'Other Person']);

        $this->get(route('admin.riders.index', ['search' => 'Rita']))->assertOk()->assertSee('Rita Rider')->assertDontSee('Other Person');
        $this->get(route('admin.riders.index', ['search' => '0003333']))->assertOk()->assertSee('Rita Rider');
        $this->get(route('admin.riders.show', $this->rider))->assertOk()->assertSee('rita@example.com');
    }

    public function test_driver_account_is_not_reachable_via_rider_routes(): void
    {
        $this->actingAsAdmin();
        $driver = User::create(['user_type' => 'driver', 'country_code' => '+1', 'phone' => '5550005555']);

        $this->get(route('admin.riders.show', $driver->id))->assertNotFound();
    }

    public function test_update_rider_details(): void
    {
        $this->actingAsAdmin();

        $this->put(route('admin.riders.update', $this->rider), [
            'name' => 'Rita R.', 'email' => 'rita.r@example.com', 'country_code' => '+1', 'phone' => '555 000 3333', 'language' => 'en', 'address' => '9 Oak St',
        ])->assertRedirect(route('admin.riders.show', $this->rider));

        $this->assertSame('Rita R.', $this->rider->fresh()->name);
        $this->assertSame('5550003333', $this->rider->fresh()->phone);
        $this->assertSame('9 Oak St', $this->rider->fresh()->address);
    }

    public function test_suspending_revokes_tokens_and_blocks_api(): void
    {
        $this->actingAsAdmin();
        $token = $this->rider->createToken('app')->plainTextToken;

        $this->put(route('admin.riders.status', $this->rider), ['status' => 'suspended'])->assertSessionHasErrors('reason');
        $this->put(route('admin.riders.status', $this->rider), ['status' => 'suspended', 'reason' => 'Payment fraud'])->assertSessionHas('success');

        $this->assertSame('suspended', $this->rider->fresh()->status->value);
        $this->assertSame(0, $this->rider->tokens()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'status_changed', 'subject_id' => $this->rider->id]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_cannot_suspend_rider_during_active_ride(): void
    {
        $this->actingAsAdmin();
        $type = VehicleType::create(['name' => 'Eco', 'slug' => 'eco', 'service_types' => ['ride']]);
        Ride::create(['rider_id' => $this->rider->id, 'vehicle_type_id' => $type->id, 'status' => RideStatus::Started,
            'pickup_address' => 'A', 'pickup_lat' => 1, 'pickup_lng' => 1, 'currency' => 'USD']);

        $this->put(route('admin.riders.status', $this->rider), ['status' => 'banned', 'reason' => 'Abuse'])->assertSessionHas('error');
        $this->assertSame('active', $this->rider->fresh()->status->value);
    }

    public function test_delete_rider_logs_admin_as_causer(): void
    {
        $admin = $this->actingAsAdmin();

        $this->delete(route('admin.riders.destroy', $this->rider))->assertRedirect(route('admin.riders.index'));

        $this->assertSoftDeleted($this->rider);
        $this->assertDatabaseHas('activity_logs', ['action' => 'account_deleted', 'causer_type' => 'admin', 'causer_id' => $admin->id]);
        $this->get(route('admin.riders.show', $this->rider))->assertOk(); // still viewable for history
    }

    public function test_profile_lists_admin_actions_with_their_admin(): void
    {
        $admin = $this->actingAsAdmin();
        $this->put(route('admin.riders.status', $this->rider), ['status' => 'suspended', 'reason' => 'Payment fraud'])->assertSessionHas('success');
        $this->put(route('admin.riders.status', $this->rider), ['status' => 'active', 'reason' => 'Cleared after review'])->assertSessionHas('success');

        $this->get(route('admin.riders.show', $this->rider))->assertOk()->assertSee('Cleared after review')->assertSee($admin->name);
    }

    public function test_dashboard_renders_with_data(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Rides – last 14 days', false);
    }
}
