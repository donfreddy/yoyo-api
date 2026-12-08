<?php

namespace Tests\Feature\Ride;

use App\Enums\RideStatus;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Ride;
use App\Models\User;
use App\Models\ZoneFare;
use Database\Seeders\AdminRolePermissionSeeder;

class AdminRideToolsTest extends RideTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(AdminRolePermissionSeeder::class);
    }

    private function admin(string $role = AdminRole::SUPER_ADMIN): Admin
    {
        $admin = Admin::create([
            'admin_role_id' => AdminRole::where('slug', $role)->value('id'), 'name' => ucfirst($role), 'email' => $role.'@test.local',
            'password' => 'secret-pass-1', 'is_active' => true,
        ]);
        $this->actingAs($admin->fresh(), 'admin');

        return $admin;
    }

    private function booking(array $overrides = []): array
    {
        return $overrides + [
            'country_code' => '+1', 'phone' => '5550000001', 'pickup_lat' => self::PICKUP['lat'], 'pickup_lng' => self::PICKUP['lng'], 'pickup_address' => 'Times Square',
            'drop_lat' => self::DROP['lat'], 'drop_lng' => self::DROP['lng'], 'drop_address' => 'Wall St', 'vehicle_type_id' => $this->economy->id,
            'ride_type' => 'instant', 'payment_method' => 'cash', 'passenger_count' => 2,
        ];
    }

    public function test_an_admin_books_a_ride_for_a_caller_and_it_is_dispatched_like_an_app_booking(): void
    {
        $admin = $this->admin();
        $driver = $this->onlineDriver(1);
        $this->get(route('admin.rides.create'))->assertOk()->assertSee('ride-booking-map');

        $this->post(route('admin.rides.store'), $this->booking())->assertRedirect();

        $ride = Ride::sole();
        $this->assertSame([$this->rider->id, $admin->id, RideStatus::Searching, 2], [$ride->rider_id, $ride->booked_by_admin_id, $ride->status, $ride->passenger_count]);
        $this->assertSame($driver->id, $ride->requests()->pending()->value('driver_id'));
        $this->assertTrue(ActivityLog::where('action', 'ride.booked')->exists());
        $this->get(route('admin.rides.show', $ride))->assertOk()->assertSee('phone booking');
    }

    public function test_a_new_caller_needs_a_name_and_gets_a_rider_account(): void
    {
        $this->admin();
        $this->from(route('admin.rides.create'))->post(route('admin.rides.store'), $this->booking(['phone' => '5559990000']))->assertSessionHas('error');
        $this->assertSame(0, Ride::count());

        $this->post(route('admin.rides.store'), $this->booking(['phone' => '5559990000', 'name' => 'Caller']))->assertRedirect();
        $this->assertSame('Caller', User::riders()->where('phone', '5559990000')->value('name'));

        $this->post(route('admin.rides.store'), $this->booking(['pickup_lat' => null]))->assertSessionHasErrors('pickup_lat');
    }

    public function test_manual_dispatch_reaches_a_driver_beyond_the_automatic_radius(): void
    {
        $this->admin();
        $far = $this->onlineDriver(15); // beyond the 10 km automatic maximum
        // Booked without automatic dispatch, the ride waits for the admin instead of ending as "no driver found".
        $this->post(route('admin.rides.store'), $this->booking(['auto_dispatch' => 0]))->assertRedirect();
        $ride = Ride::sole();
        $this->assertSame([RideStatus::Searching, true, 0], [$ride->status, $ride->manual_dispatch, $ride->requests()->count()]);

        $this->get(route('admin.rides.show', $ride))->assertOk()->assertSee('Send offer')->assertSee($far->user->name);
        $this->post(route('admin.rides.offer', $ride), ['driver_id' => $far->id])->assertSessionHas('success');
        $offer = $ride->requests()->pending()->sole();
        $this->assertSame($far->id, $offer->driver_id);

        $this->actingAsDriver($far);
        $this->api()->postJson("/api/v1/driver/ride-requests/{$offer->id}/accept")->assertOk();
        $this->assertSame(RideStatus::Accepted, $ride->fresh()->status);
    }

    public function test_a_driver_with_an_open_offer_cannot_get_a_second_one(): void
    {
        $this->admin();
        $driver = $this->onlineDriver(1);
        $this->actingAsUser($this->rider);
        $first = $this->book(); // offered to $driver automatically
        $this->assertSame(1, $first->requests()->pending()->count());

        $this->from(route('admin.rides.show', $first))->post(route('admin.rides.offer', $first), ['driver_id' => $driver->id])->assertSessionHas('error');
        $this->assertSame(1, $first->requests()->count());
    }

    public function test_only_permitted_roles_book_dispatch_and_review(): void
    {
        $this->admin('finance');
        $this->get(route('admin.rides.create'))->assertForbidden();
        $this->get(route('admin.no-shows.index'))->assertForbidden();

        $this->admin('support');
        $this->get(route('admin.no-shows.index'))->assertOk();
        $this->get(route('admin.rides.create'))->assertForbidden();
    }

    public function test_fixed_zone_fares_are_managed_in_the_admin_panel(): void
    {
        $this->admin();
        $this->get(route('admin.zone-fares.index'))->assertOk();
        $this->get(route('admin.zone-fares.create'))->assertOk();

        $data = ['pickup_zone_id' => $this->zone->id, 'drop_zone_id' => $this->airport->id, 'amount' => 30, 'both_ways' => 1, 'is_active' => 1];
        $this->post(route('admin.zone-fares.store'), $data)->assertRedirect(route('admin.zone-fares.index'));
        $this->post(route('admin.zone-fares.store'), $data)->assertSessionHasErrors('drop_zone_id');
        $this->post(route('admin.zone-fares.store'), ['drop_zone_id' => $this->zone->id] + $data)->assertSessionHasErrors('drop_zone_id');

        $fare = ZoneFare::sole();
        $this->put(route('admin.zone-fares.update', $fare), ['amount' => 35] + $data)->assertRedirect();
        $this->assertSame(35.0, (float) $fare->fresh()->amount);
        $this->delete(route('admin.zone-fares.destroy', $fare))->assertRedirect();
        $this->assertSame(0, ZoneFare::count());
    }
}
